<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Group;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class GroupMemberController extends Controller
{
    /** Join an open group, ask to join, or accept an invitation. */
    public function join(Request $request, Group $group): RedirectResponse
    {
        $user = $request->user();
        abort_unless(Group::listedFor($user)->whereKey($group->id)->exists(), 404);

        $status = $this->statusOf($group, $user->user_handle);
        if ($status === 'active') {
            return back();
        }

        $new = $status === 'invited' || $group->membership === 'open' ? 'active' : 'requested';
        $group->people()->syncWithoutDetaching([$user->user_handle => ['status' => $new]]);

        if ($new === 'requested') {
            $admins = $group->members()->wherePivot('role', 'admin')->get();
            Notification::send($admins, new SiteNotification('group_request', $group->name, "/groups/{$group->id}", $user));
        }

        return back()->with('success', $new === 'active' ? 'You joined the group.' : 'Your request was sent to the group admins.');
    }

    /** Leave, cancel a request or decline an invitation. */
    public function leave(Request $request, Group $group): RedirectResponse
    {
        $user = $request->user();
        if ($group->owner_id === $user->user_handle) {
            return back()->with('error', 'The owner cannot leave. Delete the group instead.');
        }

        $group->people()->detach($user);

        return to_route('groups.index')->with('success', 'You are no longer in the group.');
    }

    public function invite(Request $request, Group $group): RedirectResponse
    {
        $this->adminOnly($request, $group);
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

    public function update(Request $request, Group $group, User $user): RedirectResponse
    {
        $this->adminOnly($request, $group);
        $action = $request->validate(['action' => ['required', Rule::in(['approve', 'promote', 'demote'])]])['action'];
        $status = $this->statusOf($group, $user->user_handle);

        if ($action === 'approve') {
            abort_unless($status === 'requested', 422);
            $group->people()->updateExistingPivot($user, ['status' => 'active']);
            $user->notify($this->news('group_joined', $request, $group));
        } else {
            abort_unless($group->owner_id === $request->user()->user_handle && $group->owner_id !== $user->user_handle, 403);
            abort_unless($status === 'active', 422);
            $group->people()->updateExistingPivot($user, ['role' => $action === 'promote' ? 'admin' : 'member']);
        }

        return back()->with('success', 'Member updated.');
    }

    /** Remove a member, or drop a request or an invitation. */
    public function destroy(Request $request, Group $group, User $user): RedirectResponse
    {
        $this->adminOnly($request, $group);
        abort_if($group->owner_id === $user->user_handle, 403);

        $isAdmin = $group->people()->find($user->user_handle)?->pivot->role === 'admin';
        abort_if($isAdmin && $group->owner_id !== $request->user()->user_handle, 403);

        $group->people()->detach($user);

        return back()->with('success', 'Member removed.');
    }

    public function share(Request $request, Group $group): RedirectResponse
    {
        abort_unless($this->statusOf($group, $request->user()->user_handle) === 'active', 403);
        $data = $request->validate(['type' => ['required', Rule::in(Group::ITEMS)], 'id' => 'required|integer']);

        $relation = $group->{$data['type']}();
        $item = $relation->getRelated()->newQuery()->findOrFail($data['id']);
        abort_unless($item->owner_id === $request->user()->user_handle, 403);
        abort_if($item instanceof Blog && $item->is_draft, 422);
        $relation->syncWithoutDetaching([$item->id]);

        return back()->with('success', 'Shared with the group.');
    }

    public function unshare(Request $request, Group $group, string $type, int $id): RedirectResponse
    {
        abort_unless(in_array($type, Group::ITEMS, true), 404);
        $item = $group->{$type}()->findOrFail($id);
        if ($item->owner_id !== $request->user()->user_handle) {
            $this->adminOnly($request, $group);
        }

        $group->{$type}()->detach($id);

        return back()->with('success', 'Removed from the group.');
    }

    private function news(string $kind, Request $request, Group $group): SiteNotification
    {
        return new SiteNotification($kind, $group->name, "/groups/{$group->id}", $request->user());
    }

    private function statusOf(Group $group, string $handle): ?string
    {
        return $group->people()->find($handle)?->pivot->status;
    }

    private function adminOnly(Request $request, Group $group): void
    {
        abort_unless($group->members()->wherePivot('role', 'admin')->whereKey($request->user()->user_handle)->exists(), 403);
    }
}
