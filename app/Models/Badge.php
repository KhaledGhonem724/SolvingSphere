<?php

namespace App\Models;

use App\Notifications\SiteNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Badge extends Model
{
    protected $fillable = ['title', 'goal', 'link', 'owner_id', 'metric', 'threshold'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Gives the badge, and tells the user the first time. */
    public function giveTo(User $user): void
    {
        if ($this->users()->syncWithoutDetaching([$user->user_handle])['attached'] !== []) {
            $user->notify(new SiteNotification('badge', $this->title, '/profile'));
        }
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_badge', 'badge_id', 'user_id')->withTimestamps();
    }
}
