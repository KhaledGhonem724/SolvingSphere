<?php

namespace App\Models;

use App\Services\Workshop\DraftCheck;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/** The workshop side of a problem: the programs that make and prove its tests, and the people who prepare it. */
class ProblemDraft extends Model
{
    /** People who say yes before a problem is ready for a big contest. */
    public const APPROVALS = 2;

    /**
     * What the author says about a solution. The check proves it.
     * main: gives the answers. right: another way to them. slow: right, but takes too long. wrong: has a mistake.
     */
    public const KINDS = ['main', 'right', 'slow', 'wrong'];

    protected $fillable = ['samples', 'manual', 'script', 'stress', 'programs', 'solutions'];

    protected $attributes = [
        'samples' => '[]', 'manual' => '[]', 'script' => '', 'stress' => '', 'solutions' => '[]',
        'programs' => '{"generator":null,"validator":null,"checker":null}',
    ];

    protected $casts = ['samples' => 'array', 'manual' => 'array', 'programs' => 'array', 'solutions' => 'array', 'report' => 'array'];

    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class)->withoutGlobalScope(Problem::VISIBLE);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id', 'user_handle');
    }

    /** Those who may open it now. */
    public function reviewers(): BelongsToMany
    {
        return $this->everyReviewer()->wherePivot('is_active', true)->orderByPivot('created_at');
    }

    /** Also those who left. They have read it. */
    public function everyReviewer(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'draft_reviewers', 'problem_draft_id', 'user_id')->withPivot('note', 'approved_hash', 'is_active', 'seen_at')->withTimestamps();
    }

    /** Those who write problems, or run a community. Reviewers need no right but the invitation. */
    public static function mayWrite(User $user): bool
    {
        return $user->hasAuthority('manage_problems') || DB::table('group_members')->where('user_id', $user->user_handle)
            ->where('status', 'active')->whereIn('role', ['admin', 'coach'])->exists();
    }

    /** Drafts that this person may open. */
    public function scopeOpenTo(Builder $query, User $user): void
    {
        $query->where(fn ($either) => $either->where('author_id', $user->user_handle)
            ->orWhereHas('reviewers', fn ($reviewers) => $reviewers->where('users.user_handle', $user->user_handle)));
    }

    /** Staff read how a problem was made once it is public. */
    public function opensFor(User $user): bool
    {
        return $this->author_id === $user->user_handle || $this->reviewers->contains($user)
            || ($user->hasAuthority('manage_problems') && (! $this->problem->is_secret || $this->hadItsContests()));
    }

    /** A contest made it public without the author, and none with it runs or comes now. */
    private function hadItsContests(): bool
    {
        return Problem::whereKey($this->problem_id)->exists() && GroupEvent::where('type', 'contest')->where('ends_at', '>', now())
            ->whereHas('allProblems', fn ($problems) => $problems->whereKey($this->problem_id))->doesntExist();
    }

    /**
     * Who knew these problems before the others: who prepared them, and who tried them before a contest. What they solve
     * does not count in a contest. Somebody who was only invited to review one, and never opened it, knows nothing.
     *
     * @param  iterable<int>  $problems  ids
     * @return array<int, list<string>> handles by the id of the problem
     */
    public static function insiders(iterable $problems, int $contest): array
    {
        $drafts = self::whereIn('problem_id', $problems)->with(['everyReviewer' => fn ($reviewers) => $reviewers->select('user_handle')->wherePivotNotNull('seen_at')])->get(['id', 'problem_id', 'author_id']);
        $known = $drafts->mapWithKeys(fn (self $draft) => [$draft->problem_id => array_filter([$draft->author_id, ...$draft->everyReviewer->modelKeys()])])->all();

        // A trial of another contest matters only for a problem that was secret then
        $testers = DB::table('contest_trials')->whereNotNull('started_at')->join('group_event_problem', 'group_event_problem.group_event_id', '=', 'contest_trials.group_event_id')
            ->whereIn('problem_id', $problems)
            ->where(fn ($either) => $either->where('contest_trials.group_event_id', $contest)->orWhereIn('problem_id', $drafts->pluck('problem_id')))
            ->get(['problem_id', 'user_id']);
        foreach ($testers as $tester) {
            $known[$tester->problem_id][] = $tester->user_id;
        }

        return array_map(fn (array $handles) => array_values(array_unique($handles)), $known);
    }

    /** Changes with everything that the check looks at. */
    public function contentHash(): string
    {
        return hash('sha256', json_encode([
            $this->samples, $this->manual, $this->script, $this->stress, $this->programs, $this->solutions,
            $this->problem->timelimit, $this->problem->memorylimit, $this->problem->details['compare'] ?? 'lines',
        ], JSON_THROW_ON_ERROR));
    }

    /** Changes also with what people read. */
    public function reviewHash(): string
    {
        return hash('sha256', json_encode([$this->contentHash(), $this->problem->title, $this->problem->statement], JSON_THROW_ON_ERROR));
    }

    /**
     * What a good problem has and this one does not.
     *
     * @return list<'statement'|'difficulty'|'samples'|'validator'|'main'|'checker'|'generator'|'tests'|'second'|'wrong'|'stress'>
     */
    public function missing(): array
    {
        $kinds = array_column($this->solutions, 'kind');
        $lines = DraftCheck::expand($this->script);

        return array_keys(array_filter([
            'statement' => trim((string) $this->problem->statement) === '',
            'difficulty' => $this->problem->difficulty === null,
            ...array_fill_keys($this->cannotStart(), true),
            'tests' => count($this->manual) + count($lines) < DraftCheck::LEAST_TESTS,
            'second' => array_intersect(['right', 'slow'], $kinds) === [],
            'wrong' => ! in_array('wrong', $kinds, true),
            'stress' => $this->stress === '',
        ]));
    }

    /**
     * Without these there is nothing to check.
     *
     * @return list<'samples'|'validator'|'main'|'checker'|'generator'>
     */
    public function cannotStart(): array
    {
        return array_keys(array_filter([
            'samples' => $this->samples === [],
            'validator' => empty($this->programs['validator']),
            'main' => ! in_array('main', array_column($this->solutions, 'kind'), true),
            'checker' => ($this->problem->details['compare'] ?? '') === 'checker' && empty($this->programs['checker']),
            'generator' => ($this->stress !== '' || DraftCheck::expand($this->script) !== []) && empty($this->programs['generator']),
        ]));
    }

    /** The last check passed, nothing that matters changed since, and nothing is missing. */
    public function isChecked(): bool
    {
        return $this->passed_hash !== null && $this->passed_hash === $this->contentHash() && $this->missing() === [];
    }

    public function approvals(): int
    {
        $hash = $this->reviewHash();

        return $this->reviewers->filter(fn (User $reviewer) => $reviewer->pivot->approved_hash === $hash)->count();
    }

    /** Good enough for a contest between communities. */
    public function isReady(): bool
    {
        return $this->isChecked() && $this->approvals() >= self::APPROVALS;
    }

    /** @return 'checking'|'ready'|'checked'|'draft' */
    public function state(): string
    {
        return match (true) {
            $this->check_id !== null => 'checking',
            $this->isReady() => 'ready',
            $this->isChecked() => 'checked',
            default => 'draft',
        };
    }
}
