<?php

namespace App\Services;

use App\Models\Child;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Streaks, badges and what they open. Everything is counted from the levels solved and the days played,
 * so nothing here can be lost: a badge stays when a streak ends.
 */
class KidsRewards
{
    /** What a child can wear, and the badge that opens it. */
    public const HATS = [
        'cap' => 'first', 'bow' => 'three', 'headphones' => 'draw', 'flower' => 'order', 'helmet' => 'streak-3',
        'graduate' => 'if', 'top' => 'maze', 'crown' => 'stars-45',
    ];

    /** The colors of the pages. Null is open to everyone. */
    public const THEMES = ['sky' => null, 'candy' => null, 'forest' => 'explorer', 'sunset' => 'repeat', 'space' => 'streak-7'];

    /** One missed day does not end a streak: children have schools, families and days off. */
    private const LONGEST_GAP = 2;

    public function __construct(private KidsLevels $levels) {}

    /** Keeps today as a day of play. True when it is the first time today. */
    public function playedToday(Child $child): bool
    {
        return DB::table('child_days')->insertOrIgnore(['child_id' => $child->id, 'day' => today()->toDateString()]) > 0;
    }

    /**
     * @return array{current: int, longest: int, total: int, today: bool, week: list<array{day: string, played: bool}>}
     */
    public function streak(Child $child): array
    {
        $days = DB::table('child_days')->where('child_id', $child->id)->orderBy('day')->pluck('day')->map(fn ($day) => substr($day, 0, 10));
        $length = $longest = 0;
        $last = null;
        foreach ($days as $day) {
            $length = $last && Carbon::parse($last)->diffInDays($day) <= self::LONGEST_GAP ? $length + 1 : 1;
            $longest = max($longest, $length);
            $last = $day;
        }
        $alive = $last && Carbon::parse($last)->diffInDays(today()) <= self::LONGEST_GAP;

        return [
            'current' => $alive ? $length : 0,
            'longest' => $longest,
            'total' => $days->count(),
            'today' => $last === today()->toDateString(),
            'week' => array_map(function (int $ago) use ($days) {
                $day = today()->subDays($ago)->toDateString();

                return ['day' => $day, 'played' => $days->contains($day)];
            }, range(6, 0)),
        ];
    }

    /** @return list<array{id: string, have: int, need: int}> */
    public function badges(Child $child): array
    {
        $levels = collect($this->levels->map($child));
        $solved = $levels->where('stars', '>', 0);
        $stars = $levels->sum('stars');
        $streak = $this->streak($child);
        $in = fn (string $world) => [$solved->where('world', $world)->count(), $levels->where('world', $world)->count()];
        $has = fn (string $level) => [$solved->where('id', $level)->count(), 1];

        $badges = [
            'first' => [$solved->count(), 1],
            'three' => [$levels->where('stars', 3)->count(), 1],
            'explorer' => [$solved->pluck('world')->unique()->count(), count(KidsLevels::WORLDS)],
            // The levels that teach these two ideas
            'repeat' => $has('maze-4'),
            'if' => $has('maze-8'),
            'streak-3' => [$streak['longest'], 3],
            'streak-7' => [$streak['longest'], 7],
            'days-14' => [$streak['total'], 14],
            'stars-20' => [$stars, 20],
            'stars-45' => [$stars, 45],
            'order' => $in('order'),
            'draw' => $in('draw'),
            'maze' => $in('maze'),
            'all' => [$stars, 3 * $levels->count()],
        ];

        return array_map(fn ($id) => ['id' => $id, 'have' => min($badges[$id]), 'need' => $badges[$id][1]], array_keys($badges));
    }

    /** @return list<string> */
    public function earned(Child $child): array
    {
        return array_column(array_filter($this->badges($child), fn ($badge) => $badge['have'] >= $badge['need']), 'id');
    }
}
