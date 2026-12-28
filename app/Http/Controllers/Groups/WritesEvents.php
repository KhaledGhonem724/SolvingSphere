<?php

namespace App\Http\Controllers\Groups;

use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Services\ContestBoard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Saves the form of an assignment or a contest: of a community, or of the whole site. */
trait WritesEvents
{
    use ReadsSchedules;

    private function make(Request $request, ?Group $group): GroupEvent
    {
        [$data, $problems] = $this->validated($request, null, $group === null);

        return DB::transaction(function () use ($request, $group, $data, $problems) {
            $event = GroupEvent::create($data + ['group_id' => $group?->id, 'user_id' => $request->user()->user_handle]);
            $event->problems()->sync($problems);

            return $event;
        });
    }

    private function change(Request $request, GroupEvent $event): void
    {
        [$data, $problems] = $this->validated($request, $event, $event->isSiteWide());

        DB::transaction(fn () => $this->write($event, $data, $problems));
    }

    /** @param  array<int, array{position: int}>  $problems  by id */
    private function write(GroupEvent $event, array $data, array $problems): void
    {
        // The places are counted again, and a new freeze hides the results again
        $event->fill($data);
        $event->settled_at = null;
        $event->revealed_at = $event->isDirty(['ends_at', 'freeze_minutes']) ? null : $event->revealed_at;
        $event->save();
        $event->problems()->sync($problems);
        ContestBoard::forget($event->id);
    }

    /** The players of a contest of the whole site hear of it when it starts at another time. */
    private function tellNewTime(GroupEvent $event, Carbon $before, User $by): void
    {
        if ($event->starts_at->ne($before) && $event->starts_at->isFuture()) {
            Notification::send(
                $event->entries()->with('players')->get()->flatMap->players->reject(fn (User $player) => $player->is($by)),
                new SiteNotification('contest_moved', $event->title, $event->url(), $by),
            );
        }
    }

    /** What the form starts with. */
    private function fields(GroupEvent $event): array
    {
        return $event->only(['id', 'title', 'description', 'starts_at', 'ends_at', 'for_teams', 'freeze_minutes']) + [
            'problems' => $event->allProblems->pluck('problem_handle'), 'hasTeams' => $event->entries()->exists(),
        ];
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
    private function validated(Request $request, ?GroupEvent $event, bool $siteWide): array
    {
        $isContest = $siteWide || ($event->type ?? $request->input('type')) === 'contest';
        $data = $request->validate([
            'type' => [$event || $siteWide ? 'exclude' : 'required', Rule::in(GroupEvent::TYPES)],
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
        $this->checkTimes($data);

        $order = $this->problemOrder($data['problems'], $isContest ? $request->user() : null, $event);
        unset($data['problems']);
        if ($siteWide) {
            $this->mustBeJudgedHere(array_keys($order));
        }

        return [$data + ($siteWide ? ['type' => 'contest'] : []), $order];
    }

    /** @param  array{starts_at: Carbon, ends_at: Carbon, freeze_minutes?: int}  $data */
    private function checkTimes(array $data): void
    {
        if ($data['ends_at']->lte($data['starts_at'])) {
            throw ValidationException::withMessages(['ends_at' => 'The end must be after the start.']);
        }
        if (($data['freeze_minutes'] ?? 0) >= $data['starts_at']->diffInMinutes($data['ends_at'])) {
            throw ValidationException::withMessages(['freeze_minutes' => 'The freeze must be shorter than the contest.']);
        }
    }

    /**
     * Each solution belongs to the contest it was sent in, and what is sent on another site belongs to none.
     *
     * @param  list<int>  $ids
     */
    private function mustBeJudgedHere(array $ids): void
    {
        if (Problem::withoutGlobalScope(Problem::VISIBLE)->findMany($ids)->first(fn (Problem $problem) => ! $problem->canBeJudged())) {
            throw ValidationException::withMessages(['problems' => 'A contest of the whole site takes only problems that are judged here.']);
        }
    }
}
