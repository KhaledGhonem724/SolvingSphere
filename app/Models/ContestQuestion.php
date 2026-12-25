<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a contestant asks during a contest. An announcement of a coach is an answer without a question. */
class ContestQuestion extends Model
{
    protected $fillable = ['group_event_id', 'problem_id', 'user_id', 'question', 'answer', 'answered_at', 'is_public'];

    protected $casts = ['answered_at' => 'datetime', 'is_public' => 'boolean'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GroupEvent::class, 'group_event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Those for everybody, and those of one side: a person, or the players of a team.
     *
     * @param  list<string>  $side
     */
    public function scopeVisibleTo(Builder $query, array $side): void
    {
        $query->where(fn ($q) => $q->where('is_public', true)->orWhereIn('user_id', $side));
    }
}
