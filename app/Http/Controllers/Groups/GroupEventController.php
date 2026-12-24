<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Notifications\SiteNotification;
use App\Services\GroupScores;
use App\Support\Markdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Assignments and contests of a group. */
class GroupEventController extends Controller
{
    public function create(Request $request, Group $group): Response
    {
        $this->adminOnly($request, $group);

        return Inertia::render('groups/EventForm', [
            'group' => $group->only(['id', 'name']),
            'event' => null,
            'type' => $request->query('type') === 'contest' ? 'contest' : 'assignment',
        ]);
    }

    public function store(Request $request, Group $group): RedirectResponse
    {
        $this->adminOnly($request, $group);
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

    public function show(Request $request, Group $group, GroupEvent $event, GroupScores $scores): Response
    {
        $user = $request->user();
        abort_unless($group->canBeReadBy($user), 404);
        $isAdmin = $group->roleOf($user) === 'admin';

        // The problems of a contest are a surprise
        $canSee = $isAdmin || $event->type === 'assignment' || $event->state() !== 'upcoming';

        return Inertia::render('groups/Event', [
            'group' => $group->only(['id', 'name']),
            'event' => $event->only(['id', 'type', 'title', 'starts_at', 'ends_at']) + ['state' => $event->state(), 'html' => Markdown::html($event->description)],
            'problems' => $canSee ? $event->problems->map->only(['problem_handle', 'title', 'difficulty']) : [],
            'canSeeProblems' => $canSee,
            'results' => $canSee ? $scores->results($event) : [],
            'isAdmin' => $isAdmin,
        ]);
    }

    public function edit(Request $request, Group $group, GroupEvent $event): Response
    {
        $this->adminOnly($request, $group);

        return Inertia::render('groups/EventForm', [
            'group' => $group->only(['id', 'name']),
            'event' => $event->only(['id', 'title', 'description', 'starts_at', 'ends_at']) + ['problems' => $event->problems->pluck('problem_handle')],
            'type' => $event->type,
        ]);
    }

    public function update(Request $request, Group $group, GroupEvent $event): RedirectResponse
    {
        $this->adminOnly($request, $group);
        [$data, $problems] = $this->validated($request, $event);

        DB::transaction(function () use ($event, $data, $problems) {
            $event->update($data);
            $event->problems()->sync($problems);
        });

        return to_route('groups.events.show', [$group, $event])->with('success', 'Changes saved.');
    }

    public function destroy(Request $request, Group $group, GroupEvent $event): RedirectResponse
    {
        $this->adminOnly($request, $group);
        $event->delete();

        return to_route('groups.show', [$group, 'tab' => 'events'])->with('success', $event->type === 'contest' ? 'Contest deleted.' : 'Assignment deleted.');
    }

    /** @return array{0: array<string, mixed>, 1: array<int, array{position: int}>} the fields, and the problems by id */
    private function validated(Request $request, ?GroupEvent $event): array
    {
        $data = $request->validate([
            'type' => [$event ? 'exclude' : 'required', Rule::in(GroupEvent::TYPES)],
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:5000',
            'starts_at' => [($event->type ?? $request->input('type')) === 'contest' ? 'required' : 'exclude', 'date'],
            'ends_at' => ['required', 'date', ...($event ? [] : ['after:now'])],
            'problems' => 'required|array|min:1|max:20',
            'problems.*' => 'required|string|distinct|exists:problems,problem_handle',
        ], [
            'problems.*.exists' => 'Problem does not exist in the database.',
            'problems.*.distinct' => 'A problem is in the list twice.',
        ]);

        // The browser sends UTC; the database keeps the site's own time zone
        foreach (['starts_at', 'ends_at'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = Carbon::parse($data[$field])->setTimezone(config('app.timezone'));
            }
        }
        $data['starts_at'] ??= $event->starts_at ?? now();
        if ($data['ends_at']->lte($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => 'The end must be after the start.']);
        }

        $problems = Problem::whereIn('problem_handle', $data['problems'])->get()->keyBy('problem_handle');
        $silent = $problems->first(fn (Problem $problem) => ! $problem->canBeJudged() && ! $problem->isJudgedThere());
        if ($silent) {
            throw ValidationException::withMessages(['problems' => 'We cannot know the result of one of these problems, so it cannot be used here.']);
        }

        $order = [];
        foreach (array_values($data['problems']) as $position => $handle) {
            $order[$problems[$handle]->id] = ['position' => $position];
        }
        unset($data['problems']);

        return [$data, $order];
    }

    private function adminOnly(Request $request, Group $group): void
    {
        abort_unless($group->roleOf($request->user()) === 'admin', 403);
    }
}
