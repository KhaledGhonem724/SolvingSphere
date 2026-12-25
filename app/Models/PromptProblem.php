<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromptProblem extends Model
{
    protected $fillable = ['slug', 'title', 'difficulty', 'statement', 'position'];

    public function tests(): HasMany
    {
        return $this->hasMany(PromptProblemTest::class)->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PromptAttempt::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
