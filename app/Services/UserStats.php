<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\Blog;
use App\Models\PromptAttempt;
use App\Models\Submission;
use App\Models\User;

/** The numbers on a user's profile, counted from what the user really did, and the badges they earn. */
class UserStats
{
    /** The numbers a badge can depend on. */
    public const METRICS = [
        'solved_problems' => 'Problems solved',
        'arena_solved' => 'Prompt Arena problems solved',
        'technical_score' => 'Technical score',
        'social_score' => 'Social score',
        'max_streak' => 'Longest streak in days',
    ];

    /** @return array<string, int> */
    public function for(User $user): array
    {
        $solved = Submission::where('owner_id', $user->user_handle)
            ->where('status', 'done')->where('result', 'succeeded')
            ->distinct()->count('problem_id');

        // The best attempt on each arena problem counts
        $arena = PromptAttempt::where('owner_id', $user->user_handle)->where('status', 'done')
            ->groupBy('prompt_problem_id')
            ->selectRaw('MAX(score) as best, MAX(CASE WHEN total > 0 AND passed = total THEN 1 ELSE 0 END) as solved')
            ->toBase()->get();

        return [
            'solved_problems' => $solved,
            'arena_solved' => (int) $arena->sum('solved'),
            // 10 points for a solved problem, up to 10 for the best score on an arena problem
            'technical_score' => $solved * 10 + (int) round($arena->sum('best') / 10),
            'social_score' => (int) Blog::where('owner_id', $user->user_handle)->sum('score'),
            'max_streak' => (int) $user->max_streak,
        ];
    }

    /**
     * Gives the badges the user has reached. A badge is never taken back.
     *
     * @param  array<string, int>  $stats
     */
    public function award(User $user, ?array $stats = null): void
    {
        $stats ??= $this->for($user);

        $reached = Badge::whereNotNull('metric')
            ->whereDoesntHave('users', fn ($users) => $users->where('users.user_handle', $user->user_handle))
            ->get()
            ->filter(fn (Badge $badge) => ($stats[$badge->metric] ?? 0) >= $badge->threshold);

        foreach ($reached as $badge) {
            $badge->users()->syncWithoutDetaching([$user->user_handle]);
        }
    }
}
