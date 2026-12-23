<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\PromptAttempt;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who solved what in a group: the ranking of its members, and the results of one assignment or contest. */
class GroupScores
{
    /** Minutes added to a contest result for each wrong try on a problem that was solved later. */
    private const PENALTY = 20;

    /** @return Collection<int, array> members with the problems they solved for the first time since a date */
    public function ranking(Group $group, ?Carbon $since): Collection
    {
        $members = $group->members()->toBase()->pluck('users.name', 'users.user_handle');

        $first = fn (Builder $solved, string $problem) => $solved->whereIn('owner_id', $members->keys())->where('status', 'done')
            ->groupBy('owner_id', $problem)
            ->when($since, fn ($query) => $query->havingRaw('MIN(created_at) >= ?', [$since->toDateTimeString()]))
            ->select('owner_id')->toBase()->pluck('owner_id')->countBy();

        $problems = $first(Submission::where('result', 'succeeded'), 'problem_id');
        $arena = $first(PromptAttempt::where('total', '>', 0)->whereColumn('passed', 'total'), 'prompt_problem_id');

        $rows = $members->map(fn ($name, $handle) => [
            'user_handle' => (string) $handle,
            'name' => $name,
            'problems' => $problems[$handle] ?? 0,
            'arena' => $arena[$handle] ?? 0,
            'total' => ($problems[$handle] ?? 0) + ($arena[$handle] ?? 0),
        ])->sortBy([['total', 'desc'], ['name', 'asc']])->values();

        return $this->rank($rows, fn ($row) => $row['total']);
    }

    /**
     * One row for each member with one cell for each problem. In a contest only those who tried are listed.
     *
     * @return Collection<int, array>
     */
    public function results(GroupEvent $event): Collection
    {
        $contest = $event->type === 'contest';
        $members = $event->group->members()->toBase()->pluck('users.name', 'users.user_handle');
        $problems = $event->problems->pluck('id');

        // An assignment also counts what was solved before it was given, and shows late answers
        $tries = Submission::whereIn('owner_id', $members->keys())->whereIn('problem_id', $problems)->where('status', 'done')
            ->when($contest, fn ($query) => $query->whereBetween('created_at', [$event->starts_at, $event->ends_at]))
            ->orderBy('id')->get(['id', 'owner_id', 'problem_id', 'result', 'created_at'])
            ->groupBy(['owner_id', 'problem_id']);

        $rows = $members->map(function ($name, $handle) use ($event, $problems, $tries) {
            $cells = $problems->map(function ($problem) use ($event, $handle, $tries) {
                $mine = $tries[$handle][$problem] ?? collect();
                $solved = $mine->search(fn ($try) => $try->result === 'succeeded');
                if ($solved === false) {
                    return ['state' => $mine->isEmpty() ? 'none' : 'tried', 'wrong' => $mine->count(), 'minutes' => null];
                }
                $at = $mine[$solved]->created_at;

                return [
                    'state' => $at->gt($event->ends_at) ? 'late' : 'solved',
                    'wrong' => $solved,
                    'minutes' => max(0, (int) $event->starts_at->diffInMinutes($at)),
                ];
            });
            $solved = $cells->where('state', 'solved');

            return [
                'user_handle' => (string) $handle,
                'name' => $name,
                'solved' => $solved->count(),
                'penalty' => $solved->sum(fn ($cell) => $cell['minutes'] + $cell['wrong'] * self::PENALTY),
                'cells' => $cells->all(),
            ];
        })->when($contest, fn ($rows) => $rows->filter(fn ($row) => collect($row['cells'])->contains(fn ($cell) => $cell['state'] !== 'none')))
            ->sortBy($contest ? [['solved', 'desc'], ['penalty', 'asc'], ['name', 'asc']] : [['solved', 'desc'], ['name', 'asc']])->values();

        return $this->rank($rows, fn ($row) => $contest ? [$row['solved'], $row['penalty']] : $row['solved']);
    }

    /** Equal results get the same place: 1, 2, 2, 4. */
    private function rank(Collection $rows, callable $score): Collection
    {
        [$place, $last] = [0, null];

        return $rows->map(function (array $row, int $index) use ($score, &$place, &$last) {
            if ($index === 0 || $score($row) !== $last) {
                [$place, $last] = [$index + 1, $score($row)];
            }

            return ['rank' => $place] + $row;
        });
    }
}
