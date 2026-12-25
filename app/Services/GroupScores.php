<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\PromptAttempt;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who solved what in a group: the ranking of its members, and the results of one assignment. ContestBoard has those of contests. */
class GroupScores
{
    /** @return Collection<int, array> members with the problems they solved for the first time since a date */
    public function ranking(Group $group, ?Carbon $since, ?User $viewer = null): Collection
    {
        $members = $group->members()->toBase()->pluck('users.name', 'users.user_handle');

        $first = fn (Builder $solved, string $problem) => $solved->whereIn('owner_id', $members->keys())->where('status', 'done')
            ->groupBy('owner_id', $problem)
            ->when($since, fn ($query) => $query->havingRaw('MIN(created_at) >= ?', [$since->toDateTimeString()]))
            ->select('owner_id')->toBase()->pluck('owner_id')->countBy();

        $problems = $first(Submission::where('result', 'succeeded')->withoutHidden($viewer), 'problem_id');
        $arena = $first(PromptAttempt::where('total', '>', 0)->whereColumn('passed', 'total'), 'prompt_problem_id');

        $rows = $members->map(fn ($name, $handle) => [
            'user_handle' => (string) $handle,
            'name' => $name,
            'problems' => $problems[$handle] ?? 0,
            'arena' => $arena[$handle] ?? 0,
            'total' => ($problems[$handle] ?? 0) + ($arena[$handle] ?? 0),
        ])->sortBy([['total', 'desc'], ['name', 'asc']])->values();

        return self::rank($rows, fn ($row) => $row['total']);
    }

    /**
     * One row for each member with one cell for each problem. What was solved before it was given counts, and late answers are marked.
     *
     * @return Collection<int, array>
     */
    public function results(GroupEvent $event): Collection
    {
        $members = $event->group->members()->toBase()->pluck('users.name', 'users.user_handle');
        $problems = $event->problems->pluck('id');
        $tries = Submission::whereIn('owner_id', $members->keys())->whereIn('problem_id', $problems)->where('status', 'done')
            ->orderBy('id')->get(['id', 'owner_id', 'problem_id', 'result', 'created_at'])
            ->groupBy(['owner_id', 'problem_id']);

        $rows = $members->map(function ($name, $handle) use ($event, $problems, $tries) {
            $cells = $problems->map(function ($problem) use ($event, $handle, $tries) {
                $mine = $tries[$handle][$problem] ?? collect();
                $solved = $mine->firstWhere('result', 'succeeded');

                return ['state' => match (true) {
                    $mine->isEmpty() => 'none',
                    $solved === null => 'tried',
                    $solved->created_at->gt($event->ends_at) => 'late',
                    default => 'solved',
                }];
            });

            return ['user_handle' => (string) $handle, 'name' => $name, 'solved' => $cells->where('state', 'solved')->count(), 'cells' => $cells->all()];
        })->sortBy([['solved', 'desc'], ['name', 'asc']])->values();

        return self::rank($rows, fn ($row) => $row['solved']);
    }

    /** Equal results get the same place: 1, 2, 2, 4. */
    public static function rank(Collection $rows, callable $score): Collection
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
