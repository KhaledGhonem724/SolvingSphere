<?php

namespace App\Services;

use App\Models\Child;

/** The levels of the kids' games, from database/data/kids_levels.json. */
class KidsLevels
{
    public const WORLDS = ['maze', 'draw', 'order'];

    private ?array $levels = null;

    /** @return array<string, array> By id, in the order they are played */
    public function all(): array
    {
        return $this->levels ??= array_column(
            json_decode(file_get_contents(database_path('data/kids_levels.json')), true, flags: JSON_THROW_ON_ERROR), null, 'id',
        );
    }

    public function find(string $id): ?array
    {
        return $this->all()[$id] ?? null;
    }

    /**
     * The stars of each level, and whether it is open. A level opens when the one before it in its world is solved.
     *
     * @return list<array{id: string, world: string, title: array, stars: int, open: bool}>
     */
    public function map(Child $child): array
    {
        $stars = $child->progress()->pluck('stars', 'level');
        $previous = [];

        return array_values(array_map(function ($level) use ($stars, &$previous) {
            $before = $previous[$level['world']] ?? null;
            $previous[$level['world']] = $level['id'];

            return [
                'id' => $level['id'], 'world' => $level['world'], 'title' => $level['title'],
                'stars' => $stars[$level['id']] ?? 0,
                'open' => $before === null || $stars->has($before) || $stars->has($level['id']),
            ];
        }, $this->all()));
    }
}
