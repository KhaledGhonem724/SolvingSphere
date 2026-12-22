<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromptProblemTest extends Model
{
    public $timestamps = false;

    protected $fillable = ['input', 'expected', 'is_sample'];

    protected $casts = ['is_sample' => 'boolean'];
}
