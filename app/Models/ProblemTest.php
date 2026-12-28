<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A hidden test of a problem from the workshop. */
class ProblemTest extends Model
{
    public $timestamps = false;

    protected $fillable = ['is_new', 'position', 'input', 'output'];

    protected $attributes = ['is_new' => false, 'output' => ''];

    protected $casts = ['is_new' => 'boolean', 'position' => 'integer'];
}
