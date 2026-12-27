<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A solution that somebody sent in the trial of a contest. */
class TrialTry extends Model
{
    protected $table = 'trial_tries';

    protected $fillable = ['problem_id', 'code', 'language', 'status', 'result', 'oj_response', 'judge_results'];

    protected $casts = ['judge_results' => 'array'];

    public function trial(): BelongsTo
    {
        return $this->belongsTo(ContestTrial::class, 'contest_trial_id');
    }

    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class)->withoutGlobalScope(Problem::VISIBLE);
    }
}
