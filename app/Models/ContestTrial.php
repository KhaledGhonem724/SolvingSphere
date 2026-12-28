<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One person who tries a contest in secret before it starts, with a clock of their own. Their solutions are in a table of
 * their own too, and count nowhere.
 */
class ContestTrial extends Model
{
    /** What a tester says about a problem. */
    public const LEVELS = ['easy', 'right', 'hard'];

    protected $fillable = ['user_id', 'started_at', 'notes'];

    protected $casts = ['started_at' => 'datetime', 'notes' => 'array'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(GroupEvent::class, 'group_event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function tries(): HasMany
    {
        return $this->hasMany(TrialTry::class);
    }

    /** As long as the contest, but the contest itself ends every trial of it. */
    public function endsAt(): ?Carbon
    {
        return $this->started_at?->copy()->addSeconds((int) $this->event->starts_at->diffInSeconds($this->event->ends_at))->min($this->event->starts_at);
    }

    /** @return 'waiting'|'running'|'over'|'closed' over: the time is up, and the problems can still be read. closed: the contest itself began */
    public function state(): string
    {
        return match (true) {
            $this->event->state() !== 'upcoming' => 'closed',
            $this->started_at === null => 'waiting',
            $this->endsAt()->isFuture() => 'running',
            default => 'over',
        };
    }

    /**
     * How it went with each problem.
     *
     * @param  list<int>  $problems  ids
     * @return list<array{state: 'none'|'tried'|'solved', wrong: int, minutes: ?int}>
     */
    public function cells(array $problems): array
    {
        $tries = $this->tries->sortBy('id')->where('status', 'done')->where('oj_response', '!=', Submission::NOT_COMPILED)->groupBy('problem_id');

        return array_map(function (int $id) use ($tries) {
            $all = $tries->get($id, collect())->values();
            $right = $all->search(fn (TrialTry $try) => $try->result === 'succeeded');

            return match (true) {
                $all->isEmpty() => ['state' => 'none', 'wrong' => 0, 'minutes' => null],
                $right === false => ['state' => 'tried', 'wrong' => $all->count(), 'minutes' => null],
                default => ['state' => 'solved', 'wrong' => $right, 'minutes' => (int) $this->started_at->diffInMinutes($all[$right]->created_at)],
            };
        }, $problems);
    }
}
