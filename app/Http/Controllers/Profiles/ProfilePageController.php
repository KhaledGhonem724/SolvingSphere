<?php

namespace App\Http\Controllers\Profiles;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use App\Models\LinkedAccount;
use App\Services\SkillMap;
use App\Services\UserStats;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfilePageController extends Controller
{
    public function __invoke(Request $request, UserStats $userStats, SkillMap $skills): Response
    {
        $user = $request->user();
        $stats = $userStats->for($user);
        $userStats->award($user, $stats);

        $badges = Badge::withExists(['users as earned' => fn ($users) => $users->where('users.user_handle', $user->user_handle)])
            ->orderByDesc('earned')->orderBy('threshold')->orderBy('id')->get()
            // Badges given by staff appear only once earned: there is no progress to show
            ->filter(fn (Badge $badge) => $badge->earned || $badge->metric)
            ->map(fn (Badge $badge) => $badge->only(['id', 'title', 'goal', 'threshold']) + [
                'earned' => (bool) $badge->earned,
                'progress' => min($stats[$badge->metric] ?? 0, $badge->threshold ?? 0),
            ])->values();

        return Inertia::render('profile', [
            'statistics' => $stats + [
                'current_streak' => (int) $user->current_streak,
                'last_active' => $user->previous_active_at,
            ],
            'skills' => $skills->for($user),
            'badges' => $badges,
            'accounts' => fn () => LinkedAccount::overview($user->user_handle),
            'socialLinks' => [
                'linkedin' => $user->linkedin_url,
                'github' => $user->github_url,
                'portfolio' => $user->portfolio_url,
            ],
        ]);
    }
}
