<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Problem extends Model
{
    use HasFactory;
    
    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    protected $fillable = ['problem_handle', 'link','website', 
                            'title', 'timelimit', 'memorylimit', 
                            'statement', 'testcases', 'notes', 'difficulty'];

    public function tags(): BelongsToMany { 
        return $this->belongsToMany(Tag::class, 'problem_tag', 'problem_id', 'tag_id'); 
    }
    
    public function sheets(): BelongsToMany { 
        return $this->belongsToMany(Sheet::class, 'sheet_problem', 'problem_id', 'sheet_id'); 
    }
    public function topics()
    {
        return $this->belongsToMany(Topic::class, 'topic_items', 'problem_id', 'topic_id')
            ->withPivot('external_link')
            ->withTimestamps();
    }


    public function submissions(): HasMany {
        return $this->hasMany(Submission::class, 'problem_id');
    }
    
    public function solutions(): HasMany { 
        return $this->hasMany(Solution::class, 'problem_id'); 
    }

    /**
     * Sample tests the judge can run. Older problems hold free text instead and have none.
     *
     * @return list<array{input: string, output: string}>
     */
    public function sampleTests(): array
    {
        $tests = json_decode($this->testcases, true);

        return is_array($tests) && array_is_list($tests)
            ? array_values(array_filter($tests, fn ($test) => is_string($test['input'] ?? null) && is_string($test['output'] ?? null)))
            : [];
    }

    // very inportant to user friendly urls using problems handle 
    public function getRouteKeyName(): string
    {
        return 'problem_handle';
    }
}
