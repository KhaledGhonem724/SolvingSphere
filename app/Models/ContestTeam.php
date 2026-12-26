<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A team in one contest: its name then, and the people who play for it there. Without a team of a community it was made for
 * this contest only, or it is one person who plays alone.
 */
class ContestTeam extends Model
{
    protected $fillable = ['group_event_id', 'team_id', 'group_id', 'name', 'place', 'captain_id', 'code', 'source_id', 'seat', 'declined_at'];

    protected $hidden = ['code'];

    protected $casts = ['place' => 'integer', 'declined_at' => 'datetime'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GroupEvent::class, 'group_event_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** The community it plays for, also when the team is gone. */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'contest_players', 'contest_team_id', 'user_id')->withPivot('group_event_id')->orderBy('users.name');
    }

    /** Who may change it: the captain of the team, who can be another person than when it entered. */
    public function isRunBy(User $user): bool
    {
        return (($this->team ?? $this)->captain_id ?? $this->players->first()?->user_handle) === $user->user_handle;
    }

    /** Everybody sees it on the page of the contest, so communities that are not for everybody are not named. */
    public function communityName(): ?string
    {
        return $this->group && $this->group->status === VisibilityStatus::Visible && $this->group->membership !== 'invite' ? $this->group->name : null;
    }

    /** @param  list<string>  $handles */
    public function setPlayers(array $handles): void
    {
        $this->players()->syncWithPivotValues($handles, ['group_event_id' => $this->group_event_id]);
    }
}
