<?php

namespace App\Http\Controllers\Workshop;

use App\Models\ProblemDraft;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The people who read a secret problem and say whether it is good. */
class ReviewerController extends DraftController
{
    private const MOST = 10;

    public function invite(Request $request, ProblemDraft $draft): RedirectResponse
    {
        $handle = $request->validate(['user' => 'required|string|max:255'], ['user.required' => 'Write a username.'])['user'];
        $user = User::find(ltrim(trim($handle), '@'));
        $refuse = fn (string $why) => throw ValidationException::withMessages(['user' => $why]);
        match (true) {
            ! $user || $user->hasBlockWith($request->user()) => $refuse('Nobody has this username.'),
            $user->is($request->user()) => $refuse('You wrote it, so somebody else must review it.'),
            $draft->reviewers->contains($user) => $refuse('This person reviews it already.'),
            $draft->reviewers->count() >= self::MOST => $refuse('This problem has enough reviewers. The more people know it, the less secret it is.'),
            default => null,
        };
        $draft->everyReviewer()->syncWithoutDetaching([$user->user_handle => ['is_active' => true]]);
        $user->notify(new SiteNotification('review_request', '', "/workshop/{$draft->id}", $request->user()));

        return back()->with('success', 'Invitation sent.');
    }

    public function remove(ProblemDraft $draft, User $user): RedirectResponse
    {
        $reviewer = $draft->reviewers()->findOrFail($user->user_handle);
        // Who has seen it still knows it, also in a contest
        $reviewer->pivot->seen_at === null ? $draft->reviewers()->detach($user) : $reviewer->pivot->update(['is_active' => false, 'approved_hash' => null]);

        return back();
    }

    public function review(Request $request, ProblemDraft $draft): RedirectResponse
    {
        $user = $request->user();
        $mine = $draft->reviewers->find($user->user_handle) ?? abort(403);
        $data = $request->validate(['note' => 'nullable|string|max:5000', 'approve' => 'required|boolean']);
        if ($data['approve'] && ! $draft->isChecked()) {
            throw ValidationException::withMessages(['approve' => 'The check must pass first.']);
        }
        $mine->pivot->update(['note' => $data['note'] ?? null, 'approved_hash' => $data['approve'] ? $draft->reviewHash() : null]);
        $draft->author?->notify(new SiteNotification('review', $draft->problem->title, "/workshop/{$draft->id}", $user));

        return back()->with('success', 'Saved.');
    }
}
