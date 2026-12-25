<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The best result of a child in one level. */
class ChildProgress extends Model
{
    protected $table = 'child_progress';

    protected $fillable = ['level', 'stars', 'blocks'];

    protected $casts = ['stars' => 'integer', 'blocks' => 'array'];
}
