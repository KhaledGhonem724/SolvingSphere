<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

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
