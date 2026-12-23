<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** An assignment or a contest: problems a group solves before an end time. */
class GroupEvent extends Model
{
    public const TYPES = ['assignment', 'contest'];

    protected $fillable = ['group_id', 'user_id', 'type', 'title', 'description', 'starts_at', 'ends_at'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function problems(): BelongsToMany
    {
        return $this->belongsToMany(Problem::class, 'group_event_problem')->withPivot('position')->orderByPivot('position');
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

    /** During a contest its members get no AI hints on its problems and cannot read each other's code. */
    public static function inContest(User $user, int $problemId): bool
    {
        return self::ofMember($user)->where('type', 'contest')
            ->where('starts_at', '<=', now())->where('ends_at', '>=', now())
            ->whereHas('problems', fn ($problems) => $problems->whereKey($problemId))->exists();
    }
}
