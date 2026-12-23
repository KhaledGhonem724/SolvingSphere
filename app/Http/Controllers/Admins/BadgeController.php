<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use App\Models\User;
use App\Services\UserStats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BadgeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('staff/Badges', [
            'badges' => Badge::withCount('users')->orderBy('id')->get(['id', 'title', 'goal', 'metric', 'threshold']),
            'metrics' => UserStats::METRICS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:60|unique:badges,title',
            'goal' => 'required|string|max:255',
            'metric' => ['nullable', Rule::in(array_keys(UserStats::METRICS))],
            'threshold' => 'nullable|required_with:metric|integer|min:1|max:1000000',
        ]);
        if (empty($data['metric'])) {
            $data['metric'] = $data['threshold'] = null;
        }

        Badge::create($data + ['owner_id' => $request->user()->user_handle]);

        return back()->with('success', 'Badge created.');
    }

    public function destroy(Badge $badge): RedirectResponse
    {
        $badge->delete();

        return back()->with('success', 'Badge deleted.');
    }

    /** Give a badge by hand. */
    public function give(Request $request, Badge $badge): RedirectResponse
    {
        $handle = $request->validate(['user_handle' => 'required|string|exists:users,user_handle'])['user_handle'];
        $badge->giveTo(User::findOrFail($handle));

        return back()->with('success', "Badge given to {$handle}.");
    }
}
