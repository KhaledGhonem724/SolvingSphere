<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Group;
use App\Models\Team;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class GroupMemberController extends Controller
{
    /**
     * Join an open group, ask to join, or accept an invitation. Universities ask for the university number too,
     * also from members who joined before there was a place for it.
     */
    public function join(Request $request, Group $group): RedirectResponse
    {
        $user = $request->user();
        $me = $group->people()->find($user->user_handle)?->pivot;
        // Staff see private groups, but come in like everybody else
        abort_if($group->membership === 'invite' && ! $me, 403);

        $number = $group->asksUniversityNumber() && ! $me?->university_number
            ? $request->validate(
                ['university_number' => ['required', 'string', 'max:30', 'regex:/^[\p{L}\p{N}][\p{L}\p{N}\/-]*$/u']],
                ['university_number.regex' => 'Use only letters, numbers and dashes.'],
            ) : [];

        $status = $me?->status;
        $new = in_array($status, ['active', 'invited'], true) || $group->membership === 'open' ? 'active' : 'requested';
        if ($status === $new && ! $number) {
            return to_route('groups.show', $group);
        }
        $group->people()->syncWithoutDetaching([$user->user_handle => ['status' => $new] + $number]);

        if ($new === 'requested' && $status !== 'requested') {
            $coaches = $group->members()->wherePivotIn('role', ['admin', 'coach'])->get();
            Notification::send($coaches, new SiteNotification('group_request', $group->name, "/groups/{$group->id}/manage/requests", $user));
        }

        return to_route($new === 'active' ? 'groups.show' : 'communities.show', $group)->with('success', match (true) {
            $status === 'active' => 'Changes saved.',
            $new === 'active' => 'You joined the community.',
            default => 'Your request was sent to the coaches.',
        });
    }

    /** Leave, cancel a request or decline an invitation. */
    public function leave(Request $request, Group $group): RedirectResponse
    {
        $user = $request->user();
        if ($group->owner_id === $user->user_handle) {
            return back()->with('error', 'The owner cannot leave. Delete the community instead.');
        }

        $status = $this->statusOf($group, $user->user_handle);
        $group->people()->detach($user);
        Team::removeEverywhere($group, $user->user_handle);

        return to_route('communities.index')->with('success', match ($status) {
            'requested' => 'Your request was cancelled.',
            'invited' => 'Invitation declined.',
            default => 'You are no longer in the community.',
        });
    }

    public function invite(Request $request, Group $group): RedirectResponse
    {
        $handle = $request->validate(['user_handle' => 'required|string|exists:users,user_handle'])['user_handle'];

        $status = $this->statusOf($group, $handle);
        if ($status === 'active' || $status === 'invited') {
            return back()->withErrors(['user_handle' => 'This user is already a member or invited.']);
        }

        // Inviting someone who asked to join accepts the request
        $group->people()->syncWithoutDetaching([$handle => ['status' => $status === 'requested' ? 'active' : 'invited']]);
        User::findOrFail($handle)->notify($this->news($status === 'requested' ? 'group_joined' : 'group_invite', $request, $group));

        return back()->with('success', $status === 'requested' ? 'Request accepted.' : 'Invitation sent.');
    }

    /** Give a member another role. Only the owner makes admins or changes their role. */
    public function update(Request $request, Group $group, User $user): RedirectResponse
    {
        $role = $request->validate(['role' => ['required', Rule::in(Group::ROLES)]])['role'];
        $now = $group->roleOf($user);
        abort_unless($now, 422);
        abort_if($group->owner_id === $user->user_handle, 403);
        abort_if(in_array('admin', [$role, $now], true) && $request->user()->cannot('own', $group), 403);

        $group->people()->updateExistingPivot($user, ['role' => $role]);

        return back()->with('success', 'Member updated.');
    }

    /** Remove a member or an invitation. */
    public function destroy(Request $request, Group $group, User $user): RedirectResponse
    {
        abort_if($group->owner_id === $user->user_handle, 403);
        $isAdmin = $group->people()->find($user->user_handle)?->pivot->role === 'admin';
        abort_if($isAdmin && $request->user()->cannot('own', $group), 403);

        $group->people()->detach($user);
        Team::removeEverywhere($group, $user->user_handle);

        return back()->with('success', 'Member removed.');
    }

    public function share(Request $request, Group $group): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::in(Group::ITEMS)], 'id' => 'required|integer']);

        $relation = $group->{$data['type']}();
        $item = $relation->getRelated()->newQuery()->findOrFail($data['id']);
        abort_unless($item->owner_id === $request->user()->user_handle, 403);
        abort_if($item instanceof Blog && $item->is_draft, 422);
        $relation->syncWithoutDetaching([$item->id]);

        return back()->with('success', 'Shared with the community.');
    }

    public function unshare(Request $request, Group $group, string $type, int $id): RedirectResponse
    {
        abort_unless(in_array($type, Group::ITEMS, true), 404);
        $item = $group->{$type}()->findOrFail($id);
        if ($item->owner_id !== $request->user()->user_handle) {
            Gate::authorize('coach', $group);
        }

        $group->{$type}()->detach($id);

        return back()->with('success', 'Removed from the community.');
    }

    private function news(string $kind, Request $request, Group $group): SiteNotification
    {
        return new SiteNotification($kind, $group->name, "/groups/{$group->id}", $request->user());
    }

    private function statusOf(Group $group, string $handle): ?string
    {
        return $group->people()->find($handle)?->pivot->status;
    }
}
