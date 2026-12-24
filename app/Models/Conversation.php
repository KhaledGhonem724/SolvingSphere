<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The chat of a group, or a private one between two people. */
class Conversation extends Model
{
    protected $fillable = ['group_id', 'first_id', 'second_id'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function first(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_id');
    }

    public function second(): BelongsTo
    {
        return $this->belongsTo(User::class, 'second_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /** The private chat of two people, whoever started it. */
    public static function between(User $a, User $b): ?self
    {
        return self::where(fn ($query) => $query->where('first_id', $a->user_handle)->where('second_id', $b->user_handle))
            ->orWhere(fn ($query) => $query->where('first_id', $b->user_handle)->where('second_id', $a->user_handle))->first();
    }

    /** The same, started now when there is none yet. */
    public static function open(User $from, User $to): self
    {
        return self::between($from, $to) ?? self::create(['first_id' => $from->user_handle, 'second_id' => $to->user_handle]);
    }

    /** What the user may read: their private chats, and the chats of groups they are a member of now. */
    public function scopeFor(Builder $query, User $user): void
    {
        $query->where(fn ($q) => $q->where('first_id', $user->user_handle)->orWhere('second_id', $user->user_handle)
            ->orWhereHas('group', fn ($group) => $group->where('status', VisibilityStatus::Visible)
                ->whereHas('members', fn ($members) => $members->where('users.user_handle', $user->user_handle))));
    }

    public function canBeReadBy(User $user): bool
    {
        return self::for($user)->whereKey($this->id)->exists();
    }

    /** The other person of a private chat, or null in a group. */
    public function otherThan(User $user): ?User
    {
        return $this->group_id ? null : ($this->first_id === $user->user_handle ? $this->second : $this->first);
    }

    /** @return Collection<int, string> handles of everyone in it */
    public function people(): Collection
    {
        return $this->group_id
            ? $this->group->members()->toBase()->pluck('users.user_handle')
            : collect([$this->first_id, $this->second_id]);
    }

    public function markRead(User $user, int $messageId): void
    {
        $key = ['conversation_id' => $this->id, 'user_id' => $user->user_handle];
        DB::table('conversation_reads')->insertOrIgnore($key + ['last_read_id' => 0, 'created_at' => now(), 'updated_at' => now()]);
        // A slow request must not turn read messages into new ones
        DB::table('conversation_reads')->where($key)->where('last_read_id', '<', $messageId)
            ->update(['last_read_id' => $messageId, 'updated_at' => now()]);
    }

    /** How many conversations have something new. */
    public static function unreadCount(User $user): int
    {
        return ChatMessage::unreadBy($user)->whereIn('conversation_id', self::for($user)->select('id'))->distinct()->count('conversation_id');
    }
}
