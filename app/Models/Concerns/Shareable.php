<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** An owner decides who sees it: everybody, or those who have its link. The model says in URL where it opens. */
trait Shareable
{
    public function initializeShareable(): void
    {
        $this->mergeCasts(['recommended_at' => 'datetime']);
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user !== null && $this->owner_id === $user->user_handle;
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn ($either) => $either->where('visibility', 'public')->orWhere('owner_id', $user->user_handle));
    }

    public function isVisibleTo(?User $user): bool
    {
        return $this->visibility === 'public' || $this->isOwnedBy($user);
    }

    /** Changes who can see it. One that was public gets a new link, because others may know the old one. */
    public function setVisibility(string $visibility): void
    {
        if ($visibility === 'private' && $this->visibility !== 'private') {
            $this->share_token = (string) Str::uuid();
        }
        $this->visibility = $visibility;
        if ($visibility === 'private') {
            // Nobody else finds it in the lists any more
            $this->recommended_at = null;
        }
    }

    /** The staff say that it is good, or take that back. Only what everybody can see gets the mark. */
    public function recommend(bool $recommended): void
    {
        // Straight in the table: it is not a change of the owner, and the owner may close the list at the same moment
        static::whereKey($this->getKey())->when($recommended, fn (Builder $query) => $query->where('visibility', 'public'))
            ->toBase()->update(['recommended_at' => $recommended ? now() : null]);
        $this->refresh();
    }

    public function scopeRecommendedFirst(Builder $query): void
    {
        $query->orderByDesc('recommended_at');
    }

    /** Whether somebody who opened it with this link may still see it */
    public function opensWith(?string $token): bool
    {
        return $this->share_token !== null && $token !== null && hash_equals($this->share_token, $token);
    }

    /** Where this user opens it. Give it only to those who may see it, because it can have the private link. */
    public function urlFor(?User $user): string
    {
        return static::URL.($this->isVisibleTo($user) ? "/{$this->id}" : "/shared/{$this->share_token}");
    }
}
