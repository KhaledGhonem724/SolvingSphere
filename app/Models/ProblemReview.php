<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** When a user should solve a problem again, so that it is not forgotten. */
class ProblemReview extends Model
{
    /** Days to wait before each review. A mistake starts them again. */
    public const DAYS = [3, 7, 21];

    public const PER_DAY = 3;

    protected $fillable = ['user_id', 'problem_id', 'step', 'due_on', 'reviewed_on'];

    protected $casts = ['due_on' => 'date:Y-m-d', 'reviewed_on' => 'date:Y-m-d', 'step' => 'integer'];

    public function problem(): BelongsTo
    {
        return $this->belongsTo(Problem::class);
    }

    public function scopeDue(Builder $query): void
    {
        $query->whereDate('due_on', '<=', today());
    }

    public function isDue(): bool
    {
        return $this->due_on !== null && $this->due_on->lte(today());
    }

    /** Called with the result of every judged submission. */
    public static function record(Submission $submission, bool $solved): void
    {
        $review = self::firstWhere(['user_id' => $submission->owner_id, 'problem_id' => $submission->problem_id]);

        if ($review === null) {
            if ($solved) {
                self::start($submission->owner_id, $submission->problem_id);
            }

            return;
        }

        // Solving it again before its day, or after the reviews ended, changes nothing
        if (! $review->isDue()) {
            return;
        }

        $step = $solved ? $review->step + 1 : 0;
        $days = self::DAYS[$step] ?? null;
        $review->update([
            'step' => $step,
            'due_on' => $days ? today()->addDays($days) : null,
            'reviewed_on' => today(),
        ]);
    }

    public static function start(string $userHandle, int $problemId): self
    {
        return self::updateOrCreate(
            ['user_id' => $userHandle, 'problem_id' => $problemId],
            ['step' => 0, 'due_on' => today()->addDays(self::DAYS[0])],
        );
    }
}
