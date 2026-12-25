<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A team in one contest: its name then, and the people who play for it there. */
class ContestTeam extends Model
{
    protected $fillable = ['group_event_id', 'team_id', 'name', 'place'];

    protected $casts = ['place' => 'integer'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GroupEvent::class, 'group_event_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'contest_players', 'contest_team_id', 'user_id')->withPivot('group_event_id')->orderBy('users.name');
    }

    /** @param  list<string>  $handles */
    public function setPlayers(array $handles): void
    {
        $this->players()->syncWithPivotValues($handles, ['group_event_id' => $this->group_event_id]);
    }
}
