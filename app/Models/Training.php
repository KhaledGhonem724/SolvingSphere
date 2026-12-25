<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One level of the training of a community: weeks with a sheet and a session, and the students who take it. */
class Training extends Model
{
    /** draft: only coaches see it. open: members enroll. coach: a coach adds the students. closed: nobody new. */
    public const STATUSES = ['draft', 'open', 'coach', 'closed'];

    protected $fillable = ['group_id', 'coach_id', 'level', 'title', 'description', 'status', 'min_solved', 'min_attended', 'final_event_id'];

    protected $attributes = ['status' => 'draft', 'min_solved' => 60, 'min_attended' => 0];

    protected $casts = ['level' => 'integer', 'min_solved' => 'integer', 'min_attended' => 'integer'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(User::class, 'coach_id');
    }

    /** The contest that ends it. */
    public function finalEvent(): BelongsTo
    {
        return $this->belongsTo(GroupEvent::class, 'final_event_id');
    }

    /** In the order they open: week 1 is the first. */
    public function weeks(): HasMany
    {
        return $this->hasMany(TrainingWeek::class)->orderBy('opens_at')->orderBy('id');
    }

    /** Also people who left the community since. */
    public function enrolled(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'training_enrollments', 'training_id', 'user_id')->withPivot('finished_at')->withTimestamps();
    }

    /** Enrolled, and in the community now. */
    public function students(): BelongsToMany
    {
        return $this->enrolled()->whereExists(fn ($query) => $query->selectRaw('1')->from('group_members')
            ->whereColumn('group_members.user_id', 'users.user_handle')
            ->where('group_members.group_id', $this->group_id)->where('group_members.status', 'active'));
    }

    /** @return Collection<string, int> the highest level that each person takes in a community now, by handle */
    public static function levels(int $groupId): Collection
    {
        return DB::table('training_enrollments')->join('trainings', 'trainings.id', '=', 'training_enrollments.training_id')
            ->where('trainings.group_id', $groupId)->where('trainings.status', '!=', 'draft')->whereNull('training_enrollments.finished_at')
            ->groupBy('training_enrollments.user_id')->selectRaw('training_enrollments.user_id as handle, MAX(trainings.level) as level')
            ->pluck('level', 'handle')->map(fn ($level) => (int) $level);
    }

    /** What a list shows of it. */
    public function card(): array
    {
        return $this->only(['id', 'level', 'title', 'status']) + ['url' => "/groups/{$this->group_id}/trainings/{$this->id}"];
    }

    /** The same with how long it is and what it is about. */
    public function outline(): array
    {
        return $this->card() + ['weeks_count' => $this->weeks->count(), 'topics' => $this->weeks->pluck('title')->filter()->take(4)->values()];
    }

    /** What the person takes now: enrolled, not finished, and still a member of a community that is not hidden. */
    public function scopeTakenBy(Builder $query, User $user): void
    {
        $query->whereHas('enrolled', fn ($enrolled) => $enrolled->where('users.user_handle', $user->user_handle)->whereNull('training_enrollments.finished_at'))
            ->where('status', '!=', 'draft')->ofMember($user);
    }

    public function scopeOfMember(Builder $query, User $user): void
    {
        $query->whereHas('group', fn ($group) => $group->where('status', VisibilityStatus::Visible)
            ->whereHas('members', fn ($members) => $members->where('users.user_handle', $user->user_handle)));
    }
}
