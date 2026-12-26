<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Communities against each other, in two contests of the whole site. In the qualifier all teams solve the same problems at
 * the same time, and each community has its own order. The best of each go to the final, with some of the others.
 * ChampionshipSeats chooses them.
 */
class Championship extends Model
{
    /** Between the end of the qualifier and the start of the final, so there is time to judge and to choose. Minutes. */
    public const BREAK = 60;

    protected $fillable = ['title', 'description', 'user_id', 'places', 'wildcards', 'settled_at'];

    protected $casts = ['places' => 'integer', 'wildcards' => 'integer', 'settled_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(GroupEvent::class);
    }

    public function qualifier(): HasOne
    {
        return $this->hasOne(GroupEvent::class)->where('round', 'qualifier');
    }

    public function final(): HasOne
    {
        return $this->hasOne(GroupEvent::class)->where('round', 'final');
    }

    public function url(): string
    {
        return "/championships/{$this->id}";
    }

    /** @return 'open'|'qualifier'|'results'|'final_ahead'|'final'|'ended' what happens now */
    public function stage(): string
    {
        [$qualifier, $final] = [$this->qualifier->state(), $this->final->state()];

        return match (true) {
            $qualifier === 'upcoming' => 'open',
            $qualifier === 'running' => 'qualifier',
            $final === 'ended' => 'ended',
            $final === 'running' => 'final',
            $this->settled_at === null => 'results',
            default => 'final_ahead',
        };
    }
}
