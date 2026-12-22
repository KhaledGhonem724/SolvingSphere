<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PromptAttempt extends Model
{
    protected $fillable = [
        'prompt_problem_id', 'owner_id', 'number', 'prompt', 'status', 'code', 'passed', 'total', 'results',
        'score_parts', 'score', 'error', 'model', 'prompt_tokens', 'completion_tokens', 'model_ms',
    ];

    protected $casts = ['results' => 'array', 'score_parts' => 'array'];

    public function problem(): BelongsTo
    {
        return $this->belongsTo(PromptProblem::class, 'prompt_problem_id');
    }
}
