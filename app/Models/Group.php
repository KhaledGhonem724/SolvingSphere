<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends Model
{
    /** What members can share in a group, by relation name. */
    public const ITEMS = ['sheets', 'topics', 'blogs'];

    protected $fillable = ['name', 'description', 'membership', 'owner_id', 'status'];

    protected $attributes = ['status' => 'visible'];

    protected $casts = ['status' => VisibilityStatus::class];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Everyone with a row, including people who are only invited or waiting. */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members', 'group_id', 'user_id')
            ->withPivot('role', 'status')->withTimestamps();
    }

    public function members(): BelongsToMany
    {
        return $this->people()->wherePivot('status', 'active');
    }

    public function sheets(): BelongsToMany
    {
        return $this->belongsToMany(Sheet::class, 'group_sheet')->withTimestamps();
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'group_topic')->withTimestamps();
    }

    public function blogs(): BelongsToMany
    {
        return $this->belongsToMany(Blog::class, 'group_blog')->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(GroupPost::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(GroupEvent::class);
    }

    /** 'admin' or 'member', or null for someone who is not an active member. */
    public function roleOf(User $user): ?string
    {
        return $this->members()->whereKey($user->user_handle)->first()?->pivot->role;
    }

    /** Posts, events and members. The page itself says less to people who have not joined. */
    public function canBeReadBy(User $user): bool
    {
        return self::listedFor($user)->whereKey($this->id)->exists()
            && ($this->membership === 'open' || $this->roleOf($user) || $user->hasAuthority('manage_groups'));
    }

    /** Invite-only groups are listed only for the people in them, hidden groups only for their owner. Staff see all. */
    public function scopeListedFor(Builder $query, User $user): void
    {
        if ($user->hasAuthority('manage_groups')) {
            return;
        }

        $query->where(fn ($q) => $q->where('status', VisibilityStatus::Visible)->orWhere('owner_id', $user->user_handle))
            ->where(fn ($q) => $q->where('membership', '!=', 'invite')
                ->orWhereHas('people', fn ($people) => $people->where('users.user_handle', $user->user_handle)));
    }
}
