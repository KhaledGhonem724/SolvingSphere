<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;



class Submission extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'language',
        'result',
        'oj_response',
        'original_link',
        'ai_response',
        'owner_id',
        'problem_id',
        'status',
        'judge_results',
        'hint_status',
        'hint_requested_at',
    ];

    protected $casts = [
        'judge_results' => 'array',
        'hint_requested_at' => 'datetime',
    ];
    // $table->enum('language',['cpp', 'java', 'python'])->default('cpp');
    // $table->enum('result',['solved', 'attempted', 'todo'])->default('todo');

    /**
     * The slowest test and the most memory, and how that compares with the accepted answers of other people
     * in the same language. Null until it is accepted.
     *
     * @return array{ms: int, mb: ?int, faster: ?int, lighter: ?int}|null
     */
    public function standing(): ?array
    {
        $cost = fn (?array $results) => [max([0, ...array_column($results ?? [], 'ms')]), max([0, ...array_column($results ?? [], 'mb')])];
        if ($this->status !== 'done' || $this->result !== 'succeeded' || ! $this->judge_results) {
            return null;
        }
        [$ms, $mb] = $cost($this->judge_results);

        $others = self::where('problem_id', $this->problem_id)->where('language', $this->language)
            ->where('status', 'done')->where('result', 'succeeded')->where('owner_id', '!=', $this->owner_id)
            ->latest('id')->limit(300)->get(['owner_id', 'judge_results'])->unique('owner_id')->map(fn ($other) => $cost($other->judge_results));
        // With fewer people the numbers say nothing
        $share = fn (int $i, int $mine) => $others->count() < 3 ? null
            : (int) round(100 * $others->filter(fn ($other) => $other[$i] > $mine)->count() / $others->count());

        return ['ms' => $ms, 'mb' => $mb ?: null, 'faster' => $share(0, $ms), 'lighter' => $mb ? $share(1, $mb) : null];
    }

    // Relationships
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id', 'user_handle');
    }

    public function problem()
    {
        return $this->belongsTo(Problem::class, 'problem_id');
    }
}
