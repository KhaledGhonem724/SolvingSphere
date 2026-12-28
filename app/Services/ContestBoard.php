<?php

namespace App\Services;

use App\Models\ContestTeam;
use App\Models\GroupEvent;
use App\Models\ProblemDraft;
use App\Models\Submission;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The scoreboard of a contest, by the rules of the ICPC: more problems first, then the smaller penalty. While it is frozen
 * there are two of them: the public one, which stops at the freeze, and the real one, for coaches.
 */
class ContestBoard
{
    /** Minutes added for each wrong try on a problem that was solved later. */
    public const PENALTY = 20;

    /** Seconds. A new result clears it, so this is only for what comes in another way. */
    private const KEPT = 10;

    /**
     * One row for each team, or for each member who tried something, with one cell for each problem.
     *
     * A cell is none, tried, solved, or pending: tried after the freeze, with a result that is not shown.
     *
     * @return list<array>
     */
    public function rows(GroupEvent $event, bool $real = false): array
    {
        $frozen = ! $real && $event->isFrozen();

        return Cache::remember(self::key($event->id, $frozen), self::KEPT, fn () => $this->build($event, $frozen ? $event->freezesAt() : null));
    }

    /**
     * The hidden results one by one, as they are shown at the end: from the last place up, and of each team its problems in
     * order. "to" is the index of the row afterwards.
     *
     * @return list<array{key: string, problem: int, cell: array, solved: int, penalty: int, to: int}>
     */
    public function reveal(GroupEvent $event): array
    {
        if (! $event->isFrozen()) {
            return [];
        }
        $rows = $this->build($event, $event->freezesAt());
        $real = array_column($this->build($event, null), null, 'key');

        $steps = [];
        for ($at = count($rows) - 1; $at >= 0;) {
            $row = $rows[$at];
            $problem = array_search('pending', array_column($row['cells'], 'state'), true);
            if ($problem === false) {
                $at--;

                continue;
            }
            $row['cells'][$problem] = $real[$row['key']]['cells'][$problem];
            $row = ['solved' => $this->solved($row['cells']), 'penalty' => $this->penalty($row['cells'])] + $row;

            // Everybody below has nothing left to show, so the row stays or goes up
            unset($rows[$at]);
            $rows = array_values($rows);
            $to = 0;
            while ($to < $at && $this->compare($rows[$to], $row) < 0) {
                $to++;
            }
            array_splice($rows, $to, 0, [$row]);
            $steps[] = ['key' => $row['key'], 'problem' => $problem, 'cell' => $row['cells'][$problem], 'solved' => $row['solved'], 'penalty' => $row['penalty'], 'to' => $to];
        }

        return $steps;
    }

    /** @return list<string> the people who sent at least one solution, or whose team did */
    public function tookPart(GroupEvent $event): array
    {
        return collect($this->rows($event, real: true))
            ->filter(fn ($row) => collect($row['cells'])->contains(fn ($cell) => $cell['state'] !== 'none'))
            ->flatMap(fn ($row) => $row['handles'])->all();
    }

    /** Called with each new result, so that open scoreboards show it when they ask again. */
    public static function changed(Submission $submission): void
    {
        GroupEvent::where('type', 'contest')->where('starts_at', '<=', $submission->created_at)->where('ends_at', '>=', $submission->created_at)
            ->whereHas('problems', fn ($problems) => $problems->whereKey($submission->problem_id))->pluck('id')->each(self::forget(...));
    }

    public static function forget(int $eventId): void
    {
        Cache::deleteMultiple([self::key($eventId, true), self::key($eventId, false)]);
    }

    private static function key(int $eventId, bool $frozen): string
    {
        return "contest-board:{$eventId}:".($frozen ? 'frozen' : 'real');
    }

    /** @return list<array> */
    private function build(GroupEvent $event, ?Carbon $freeze): array
    {
        $sides = $this->sides($event);
        $sideOf = [];
        foreach ($sides as $index => $side) {
            $sideOf += array_fill_keys($side['handles'], $index);
        }
        $columns = $event->problems()->pluck('problems.id')->flip();

        $tries = $event->solutions()->whereIn('owner_id', array_map('strval', array_keys($sideOf)))->whereNull('voided_at')
            ->where('status', 'done')->where('oj_response', '!=', Submission::NOT_COMPILED)
            ->orderBy('created_at')->orderBy('id')->toBase()->get(['owner_id', 'problem_id', 'result', 'created_at']);

        $empty = ['state' => 'none', 'wrong' => 0, 'minutes' => null, 'hidden' => 0, 'first' => false];
        $rows = array_map(fn ($side) => $side + ['cells' => array_fill(0, count($columns), $empty)], $sides);
        $taken = [];
        // Who prepared or tried a problem before gets nothing for it, nor does their team
        $insiders = array_map(fn ($handles) => array_intersect_key($sideOf, array_flip($handles)), ProblemDraft::insiders($columns->keys(), $event->id));
        foreach ($tries as $try) {
            if (in_array($sideOf[$try->owner_id], $insiders[$try->problem_id] ?? [], true)) {
                continue;
            }
            $column = $columns[$try->problem_id];
            $cell = &$rows[$sideOf[$try->owner_id]]['cells'][$column];
            $sent = Carbon::parse($try->created_at);
            if ($cell['state'] === 'solved') {
                // What comes after changes nothing
            } elseif ($freeze && $sent->gte($freeze)) {
                $cell['state'] = 'pending';
                $cell['hidden']++;
            } elseif ($try->result === 'succeeded') {
                $cell = ['state' => 'solved', 'minutes' => (int) $event->starts_at->diffInMinutes($sent), 'first' => ! isset($taken[$column])] + $cell;
                $taken[$column] = true;
            } else {
                $cell['state'] = 'tried';
                $cell['wrong']++;
            }
            unset($cell);
        }

        if (! $event->for_teams) {
            $rows = array_filter($rows, fn ($row) => in_array(true, array_map(fn ($cell) => $cell['state'] !== 'none', $row['cells']), true));
        }
        $rows = array_map(fn ($row) => ['solved' => $this->solved($row['cells']), 'penalty' => $this->penalty($row['cells'])] + $row, $rows);
        usort($rows, $this->compare(...));

        return GroupScores::rank(collect($rows), fn ($row) => [$row['solved'], $row['penalty']])->all();
    }

    /**
     * Also those who sent nothing.
     *
     * @return list<array{key: string, name: string, handles: list<string>, people: list<string>, team_id: ?int, community: ?string, community_id: ?int, level: ?int}>
     */
    public function sides(GroupEvent $event): array
    {
        $sides = $event->hasEntries()
            ? $event->entries()->with(['players:user_handle,name', 'group'])->get()->map(fn (ContestTeam $entry) => [
                'key' => "team-{$entry->id}", 'name' => $entry->name, 'handles' => $entry->players->modelKeys(),
                'people' => $event->for_teams ? $entry->players->pluck('name')->all() : [], 'team_id' => $entry->team_id,
                // Inside a community everybody knows it
                'community' => $name = $event->isSiteWide() ? $entry->communityName() : null, 'community_id' => $name === null ? null : $entry->group_id,
            ])
            : $event->group->members()->get(['users.user_handle', 'users.name'])->map(fn (User $member) => [
                'key' => $member->user_handle, 'name' => $member->name, 'handles' => [$member->user_handle], 'people' => [], 'team_id' => null, 'community' => null, 'community_id' => null,
            ]);
        // The levels of the trainings are those of one community
        $levels = $event->isSiteWide() ? [] : Training::levels($event->group_id);

        return $sides->map(fn ($side) => $side + ['level' => collect($side['handles'])->map(fn ($handle) => $levels[$handle] ?? null)->max()])->values()->all();
    }

    /** Below zero when the first is better. The name only gives equal rows an order. */
    private function compare(array $a, array $b): int
    {
        return [$b['solved'], $a['penalty'], $a['name'], $a['key']] <=> [$a['solved'], $b['penalty'], $b['name'], $b['key']];
    }

    private function solved(array $cells): int
    {
        return count(array_filter($cells, fn ($cell) => $cell['state'] === 'solved'));
    }

    private function penalty(array $cells): int
    {
        return array_sum(array_map(fn ($cell) => $cell['state'] === 'solved' ? $cell['minutes'] + $cell['wrong'] * self::PENALTY : 0, $cells));
    }
}
