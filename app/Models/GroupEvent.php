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

/** An assignment or a contest: problems a group solves before an end time. */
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

    public function problems(): BelongsToMany
    {
        return $this->belongsToMany(Problem::class, 'group_event_problem')->withPivot('position')->orderByPivot('position');
    }

    /** With those that are secret until it starts. Only for counting them, and for people who may know them. */
    public function allProblems(): BelongsToMany
    {
        return $this->problems()->withoutGlobalScope(Problem::VISIBLE);
    }

    /** The teams that play this contest. */
    public function entries(): HasMany
    {
        return $this->hasMany(ContestTeam::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ContestQuestion::class);
    }

    public function url(): string
    {
        return "/groups/{$this->group_id}/events/{$this->id}";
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

    /**
     * Whose results and questions a person shares: those of the team in this contest, or only their own.
     *
     * @return list<string>
     */
    public function side(User $user): array
    {
        return $this->entryOf($user)?->players->modelKeys() ?? [$user->user_handle];
    }

    public function entryOf(User $user): ?ContestTeam
    {
        return $this->for_teams
            ? $this->entries()->whereHas('players', fn ($players) => $players->where('users.user_handle', $user->user_handle))->with('players')->first()
            : null;
    }

    public function isPlayer(User $user): bool
    {
        return $this->for_teams ? $this->entryOf($user) !== null : $this->group->roleOf($user) !== null;
    }

    /** @return Collection<int, self> contests of all communities whose last results are hidden now */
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

    /** Running contests with a problem. */
    public function scopeRunningWith(Builder $query, int $problemId): void
    {
        $query->where('type', 'contest')->where('starts_at', '<=', now())->where('ends_at', '>=', now())
            ->whereHas('problems', fn ($problems) => $problems->whereKey($problemId));
    }

    /** During a contest its members get no AI hints on its problems. */
    public static function inContest(User $user, int $problemId): bool
    {
        return self::ofMember($user)->runningWith($problemId)->exists();
    }

    /** During a contest its members read only the code of their own team. Coaches read all of it. */
    public static function hidesCode(User $user, Submission $submission): bool
    {
        return self::ofMember($user)->runningWith($submission->problem_id)->with('group')->get()
            ->contains(fn (self $event) => ! in_array($submission->owner_id, $event->side($user), true) && $user->cannot('coach', $event->group));
    }
}
