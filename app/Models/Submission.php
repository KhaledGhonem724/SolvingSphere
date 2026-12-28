<?php

namespace App\Models;

use App\Services\ContestBoard;
use App\Services\UserStats;
use Illuminate\Database\Eloquent\Builder;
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
        'group_event_id',
        'status',
        'judge_results',
        'hint_status',
        'hint_requested_at',
    ];

    protected $casts = [
        'judge_results' => 'array',
        'hint_requested_at' => 'datetime',
        'voided_at' => 'datetime',
    ];

    /** The judge found nothing to run. In a contest that is not a wrong try. */
    public const NOT_COMPILED = 'The code does not compile';

    protected static function booted(): void
    {
        static::saved(function (Submission $submission) {
            if ($submission->status === 'done' && ($submission->wasRecentlyCreated || $submission->wasChanged(['status', 'result']))) {
                rescue(fn () => ContestBoard::changed($submission));
            }
        });
    }

    /** Without what the scoreboard of a contest hides from this person now. */
    public function scopeWithoutHidden(Builder $query, ?User $viewer): void
    {
        foreach (GroupEvent::frozen() as $event) {
            if ($event->isRunBy($viewer)) {
                continue;
            }
            // "Not null" is said too, or a solution without a contest is neither in it nor outside it
            $query->whereNot(fn ($hidden) => $hidden->whereIn('problem_id', $event->problems->modelKeys())
                ->whereBetween('created_at', [$event->freezesAt(), $event->ends_at])
                ->whereNotIn('owner_id', $event->side($viewer))
                ->where(fn ($its) => $event->isSiteWide() ? $its->whereNotNull('group_event_id')->where('group_event_id', $event->id)
                    : $its->whereIn('owner_id', fn ($members) => $members->select('user_id')->from('group_members')->where('group_id', $event->group_id))));
        }
    }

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

    /** Keeps the result, then does what depends on it: reviews and badges. */
    public function finish(bool $solved, string $message, ?array $results): void
    {
        // Before the result is shown, so the page gets both. A problem here must not lose the result.
        rescue(fn () => ProblemReview::record($this, $solved));

        $this->update([
            'status' => 'done',
            'result' => $solved ? 'succeeded' : 'failed',
            'oj_response' => $message,
            'judge_results' => $results,
        ]);

        rescue(fn () => app(UserStats::class)->award($this->owner));
    }

    /**
     * Problems that a user solved on another site count here too, once the account is shown to be theirs
     * and the problem has a page here. The code stays there.
     *
     * @param  Builder<ExternalSolve>|HasMany<ExternalSolve, ExternalProblem>  $solves
     */
    public static function countSolves(Builder|HasMany $solves): void
    {
        $solves->where('verified', true)->with('externalProblem:id,problem_id')
            ->whereHas('externalProblem', fn ($external) => $external->whereNotNull('problem_id'))
            ->get()->each(function (ExternalSolve $solve) {
                $about = ['owner_id' => $solve->user_id, 'problem_id' => $solve->externalProblem->problem_id];
                if (self::where($about)->where('status', 'done')->where('result', 'succeeded')->doesntExist()) {
                    self::forceCreate($about + [
                        'code' => '', 'language' => 'other', 'status' => 'done', 'result' => 'succeeded', 'oj_response' => 'Accepted',
                        'created_at' => $solve->solved_at, 'updated_at' => now(),
                    ]);
                }
            });
    }

    // Relationships
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id', 'user_handle');
    }

    public function problem()
    {
        return $this->belongsTo(Problem::class, 'problem_id')->withoutGlobalScope(Problem::VISIBLE);
    }
}
