<?php

namespace App\Models;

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

    public function solves(): HasMany
    {
        return $this->hasMany(ExternalSolve::class);
    }
}
