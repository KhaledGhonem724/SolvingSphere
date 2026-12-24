<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The name and link of a problem on another site. It is read and solved there. */
class ExternalProblem extends Model
{
    protected $fillable = ['website', 'code', 'title', 'link', 'difficulty', 'rating', 'tags', 'problem_id'];

    protected $casts = ['tags' => 'array', 'rating' => 'integer'];

    /** Set once somebody has added it to this site. */
    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    /**
     * Puts first those whose text is here, or comes when they are added, and marks them as "ready".
     *
     * @param  list<string>  $codes  The problems whose text we have in an archive
     */
    public function scopeReadyFirst(Builder $query, array $codes): void
    {
        $marks = implode(',', array_fill(0, count($codes), '?')) ?: 'NULL';
        $here = "EXISTS (SELECT 1 FROM problems WHERE problems.id = external_problems.problem_id AND problems.statement <> '')";

        $query->select('external_problems.*')
            ->selectRaw("(CASE WHEN external_problems.code IN ({$marks}) OR {$here} THEN 1 ELSE 0 END) AS ready", $codes)
            ->orderByDesc('ready');
    }

    /** Where the site takes a solution, with this problem already chosen when it can be. */
    public function submitUrl(): string
    {
        return match ($this->website) {
            'Codeforces' => preg_replace('~/problemset/problem/(\d+)/(\w+)$~', '/contest/$1/submit/$2', $this->link),
            'AtCoder' => preg_replace('~/tasks/(\w+)$~', '/submit?taskScreenName=$1', $this->link),
            default => $this->link,
        };
    }

    public function solves(): HasMany
    {
        return $this->hasMany(ExternalSolve::class);
    }
}
