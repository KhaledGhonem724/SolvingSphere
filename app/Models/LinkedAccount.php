<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The name a user has on another site, used only to read which problems they solved there. */
class LinkedAccount extends Model
{
    /** The sites that tell anyone what a user solved, and what a name there looks like. */
    public const HANDLES = [
        'Codeforces' => '/^[A-Za-z0-9_.-]{3,24}$/D',
        'AtCoder' => '/^[A-Za-z0-9_]{3,16}$/D',
    ];

    protected $fillable = ['user_id', 'website', 'handle', 'status', 'error', 'cursor', 'synced_at'];

    protected $casts = ['synced_at' => 'datetime', 'cursor' => 'integer'];

    /** @return Builder<ExternalSolve> What was read from this account */
    public function solves(): Builder
    {
        return ExternalSolve::where('user_id', $this->user_id)->where('verified', true)
            ->whereIn('external_problem_id', ExternalProblem::where('website', $this->website)->select('id'));
    }
}
