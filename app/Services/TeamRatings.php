<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Submission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The points of the teams of a community. Everybody starts with the same, and each contest of teams counts as one game
 * against every other team in it: to win against a stronger team gives more. Always counted again from the first contest.
 */
class TeamRatings
{
    public const START = 1500;

    /** The most that one contest can give or take. */
    private const STEP = 100;

    public function __construct(private ContestBoard $board) {}

    /**
     * Teams that have played, by id.
     *
     * @return Collection<int, array{rating: int, contests: list<array{event_id: int, title: string, place: int, teams: int, rating: int}>}>
     */
    public function of(Group $group): Collection
    {
        $this->settle($group);

        $played = DB::table('contest_teams')->join('group_events', 'group_events.id', '=', 'contest_teams.group_event_id')
            ->where('group_events.group_id', $group->id)->whereNotNull('group_events.settled_at')->whereNotNull('contest_teams.place')
            ->orderBy('group_events.ends_at')->orderBy('group_events.id')
            ->get(['contest_teams.id', 'contest_teams.team_id', 'contest_teams.place', 'group_events.id as event_id', 'group_events.title'])
            ->groupBy('event_id');

        $ratings = $contests = [];
        foreach ($played as $rows) {
            // A team that is gone still was somebody to win against
            $places = $rows->mapWithKeys(fn ($row) => [$row->team_id ?? "gone-{$row->id}" => $row->place])->all();
            $ratings = $this->after($ratings, $places) + $ratings;
            foreach ($rows->whereNotNull('team_id') as $row) {
                $contests[$row->team_id][] = ['event_id' => $row->event_id, 'title' => $row->title, 'place' => $row->place, 'teams' => $rows->count(), 'rating' => (int) round($ratings[$row->team_id])];
            }
        }

        return collect($contests)->map(fn ($list) => ['rating' => end($list)['rating'], 'contests' => $list]);
    }

    /**
     * @param  array<int|string, float>  $ratings  before the contest
     * @param  array<int|string, int>  $places
     * @return array<int|string, float> the new ratings of those who played
     */
    public function after(array $ratings, array $places): array
    {
        $others = count($places) - 1;
        $new = [];
        foreach ($places as $team => $place) {
            $mine = $ratings[$team] ?? self::START;
            $sum = 0;
            foreach ($places as $other => $its) {
                if ($other !== $team) {
                    // Won, drawn or lost, less what was to be expected
                    $sum += (1 + ($its <=> $place)) / 2 - 1 / (1 + 10 ** ((($ratings[$other] ?? self::START) - $mine) / 400));
                }
            }
            $new[$team] = $mine + ($others > 0 ? self::STEP * $sum / $others : 0);
        }

        return $new;
    }

    /** Writes down the places of contests whose results are final and shown. */
    private function settle(Group $group): void
    {
        $group->events()->where('for_teams', true)->whereNull('settled_at')->where('ends_at', '<', now())->get()
            ->reject(fn (GroupEvent $event) => $event->isFrozen() || $this->isJudging($event))
            ->each(function (GroupEvent $event) {
                foreach ($this->board->rows($event, real: true) as $row) {
                    $played = collect($row['cells'])->contains(fn ($cell) => $cell['state'] !== 'none');
                    $event->entries()->whereKey((int) str($row['key'])->after('team-')->value())->update(['place' => $played ? $row['rank'] : null]);
                }
                $event->update(['settled_at' => now()]);
            });
    }

    /** Solutions sent in the last minute may still wait. One that hangs does not hold the results back for long. */
    private function isJudging(GroupEvent $event): bool
    {
        return $event->ends_at->gt(now()->subHour()) && Submission::whereIn('status', ['queued', 'running', 'sent'])
            ->whereIn('problem_id', $event->problems()->select('problems.id'))->whereBetween('created_at', [$event->starts_at, $event->ends_at])->exists();
    }
}
