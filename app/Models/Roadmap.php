<?php

namespace App\Models;

use App\Models\Concerns\Shareable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/** A path of topics, in the order to learn them. */
class Roadmap extends Model
{
    use Shareable;

    public const URL = '/roadmaps';

    public const MAX_TOPICS = 100;

    protected $fillable = ['title', 'description', 'visibility', 'owner_id', 'share_token'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class, 'roadmap_topic', 'roadmap_id', 'topic_id')
            ->withPivot('order')->withTimestamps()
            ->orderBy('roadmap_topic.order')->orderBy('roadmap_topic.id');
    }

    /** Users who started it */
    public function walkers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'roadmap_user', 'roadmap_id', 'user_id', 'id', 'user_handle')
            ->withPivot('token')->withTimestamps();
    }

    /** Whether everybody who sees the roadmap may see this topic of it. Its own owner can close it later. */
    public function shows(Topic $topic): bool
    {
        return $topic->visibility === 'public' || $topic->owner_id === $this->owner_id;
    }

    /** Puts a topic at the end, unless it is there already. */
    public function addTopic(Topic $topic): void
    {
        DB::transaction(function () use ($topic) {
            // One at a time, so that two clicks do not take the same place
            static::whereKey($this->id)->lockForUpdate()->first();
            if ($this->topics()->whereKey($topic->id)->exists()) {
                return;
            }
            abort_if($this->topics()->count() >= self::MAX_TOPICS, 422, 'This roadmap is full.');
            $this->topics()->attach($topic->id, ['order' => (int) DB::table('roadmap_topic')->where('roadmap_id', $this->id)->max('order') + 1]);
        });
    }

    /**
     * Puts the topics in this order.
     *
     * @param  list<int>  $ids
     * @return bool False when it has other topics than these, because it was changed somewhere else
     */
    public function arrange(array $ids): bool
    {
        return DB::transaction(function () use ($ids) {
            static::whereKey($this->id)->lockForUpdate()->first();
            $now = $this->topics()->pluck('topics.id');
            if (count($ids) !== $now->count() || $now->diff($ids)->isNotEmpty()) {
                return false;
            }
            foreach ($ids as $index => $id) {
                $this->topics()->updateExistingPivot($id, ['order' => $index + 1]);
            }

            return true;
        });
    }
}
