<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;

/** Searches for text the user typed, with "%" and "_" meaning only themselves. */
class Like
{
    /** @param  list<string>  $columns  Column names from our own code, never from the request */
    public static function any(Builder $query, array $columns, string $term): Builder
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->where(function ($query) use ($columns, $like) {
            foreach ($columns as $column) {
                $query->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$like]);
            }
        });
    }
}
