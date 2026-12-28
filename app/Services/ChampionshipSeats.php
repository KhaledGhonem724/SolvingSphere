<?php

namespace App\Services;

use App\Models\Championship;
use App\Models\ContestTeam;
use App\Models\GroupEvent;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Who goes from the qualifier to the final: the first teams of each community, and then the best of all the others. When a
 * team gives its place up, the same count without it brings the next one.
 */
class ChampionshipSeats
{
    public function __construct(private ContestBoard $board) {}

    /**
     * Teams that solved nothing never go. Equal means the same number of problems, penalty, and minute of the last solution;
     * teams that are equal to the last one that goes, go too.
     *
     * @param  list<array>  $rows  of the scoreboard
     * @param  array<string, ?int>  $groups  the community of each row, by its key. Rows that are not here stay out
     * @return array<string, 'community'|'wildcard'> by the key of the row, the best first
     */
    public static function pick(array $rows, array $groups, int $places, int $wildcards): array
    {
        $score = fn (array $row) => [-$row['solved'], $row['penalty'], max(array_map(fn ($cell) => $cell['state'] === 'solved' ? $cell['minutes'] : 0, $row['cells']) ?: [0])];
        $able = collect($rows)->filter(fn ($row) => $row['solved'] > 0 && array_key_exists($row['key'], $groups))->sortBy($score)->values();
        $first = function (Collection $from, int $count) use ($score): Collection {
            $last = $from->take($count)->last();

            return $count < 1 || $last === null ? collect() : $from->takeWhile(fn ($row) => $score($row) <= $score($last))->pluck('key');
        };

        $own = $able->filter(fn ($row) => $groups[$row['key']] !== null)->groupBy(fn ($row) => $groups[$row['key']])
            ->flatMap(fn (Collection $teams) => $first($teams, $places))->flip();
        $best = $first($able->reject(fn ($row) => $own->has($row['key']))->values(), $wildcards)->flip();

        return $able->pluck('key')->filter(fn ($key) => $own->has($key) || $best->has($key))
            ->mapWithKeys(fn ($key) => [$key => $own->has($key) ? 'community' : 'wildcard'])->all();
    }

    /** Looks whether the teams of a final can be chosen. Pages ask for this too, so it works without the schedule. */
    public function settleAll(): void
    {
        Championship::whereNull('settled_at')->whereHas('qualifier', fn ($qualifier) => $qualifier->where('ends_at', '<=', now()))->get()->each($this->settle(...));
    }

    /** Fills the final once, when the results of the qualifier are final and everybody may know them. */
    public function settle(Championship $championship): void
    {
        $qualifier = $championship->qualifier;
        if ($championship->settled_at || $qualifier->state() !== 'ended') {
            return;
        }
        // Nobody showed the hidden results, and the final cannot wait for them
        if ($qualifier->isFrozen() && $championship->final->starts_at->lte(now()->addMinutes(Championship::BREAK / 2))) {
            $qualifier->update(['revealed_at' => now()]);
        }
        if (! $qualifier->hasFinalResults()) {
            return;
        }

        $this->tell($championship, DB::transaction(function () use ($championship) {
            // Two pages that are opened at the same time do this once
            if (Championship::whereKey($championship->id)->lockForUpdate()->first()->settled_at) {
                return collect();
            }
            $championship->update(['settled_at' => now()]);

            return $this->fill($championship);
        }));
        $championship->refresh();
    }

    /** A team does not play in the final. Until it starts, the next team gets the place. */
    public function decline(ContestTeam $entry, ?User $by): void
    {
        $championship = $entry->event->championship;
        $others = $entry->players->reject(fn (User $player) => $by?->is($player));

        $new = DB::transaction(function () use ($championship, $entry) {
            Championship::whereKey($championship->id)->lockForUpdate()->first();
            ContestTeam::whereKey($entry->source_id)->update(['declined_at' => now()]);
            $entry->delete();

            return $championship->final->state() === 'upcoming' ? $this->fill($championship) : collect();
        });
        ContestBoard::forget($championship->final->id);

        Notification::send($others, new SiteNotification('championship_out', $championship->title, $championship->url(), $by));
        $this->tell($championship, $new);
    }

    /**
     * Those who are in stay in: somebody was told so.
     *
     * @return Collection<int, ContestTeam> the new ones
     */
    private function fill(Championship $championship): Collection
    {
        [$qualifier, $final] = [$championship->qualifier, $championship->final];
        ContestBoard::forget($qualifier->id);
        $entries = $qualifier->entries()->whereNull('declined_at')->has('players')->with('players')->get()->keyBy(fn (ContestTeam $entry) => "team-{$entry->id}");
        $inside = $final->entries()->get()->keyBy('source_id');

        $new = collect();
        foreach (self::pick($this->board->rows($qualifier, real: true), $entries->map->group_id->all(), $championship->places, $championship->wildcards) as $key => $seat) {
            $entry = $entries[$key];
            if ($inside->has($entry->id)) {
                $inside[$entry->id]->update(['seat' => $seat]);

                continue;
            }
            $place = $final->entries()->create($entry->only(['team_id', 'group_id', 'name', 'captain_id']) + ['source_id' => $entry->id, 'seat' => $seat]);
            $place->setPlayers($entry->players->modelKeys());
            $new->push($place);
        }
        ContestBoard::forget($final->id);

        return $new;
    }

    /** @param  Collection<int, ContestTeam>  $new */
    private function tell(Championship $championship, Collection $new): void
    {
        Notification::send(
            $new->flatMap(fn (ContestTeam $entry) => $entry->players()->get()),
            new SiteNotification('championship_qualified', $championship->title, $championship->final->url()),
        );
    }

    /** Whether a person played for another team in the qualifier, and so cannot play for this one now. */
    public static function playedForOthers(GroupEvent $final, ?int $source, array $players): bool
    {
        return DB::table('contest_players')->where('group_event_id', $final->championship->qualifier->id)
            ->whereIn('user_id', $players)->where('contest_team_id', '!=', $source)->exists();
    }
}
