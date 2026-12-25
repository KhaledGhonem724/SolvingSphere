<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Three people and one in reserve, who play contests together. A person is in one team of each community. */
class Team extends Model
{
    /** How many play in a contest. */
    public const PLAYERS = 3;

    /** The players and the reserve. */
    public const PLACES = 4;

    protected $fillable = ['group_id', 'name', 'captain_id', 'coach_id'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_id');
    }

    /** Also those who have not answered their invitation. */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_members', 'team_id', 'user_id')->withPivot('status', 'is_reserve')->withTimestamps()
            ->orderByPivot('is_reserve')->orderByPivot('created_at')->orderBy('users.user_handle');
    }

    public function members(): BelongsToMany
    {
        return $this->people()->wherePivot('status', 'active');
    }

    /** The contests it played. */
    public function entries(): HasMany
    {
        return $this->hasMany(ContestTeam::class);
    }

    /** The team that a person plays in. */
    public static function of(Group $group, string $handle): ?self
    {
        return $group->teams()->whereHas('members', fn ($members) => $members->where('users.user_handle', $handle))->first();
    }

    /** Takes a person or an invitation out. The next one becomes captain, and a team with nobody in it goes. */
    public function remove(string $handle): void
    {
        $this->people()->detach($handle);

        $left = $this->members()->pluck('users.user_handle');
        if ($left->isEmpty()) {
            $this->delete();
        } elseif ($this->captain_id === $handle || $this->captain_id === null) {
            $this->update(['captain_id' => $left->first()]);
        }
    }

    /** For somebody who is no longer in the community. */
    public static function removeEverywhere(Group $group, string $handle): void
    {
        $group->teams()->whereHas('people', fn ($people) => $people->where('users.user_handle', $handle))->get()
            ->each(fn (Team $team) => $team->remove($handle));
    }
}
