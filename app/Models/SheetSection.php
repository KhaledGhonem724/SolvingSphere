<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A part of a sheet with a title, such as "Warm up". */
class SheetSection extends Model
{
    public const MAX = 50;

    public $timestamps = false;

    protected $fillable = ['title', 'position'];
}
