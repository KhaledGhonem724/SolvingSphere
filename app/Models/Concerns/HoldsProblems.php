<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What a sheet and a topic have in common: an owner, and problems in an order. */
trait HoldsProblems
{
    public const MAX_PROBLEMS = 500;

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->owner_id === $user->user_handle;
    }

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
}
