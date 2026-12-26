<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Services\ContestBoard;
use App\Services\GroupScores;
use App\Support\Markdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Assignments and contests of a group. */
class GroupEventController extends Controller
{
    use ReadsSchedules;

    public function create(Request $request, Group $group): Response
    {
        return Inertia::render('groups/EventForm', [
            'group' => $group->only(['id', 'name']),
            'event' => null,
            'type' => $request->query('type') === 'contest' ? 'contest' : 'assignment',
            'secret' => $request->query('type') === 'contest' ? $this->secret($request->user()) : [],
        ]);
    }

    public function store(Request $request, Group $group): RedirectResponse
    {
        [$data, $problems] = $this->validated($request, null);

        $event = DB::transaction(function () use ($request, $group, $data, $problems) {
            $event = $group->events()->create($data + ['user_id' => $request->user()->user_handle]);
            $event->problems()->sync($problems);

            return $event;
        });

        Notification::send(
            $group->members()->get()->reject(fn ($member) => $member->is($request->user())),
            new SiteNotification('group_event', $event->title, "/groups/{$group->id}/events/{$event->id}", $request->user()),
        );

        return to_route('groups.events.show', [$group, $event])->with('success', $event->type === 'contest' ? 'Contest created.' : 'Assignment created.');
    }

    /** The page of an assignment. A contest has more pages: see ContestController. */
    public function show(Request $request, Group $group, GroupEvent $event, GroupScores $scores): Response
    {
        if ($event->type === 'contest') {
            return app(ContestController::class)->show($request, $group, $event);
        }

        return Inertia::render('groups/Event', [
            'group' => $group->only(['id', 'name']),
            'event' => $event->only(['id', 'type', 'title', 'starts_at', 'ends_at']) + ['state' => $event->state(), 'html' => Markdown::html($event->description)],
            'problems' => $event->problems->map->only(['problem_handle', 'title', 'difficulty']),
            'results' => $scores->results($event),
            'isCoach' => $request->user()->can('coach', $group),
        ]);
    }

    public function edit(Request $request, Group $group, GroupEvent $event): Response
    {
        return Inertia::render('groups/EventForm', [
            'group' => $group->only(['id', 'name']),
            'event' => $event->only(['id', 'title', 'description', 'starts_at', 'ends_at', 'for_teams', 'freeze_minutes']) + [
                'problems' => $event->allProblems->pluck('problem_handle'), 'hasTeams' => $event->entries()->exists(),
            ],
            'type' => $event->type,
            'secret' => $event->type === 'contest' ? $this->secret($request->user(), $event) : [],
        ]);
    }

    public function update(Request $request, Group $group, GroupEvent $event): RedirectResponse
    {
        [$data, $problems] = $this->validated($request, $event);

        DB::transaction(function () use ($event, $data, $problems) {
            // The places are counted again, and a new freeze hides the results again
            $event->fill($data);
            $event->settled_at = null;
            $event->revealed_at = $event->isDirty(['ends_at', 'freeze_minutes']) ? null : $event->revealed_at;
            $event->save();
            $event->problems()->sync($problems);
        });
        ContestBoard::forget($event->id);

        return to_route('groups.events.show', [$group, $event])->with('success', 'Changes saved.');
    }

    public function destroy(Group $group, GroupEvent $event): RedirectResponse
    {
        $event->delete();

        return to_route('groups.show', [$group, 'tab' => 'events'])->with('success', $event->type === 'contest' ? 'Contest deleted.' : 'Assignment deleted.');
    }

    /**
     * The secret problems that this coach may use. Those that others put in the contest have no title here.
     *
     * @return list<array{problem_handle: string, title: ?string, state: ?string}>
     */
    private function secret(User $coach, ?GroupEvent $contest = null): array
    {
        $mine = ProblemDraft::openTo($coach)->whereHas('problem', fn ($problem) => $problem->where('is_secret', true))->with(['problem', 'reviewers'])->get()
            ->map(fn (ProblemDraft $draft) => $draft->problem->only(['problem_handle', 'title']) + ['state' => $draft->state()]);
        $others = $contest?->allProblems->where('is_secret', true)->whereNotIn('problem_handle', $mine->pluck('problem_handle'))
            ->map(fn (Problem $problem) => ['problem_handle' => $problem->problem_handle, 'title' => null, 'state' => null]);

        return [...$mine, ...($others ?? [])];
    }

    /** @return array{0: array<string, mixed>, 1: array<int, array{position: int}>} the fields, and the problems by id */
    private function validated(Request $request, ?GroupEvent $event): array
    {
        $isContest = ($event->type ?? $request->input('type')) === 'contest';
        $data = $request->validate([
            'type' => [$event ? 'exclude' : 'required', Rule::in(GroupEvent::TYPES)],
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:5000',
            'starts_at' => [$isContest ? 'required' : 'exclude', 'date'],
            'ends_at' => ['required', 'date', ...($event ? [] : ['after:now'])],
            // Teams that are in the contest already would be lost
            'for_teams' => [$isContest && ! $event?->entries()->exists() ? 'sometimes' : 'exclude', 'boolean'],
            'freeze_minutes' => [$isContest ? 'sometimes' : 'exclude', 'integer', 'min:0', 'max:600'],
            'problems' => 'required|array|min:1|max:20',
            'problems.*' => 'required|string|distinct|exists:problems,problem_handle',
        ], self::PROBLEM_MESSAGES);

        foreach (['starts_at', 'ends_at'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = $this->siteTime($data[$field]);
            }
        }
        $data['starts_at'] ??= $event->starts_at ?? now();
        if ($data['ends_at']->lte($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => 'The end must be after the start.']);
        }

        if (($data['freeze_minutes'] ?? 0) >= $data['starts_at']->diffInMinutes($data['ends_at'])) {
            throw ValidationException::withMessages(['freeze_minutes' => 'The freeze must be shorter than the contest.']);
        }

        $order = $this->problemOrder($data['problems'], $isContest ? $request->user() : null, $event);
        unset($data['problems']);

        return [$data, $order];
    }
}
