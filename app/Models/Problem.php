<?php

namespace App\Models;

use App\Services\Arena\Languages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Problem extends Model
{
    use HasFactory;
    
    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    protected $fillable = ['problem_handle', 'link','website', 
                            'title', 'timelimit', 'memorylimit', 
                            'statement', 'testcases', 'notes', 'difficulty',
                            'type', 'details', 'judge'];

    /** Written on this site, not brought from another one. */
    public const OWN_SITE = 'SolvingSphere';

    /** Its problems are free to use (MIT), with our own words and solutions. They are kept and edited like ours. */
    public const EXERCISM = 'Exercism';

    /** code: write a program. fix: repair one. output: say what it prints. choice: pick answers. sql: write a query. */
    public const TYPES = ['code', 'fix', 'output', 'choice', 'sql'];

    /** Answered with a few words, and checked at once without running anything. */
    public const QUIZ_TYPES = ['output', 'choice'];

    protected $attributes = ['type' => 'code'];

    /** Holds the hidden tests and the answers, so it never goes to a page by itself. */
    protected $hidden = ['judge'];

    protected $casts = ['details' => 'array', 'judge' => 'array'];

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

    /** Where it is on another site, when it is read and solved there. */
    public function external(): HasOne
    {
        return $this->hasOne(ExternalProblem::class);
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

    /** @return list<array{input: string, output: string}> */
    public function hiddenTests(): array
    {
        return $this->judge['tests'] ?? [];
    }

    /**
     * What one test may use in a language. Our languages run inside WebAssembly, where the same program
     * needs longer than the limits of the problem expect. Problems keep their limits as text, such as "2 Sec" and "256 MB".
     *
     * @return array{seconds: float, mb: int}
     */
    public function limits(string $language = 'python'): array
    {
        $number = fn (?string $text, float $default) => preg_match('/\d+(\.\d+)?/', (string) $text, $match) && $match[0] > 0 ? (float) $match[0] : $default;

        return [
            'seconds' => min(20, Languages::timeFactor($language) * $number($this->timelimit, 2)),
            'mb' => (int) min(512, max(Languages::leastMemory($language), $number($this->memorylimit, 256))),
        ];
    }

    public function isQuiz(): bool
    {
        return in_array($this->type, self::QUIZ_TYPES, true);
    }

    public function isOwn(): bool
    {
        return in_array($this->website, [self::OWN_SITE, self::EXERCISM], true);
    }

    /** Only our own problems run here. The others are judged by their site, which has their hidden tests. */
    public function canBeJudged(): bool
    {
        return $this->isOwn() && ($this->isQuiz() || $this->sampleTests() !== []);
    }

    /** The same as canBeJudged(), in the database. */
    public function scopeJudgeable(Builder $query): void
    {
        $query->whereIn('problems.website', [self::OWN_SITE, self::EXERCISM])
            ->where(fn ($either) => $either->where('problems.testcases', 'like', '[{%')->orWhereIn('problems.type', self::QUIZ_TYPES));
    }

    /** Judged on a site that tells us the result, when the user has linked an account there. */
    public function isJudgedThere(): bool
    {
        return isset(LinkedAccount::HANDLES[$this->website]);
    }

    /** Problems whose result we can know, here or there. */
    public function scopeWithResult(Builder $query): void
    {
        $query->where(fn ($either) => $either->judgeable()->orWhereIn('problems.website', array_keys(LinkedAccount::HANDLES)));
    }

    /**
     * What the user did with these problems, by handle. Those they never tried are not in it.
     *
     * @return array<string, 'solved'|'attempted'>
     */
    public static function statesFor(User $user, Collection $problems): array
    {
        $results = Submission::where('owner_id', $user->user_handle)->whereIn('problem_id', $problems->pluck('id'))
            ->get(['problem_id', 'result'])->groupBy('problem_id');
        $elsewhere = ExternalProblem::whereIn('problem_id', $problems->pluck('id'))
            ->whereHas('solves', fn ($solves) => $solves->where('user_id', $user->user_handle))->pluck('problem_id')->flip();

        return $problems->filter(fn (self $problem) => $results->has($problem->id) || $elsewhere->has($problem->id))
            ->mapWithKeys(fn (self $problem) => [$problem->problem_handle => $elsewhere->has($problem->id)
                || $results[$problem->id]->contains('result', 'succeeded') ? 'solved' : 'attempted'])
            ->all();
    }

    /** What the user did with it: solved (here or on its site), attempted here, or todo. */
    public function scopeInState(Builder $query, User $user, string $state): void
    {
        $mine = fn ($submissions) => $submissions->where('owner_id', $user->user_handle);
        $succeeded = fn ($submissions) => $mine($submissions)->where('result', 'succeeded');
        $elsewhere = fn ($solves) => $solves->where('user_id', $user->user_handle);

        match ($state) {
            'solved' => $query->where(fn ($either) => $either->whereHas('submissions', $succeeded)->orWhereHas('external.solves', $elsewhere)),
            'attempted' => $query->whereHas('submissions', $mine)->whereDoesntHave('submissions', $succeeded),
            'todo' => $query->whereDoesntHave('submissions', $mine)->whereDoesntHave('external.solves', $elsewhere),
        };
    }

    /** @return list<string> Languages an answer may be written in */
    public function languages(): array
    {
        return match ($this->type) {
            'code' => Languages::available(),
            'fix' => [$this->details['language'] ?? 'python'],
            'sql' => ['sql'],
            default => ['text'],
        };
    }

    // very inportant to user friendly urls using problems handle 
    public function getRouteKeyName(): string
    {
        return 'problem_handle';
    }
}
