<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/** A child's account, made by a parent. It opens the kids' pages and nothing else. */
class Child extends Authenticatable
{
    public const AVATARS = ['lion', 'cat', 'panda', 'fox', 'rabbit', 'owl', 'turtle', 'whale', 'robot', 'rocket'];

    /** How many children one parent can add. */
    public const PER_PARENT = 6;

    protected $table = 'children';

    protected $authPasswordName = 'pin';

    /** Children are not remembered on a device after they leave. */
    protected $rememberTokenName = '';

    protected $fillable = ['parent_id', 'player_number', 'pin', 'nickname', 'avatar', 'hat', 'theme', 'last_played_at'];

    protected $hidden = ['pin', 'parent_id'];

    protected $casts = ['pin' => 'hashed', 'last_played_at' => 'datetime'];

    public function progress(): HasMany
    {
        return $this->hasMany(ChildProgress::class);
    }

    /** Chosen by the site, so that nobody puts a child's name in it. */
    public static function newNumber(): string
    {
        do {
            $number = (string) random_int(1_000_000, 9_999_999);
        } while (self::where('player_number', $number)->exists());

        return $number;
    }

    /** Changes with the secret number, so that a new one closes the game on other devices. */
    public function sessionKey(): string
    {
        return hash('sha256', $this->pin);
    }
}
