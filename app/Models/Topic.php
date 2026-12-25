<?php

namespace App\Models;

use App\Models\Concerns\HoldsProblems;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A lesson about one idea: an explanation, videos and articles, and problems from easy to hard. */
class Topic extends Model
{
    use HoldsProblems;

    public const URL = '/topics';

    /** In the order of the page. The last has the problems without a difficulty */
    public const LEVELS = [...Problem::DIFFICULTIES, 'none'];

    public const RESOURCE_TYPES = ['video', 'article'];

    protected $fillable = ['title', 'description', 'visibility', 'owner_id', 'share_token', 'lesson', 'resources', 'tag_id'];

    /** Only the page of the topic needs them, and they can be long */
    protected $hidden = ['lesson', 'resources'];

    protected $casts = ['resources' => 'array'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function problems(): BelongsToMany
    {
        return $this->belongsToMany(Problem::class, 'topic_items', 'topic_id', 'problem_id')
            ->withPivot('external_link', 'position', 'level')->withTimestamps()
            ->orderByPivot('position')->orderByPivot('id');
    }

    public function tag(): BelongsTo
    {
        return $this->belongsTo(Tag::class);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class, 'group_topic', 'topic_id', 'group_id');
    }

    public function roadmaps(): BelongsToMany
    {
        return $this->belongsToMany(Roadmap::class, 'roadmap_topic', 'topic_id', 'roadmap_id');
    }

    /** Its problems in the order of the page, from easy to hard. */
    public function problemsByLevel(): Collection
    {
        $place = array_flip(self::LEVELS);

        return $this->problems->sortBy(fn (Problem $problem) => $place[$problem->pivot->level ?? $problem->difficulty] ?? $place['none'])->values();
    }

    /** The tag its owner chose, or else the one that most of its problems have. */
    public function subject(): ?Tag
    {
        return $this->tag ?? Tag::join('problem_tag', 'tags.id', '=', 'problem_tag.tag_id')
            ->join('topic_items', 'topic_items.problem_id', '=', 'problem_tag.problem_id')->where('topic_items.topic_id', $this->id)
            ->groupBy('tags.id', 'tags.name')->orderByRaw('count(*) desc')->orderBy('tags.id')
            ->first(['tags.id', 'tags.name']);
    }

    /**
     * Puts the problems in this order and at these levels.
     *
     * @param  array<string, list<string>>  $levels  Handles by level. Those under "none" keep the difficulty of the problem
     * @return bool False when the topic has other problems than these, because it was changed somewhere else
     */
    public function arrange(array $levels): bool
    {
        return DB::transaction(function () use ($levels) {
            $ids = $this->lockProblems(array_merge(...array_values($levels)));
            if (! $ids) {
                return false;
            }
            $difficulties = Problem::whereIn('id', $ids)->pluck('difficulty', 'problem_handle');
            $rows = [];
            foreach (self::LEVELS as $level) {
                foreach ($levels[$level] ?? [] as $handle) {
                    $rows[] = [$ids[$handle], ['level' => in_array($level, ['none', $difficulties[$handle]], true) ? null : $level]];
                }
            }
            $this->savePlaces($rows);

            return true;
        });
    }
}
