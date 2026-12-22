<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    protected $fillable = ['user_id', 'title', 'content', 'audience', 'authority_id'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(Authority::class);
    }

    public function scopeForEveryone(Builder $query): void
    {
        $query->where('audience', 'everyone');
    }

    /** Announcements to all admins and to the authorities this admin has. */
    public function scopeForAdmin(Builder $query, User $admin): void
    {
        $query->where('audience', 'admins')->where(fn ($q) => $q->whereNull('authority_id')
            ->orWhereHas('authority.roles', fn ($roles) => $roles->where('roles.id', $admin->role_id)));
    }
}
