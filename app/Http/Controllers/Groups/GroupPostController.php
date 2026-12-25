<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupPost;
use App\Notifications\SiteNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

class GroupPostController extends Controller
{
    /** A new post, or a reply when parent_id is given. */
    public function store(Request $request, Group $group): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'content' => 'required|string|max:10000',
            'parent_id' => ['nullable', Rule::exists('group_posts', 'id')->where('group_id', $group->id)->whereNull('parent_id')],
        ]);
        $post = $group->posts()->create($data + ['user_id' => $user->user_handle]);

        $people = $post->parent ? collect([$post->parent->author]) : $group->members()->get();
        Notification::send(
            // Somebody who left the group hears nothing more from it
            $people->filter(fn ($person) => ! $person->is($user) && $group->roleOf($person)),
            new SiteNotification($post->parent ? 'reply' : 'group_post', $group->name, "/groups/{$group->id}", $user),
        );

        return back()->with('success', 'Post published.');
    }

    public function pin(Group $group, GroupPost $post): RedirectResponse
    {
        abort_unless($post->parent_id === null, 403);
        $post->update(['is_pinned' => ! $post->is_pinned]);

        return back();
    }

    public function destroy(Request $request, Group $group, GroupPost $post): RedirectResponse
    {
        $user = $request->user();
        if ($post->user_id !== $user->user_handle && ! $user->hasAuthority('manage_groups')) {
            Gate::authorize('coach', $group);
        }
        $post->delete();

        return back()->with('success', 'Post deleted.');
    }
}
