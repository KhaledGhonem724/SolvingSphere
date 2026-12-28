<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;


class Tag extends Model
{
    use HasFactory;


    protected $fillable = ['name'];

    /** Different spellings of one tag, in lower case, and the name to use. */
    private const ALIASES = [
        'breadth-first search' => 'Breadth First Search',
        'depth-first search' => 'Depth First Search',
        'greedy algorithm' => 'Greedy Algorithms',
        'hashmap' => 'Hash Maps',
        'set' => 'Sets',
    ];

    /** Finds a tag whatever its capital letters or spelling, or creates it. */
    public static function named(string $name): self
    {
        $name = self::ALIASES[strtolower(trim($name))] ?? trim($name);

        return self::whereRaw('LOWER(name) = ?', [strtolower($name)])->first() ?? self::createOrFirst(['name' => $name]);
    }

    /** Those that a problem or a blog has. One that only a secret problem has would tell what that is about. */
    public function scopeInUse(Builder $query): void
    {
        $query->where(fn (Builder $either) => $either->has('problems')->orHas('blogs'));
    }

    public function problems(): BelongsToMany { 
        return $this->belongsToMany(Problem::class, 'problem_tag', 'tag_id', 'problem_id'); 
    }
    public function blogs(): BelongsToMany { 
        return $this->belongsToMany(Blog::class, 'blog_tag', 'tag_id', 'blog_id'); 
    }
}