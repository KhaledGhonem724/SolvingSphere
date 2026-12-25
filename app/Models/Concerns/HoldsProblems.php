<?php

namespace App\Models\Concerns;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What a sheet and a topic have in common: problems in an order. */
trait HoldsProblems
{
    use Shareable;

    public const MAX_PROBLEMS = 500;

    /**
     * Puts problems at the end, in the order given. Those that are in it already stay where they are.
     *
     * @param  Collection<int, int>  $ids
     * @param  array<string, mixed>|null  $place  Other values of the row, such as the section of a sheet
     * @return int how many were new
     */
    public function addProblems(Collection $ids, ?array $place = null): int
    {
        return DB::transaction(function () use ($ids, $place) {
            // One at a time, so that two clicks do not take the same place
            static::whereKey($this->id)->lockForUpdate()->first();
            $new = $ids->diff($this->problems()->pluck('problems.id'))->unique()->values();
            abort_if($this->problems()->count() + $new->count() > self::MAX_PROBLEMS, 422, 'This list is full.');

            $last = (int) $this->problems()->max('position');
            $place ??= $this->placeForNew();
            $this->problems()->attach($new->mapWithKeys(fn ($id, $index) => [$id => ['position' => $last + $index + 1] + $place])->all());
            // The lists used last are offered first
            $this->touch();

            return $new->count();
        });
    }

    protected function placeForNew(): array
    {
        return [];
    }

    /**
     * The ids of its problems by handle, when they are exactly these. Null when it was changed somewhere else.
     *
     * @param  list<string>  $handles
     */
    protected function lockProblems(array $handles): ?Collection
    {
        static::whereKey($this->id)->lockForUpdate()->first();
        $ids = $this->problems()->pluck('problems.id', 'problem_handle');

        return count($handles) === $ids->count() && $ids->diffKeys(array_flip($handles))->isEmpty() ? $ids : null;
    }

    /**
     * Saves where every problem is, in this order.
     *
     * @param  list<array{int, array<string, mixed>}>  $rows  The id of a problem, and other values of its row
     */
    protected function savePlaces(array $rows): void
    {
        $relation = $this->problems();
        $list = $relation->getForeignPivotKeyName();
        DB::table($relation->getTable())->upsert(
            array_map(fn ($row, $index) => [$list => $this->id, 'problem_id' => $row[0], 'position' => $index + 1] + $row[1], $rows, array_keys($rows)),
            [$list, 'problem_id'],
            ['position', ...array_keys($rows[0][1] ?? [])],
        );
        $this->touch();
    }
}
