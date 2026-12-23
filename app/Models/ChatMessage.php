<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    protected $fillable = ['conversation_id', 'user_id', 'content', 'removed_at'];

    protected $casts = ['removed_at' => 'datetime'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** In a group, without the messages of people the user blocked. A private chat keeps what was said before the block. */
    public function scopeShownTo(Builder $query, User $user): void
    {
        $query->where(fn ($shown) => $shown
            ->whereNotIn('chat_messages.user_id', $user->blocked()->select('users.user_handle'))
            ->orWhereHas('conversation', fn ($conversation) => $conversation->whereNull('group_id')));
    }

    public function scopeUnreadBy(Builder $query, User $user): void
    {
        $query->shownTo($user)->where('chat_messages.user_id', '!=', $user->user_handle)->whereNull('chat_messages.removed_at')
            ->whereNotExists(fn ($reads) => $reads->from('conversation_reads')
                ->whereColumn('conversation_reads.conversation_id', 'chat_messages.conversation_id')
                ->where('conversation_reads.user_id', $user->user_handle)
                ->whereColumn('conversation_reads.last_read_id', '>=', 'chat_messages.id'));
    }
}
