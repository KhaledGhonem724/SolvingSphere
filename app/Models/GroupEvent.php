<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** An assignment or a contest: problems a group solves before an end time. A contest without a group is for the whole site. */
class GroupEvent extends Model
{
    public const TYPES = ['assignment', 'contest'];

    /** Hidden results are not hidden for ever, also when no coach shows them. */
    private const DAYS_HIDDEN = 3;

    protected $fillable = [
        'group_id', 'user_id', 'type', 'title', 'description', 'starts_at', 'ends_at', 'for_teams', 'freeze_minutes', 'revealed_at', 'settled_at',
    ];

    protected $attributes = ['for_teams' => false, 'freeze_minutes' => 0];

    protected $casts = [
        'starts_at' => 'datetime', 'ends_at' => 'datetime', 'for_teams' => 'boolean', 'freeze_minutes' => 'integer',
        'revealed_at' => 'datetime', 'settled_at' => 'datetime',
    ];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** Set for its two contests, and "round" says which one this is: "qualifier" or "final". */
    public function championship(): BelongsTo
    {
        return $this->belongsTo(Championship::class);
    }

    public function problems(): BelongsToMany
    {
        return $this->belongsToMany(Problem::class, 'group_event_problem')->withPivot('position')->orderByPivot('position');
    }

    /** With those that are secret until it starts. Only for counting them, and for people who may know them. */
    public function allProblems(): BelongsToMany
    {
        return $this->problems()->withoutGlobalScope(Problem::VISIBLE);
    }

    /** The teams that play this contest. In one of the whole site also each person who plays alone. */
    public function entries(): HasMany
    {
        return $this->hasMany(ContestTeam::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ContestQuestion::class);
    }

    /** Those who try it in secret before it starts. */
    public function trials(): HasMany
    {
        return $this->hasMany(ContestTrial::class);
    }

    /**
     * Who saw the problems before does not play. In a championship the teams of the qualifier can reach the final.
     *
     * @param  list<string>  $players
     */
    public function refuseTesters(array $players): void
    {
        $events = $this->championship_id ? self::where('championship_id', $this->championship_id)->pluck('id') : [$this->id];
        if (ContestTrial::whereIn('group_event_id', $events)->whereIn('user_id', $players)->exists()) {
            throw ValidationException::withMessages(['entry' => $text = 'Who tries this contest before it starts cannot play in it.', 'players' => $text]);
        }
    }

    public function url(): string
    {
        return $this->isSiteWide() ? "/contests/{$this->id}" : "/groups/{$this->group_id}/events/{$this->id}";
    }

    public function isSiteWide(): bool
    {
        return $this->group_id === null;
    }

    /** People play with a team or after they registered. In a community everybody plays who is a member. */
    public function hasEntries(): bool
    {
        return $this->for_teams || $this->isSiteWide();
    }

    /** Coaches of the community, or the staff for a contest of the whole site. */
    public function isRunBy(?User $user): bool
    {
        return $user !== null && ($this->isSiteWide() ? $user->hasAuthority('manage_contests') : $user->can('coach', $this->group));
    }

    /**
     * What was sent in this contest. Communities also count what their members send from the page of the problem at that time,
     * but nothing that was sent in another contest.
     *
     * @return Builder<Submission>
     */
    public function solutions(): Builder
    {
        return $this->sentMeanwhile()->where(fn (Builder $its) => $its->where('group_event_id', $this->id)
            ->when(! $this->isSiteWide(), fn (Builder $either) => $either->orWhereNull('group_event_id')));
    }

    /** @return Builder<Submission> */
    public function sentMeanwhile(): Builder
    {
        return Submission::whereIn('problem_id', $this->problems()->select('problems.id'))->whereBetween('submissions.created_at', [$this->starts_at, $this->ends_at]);
    }

    /** What was sent from this moment on is not on the scoreboard until a coach shows it. */
    public function freezesAt(): ?Carbon
    {
        return $this->type === 'contest' && $this->freeze_minutes > 0
            ? $this->ends_at->copy()->subMinutes($this->freeze_minutes)->max($this->starts_at) : null;
    }

    public function isFrozen(): bool
    {
        return $this->revealed_at === null && (bool) $this->freezesAt()?->lte(now()) && $this->ends_at->gt(now()->subDays(self::DAYS_HIDDEN));
    }

    /** It is over, everybody may know how it ended, and nothing changes that any more. */
    public function hasFinalResults(): bool
    {
        // Solutions sent in the last minute may still wait. One that hangs does not hold the results back for long
        return $this->state() === 'ended' && ! $this->isFrozen()
            && ! ($this->ends_at->gt(now()->subHour()) && $this->solutions()->whereIn('status', ['queued', 'running', 'sent'])->exists());
    }

    /**
     * Whose results and questions a person shares: those of the team in this contest, or only their own.
     *
     * @return list<string>
     */
    public function side(?User $user): array
    {
        return $this->entryOf($user)?->players->modelKeys() ?? ($user ? [$user->user_handle] : []);
    }

    public function entryOf(?User $user): ?ContestTeam
    {
        return $user && $this->hasEntries()
            ? $this->entries()->whereHas('players', fn ($players) => $players->where('users.user_handle', $user->user_handle))->with('players')->first()
            : null;
    }

    public function isPlayer(?User $user): bool
    {
        return $user !== null && ($this->hasEntries() ? $this->entryOf($user) !== null : $this->group->roleOf($user) !== null);
    }

    /** @return Collection<int, self> all contests whose last results are hidden now */
    public static function frozen(): Collection
    {
        return self::where('type', 'contest')->where('freeze_minutes', '>', 0)->whereNull('revealed_at')
            ->where('starts_at', '<=', now())->where('ends_at', '>', now()->subDays(self::DAYS_HIDDEN))
            ->with(['group', 'problems:id'])->get()->filter->isFrozen()->values();
    }

    public function state(): string
    {
        return match (true) {
            $this->starts_at->isFuture() => 'upcoming',
            $this->ends_at->isPast() => 'ended',
            default => 'running',
        };
    }

    /** Events of the groups the user is a member of. */
    public function scopeOfMember(Builder $query, User $user): void
    {
        $query->whereHas('group', fn ($group) => $group->where('status', VisibilityStatus::Visible)
            ->whereHas('members', fn ($members) => $members->where('users.user_handle', $user->user_handle)));
    }

    /** Those whose rules hold for a person. Anybody can enter a contest of the whole site, and help somebody in it. */
    public function scopeRuling(Builder $query, User $user): void
    {
        $query->where(fn (Builder $either) => $either->whereNull('group_id')->orWhere(fn (Builder $theirs) => $theirs->ofMember($user)));
    }

    /** Contests of communities that did not end, for a page that everybody sees. */
    public function scopeAheadInCommunities(Builder $query, ?User $viewer): void
    {
        $query->where('type', 'contest')->where('ends_at', '>', now())->whereHas('group', fn ($group) => $group->showingEventsTo($viewer))
            ->with('group:id,name,slug,membership')->orderBy('starts_at');
    }

    /** Running contests with a problem. */
    public function scopeRunningWith(Builder $query, int $problemId): void
    {
        $query->where('type', 'contest')->where('starts_at', '<=', now())->where('ends_at', '>=', now())
            ->whereHas('problems', fn ($problems) => $problems->whereKey($problemId));
    }

    /**
     * Where a solution counts that is sent now: in the contest whose page it comes from, else in one of the whole site that
     * the person plays, so nothing is lost when it is sent from the page of the problem.
     */
    public static function counting(User $user, int $problemId, int $from): ?self
    {
        return self::runningWith($problemId)->get()->filter(fn (self $event) => $event->id === $from || $event->isSiteWide())
            ->sortByDesc(fn (self $event) => $event->id === $from)->first(fn (self $event) => $event->isPlayer($user));
    }

    /** During a contest there are no AI hints on its problems. */
    public static function inContest(User $user, int $problemId): bool
    {
        return self::ruling($user)->runningWith($problemId)->exists();
    }

    /** During a contest people read only the code of their own team. Coaches read all of it. */
    public static function hidesCode(User $user, Submission $submission): bool
    {
        return self::ruling($user)->runningWith($submission->problem_id)->with('group')->get()
            ->contains(fn (self $event) => ! in_array($submission->owner_id, $event->side($user), true) && ! $event->isRunBy($user));
    }
}
