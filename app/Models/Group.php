<?php

namespace App\Models;

use App\Enums\VisibilityStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** A community: a university, a club or a study group. What each role may do is in GroupPolicy. */
class Group extends Model
{
    /** What members can share in a group, by relation name. */
    public const ITEMS = ['sheets', 'topics', 'blogs'];

    public const TYPES = ['university', 'club', 'study_group'];

    /** The drawings to choose from for the top of the public page. */
    /** Drawings on the public page: balloons, or a landmark of one governorate. The drawings are in community-landmarks.tsx. */
    public const ART = [
        'balloons', 'lighthouse', 'cairo', 'giza', 'qalyubia', 'sharqia', 'dakahlia', 'gharbia', 'monufia', 'beheira',
        'kafr-el-sheikh', 'damietta', 'port-said', 'ismailia', 'suez', 'north-sinai', 'south-sinai', 'red-sea', 'matrouh',
        'fayoum', 'beni-suef', 'minya', 'assiut', 'sohag', 'qena', 'luxor', 'aswan', 'new-valley',
    ];

    /** From the most to the least. The owner is an admin whose handle is owner_id. */
    public const ROLES = ['admin', 'coach', 'member'];

    protected $fillable = [
        'name', 'slug', 'type', 'city', 'tagline', 'description', 'color', 'art', 'logo', 'is_public', 'membership', 'owner_id', 'status',
    ];

    protected $attributes = [
        'status' => 'visible', 'type' => 'study_group', 'color' => '#1F4E79', 'art' => 'balloons', 'is_public' => false,
    ];

    protected $casts = ['status' => VisibilityStatus::class, 'is_public' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(fn (Group $group) => $group->slug ??= self::freeSlug($group->name));
    }

    /** 'ICPC Pharos' → 'icpc-pharos', or 'icpc-pharos-2' when another community has it. */
    public static function freeSlug(string $name): string
    {
        $base = rtrim(Str::limit(Str::slug($name), 50, ''), '-') ?: 'community';
        for ($slug = $base, $n = 2; self::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Everyone with a row, including people who are only invited or waiting. */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'group_members', 'group_id', 'user_id')
            ->withPivot('role', 'status', 'university_number', 'seeking_team_at', 'seeking_note')->withTimestamps();
    }

    public function members(): BelongsToMany
    {
        return $this->people()->wherePivot('status', 'active');
    }

    public function requests(): BelongsToMany
    {
        return $this->people()->wherePivot('status', 'requested');
    }

    public function sheets(): BelongsToMany
    {
        return $this->belongsToMany(Sheet::class, 'group_sheet')->withTimestamps();
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'group_topic')->withTimestamps();
    }

    public function blogs(): BelongsToMany
    {
        return $this->belongsToMany(Blog::class, 'group_blog')->withTimestamps();
    }

    public function posts(): HasMany
    {
        return $this->hasMany(GroupPost::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(GroupEvent::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /** From the first level up. */
    public function trainings(): HasMany
    {
        return $this->hasMany(Training::class)->orderBy('level')->orderBy('id');
    }

    /** 'admin', 'coach' or 'member', or null for someone who is not an active member. */
    public function roleOf(User $user): ?string
    {
        return $this->members()->whereKey($user->user_handle)->first()?->pivot->role;
    }

    /** Universities ask new members for the number the university gave them. */
    public function asksUniversityNumber(): bool
    {
        return $this->type === 'university';
    }

    /** The address changes with the picture, so browsers may keep it. */
    public function logoUrl(): ?string
    {
        return $this->logo ? route('communities.logo', [$this->slug, 'v' => substr(md5($this->logo), 0, 8)], false) : null;
    }

    /** What every list and page shows of a community. */
    public function card(): array
    {
        return $this->only(['id', 'slug', 'name', 'type', 'city', 'color', 'membership', 'status']) + ['logo' => $this->logoUrl()];
    }

    /** Posts, events and members. The page itself says less to people who have not joined. */
    public function canBeReadBy(?User $user): bool
    {
        return $user && self::listedFor($user)->whereKey($this->id)->exists()
            && ($this->membership === 'open' || $this->roleOf($user) || $user->hasAuthority('manage_groups'));
    }

    /**
     * Invite-only groups are listed only for the people in them, hidden groups only for their owner. Staff see all.
     * Visitors who are not signed in see only communities that chose to have a public page.
     */
    public function scopeListedFor(Builder $query, ?User $user): void
    {
        if (! $user) {
            $query->where('status', VisibilityStatus::Visible)->where('membership', '!=', 'invite')->where('is_public', true);

            return;
        }
        if ($user->hasAuthority('manage_groups')) {
            return;
        }

        $query->where(fn ($q) => $q->where('status', VisibilityStatus::Visible)->orWhere('owner_id', $user->user_handle))
            ->where(fn ($q) => $q->where('membership', '!=', 'invite')
                ->orWhereHas('people', fn ($people) => $people->where('users.user_handle', $user->user_handle)));
    }

    /** Of the listed groups, those that let this person see the names and times of their events. */
    public function scopeShowingEventsTo(Builder $query, ?User $user): void
    {
        $query->listedFor($user);
        if ($user && ! $user->hasAuthority('manage_groups')) {
            $query->where(fn ($q) => $q->where('is_public', true)->orWhere('membership', 'open')
                ->orWhereHas('members', fn ($members) => $members->where('users.user_handle', $user->user_handle)));
        }
    }
}
