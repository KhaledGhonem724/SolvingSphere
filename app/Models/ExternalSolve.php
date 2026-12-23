<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A problem that a user solved on another site. It never counts in scores, badges or contests here. */
class ExternalSolve extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['user_id', 'external_problem_id', 'verified', 'solved_at'];

    protected $casts = ['verified' => 'boolean', 'solved_at' => 'datetime'];

    public function externalProblem(): BelongsTo
    {
        return $this->belongsTo(ExternalProblem::class);
    }
}
