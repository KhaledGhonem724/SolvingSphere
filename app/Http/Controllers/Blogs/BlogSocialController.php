<?php

namespace App\Http\Controllers\Blogs;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Comment;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Support\Markdown;

/** Saving blogs, following their authors and choosing the best answer. */
class BlogSocialController extends Controller
{
    public function bookmark(Request $request, Blog $blog): RedirectResponse
    {
        abort_unless($blog->canBeReadBy($request->user()), 404);
        $request->user()->bookmarks()->syncWithoutDetaching([$blog->id]);

        return back();
    }

    public function unbookmark(Request $request, Blog $blog): RedirectResponse
    {
        $request->user()->bookmarks()->detach($blog->id);

        return back();
    }

    public function follow(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422);
        $request->user()->following()->syncWithoutDetaching([$user->user_handle]);

        return back();
    }

    public function unfollow(Request $request, User $user): RedirectResponse
    {
        $request->user()->following()->detach($user->user_handle);

        return back();
    }

    /** The author of a question marks one answer, or takes the mark back. */
    public function accept(Request $request, Comment $comment): RedirectResponse
    {
        $blog = $comment->blog;
        abort_unless($blog->owner_id === $request->user()->user_handle, 403);
        abort_unless($blog->blog_type === 'question' && $comment->parent_id === null, 422);

        $accept = ! $comment->is_accepted;
        $blog->comments()->where('is_accepted', true)->update(['is_accepted' => false]);
        $comment->update(['is_accepted' => $accept]);

        if ($accept && $comment->commenter_id !== $blog->owner_id) {
            $comment->user->notify(new SiteNotification('answer', $blog->title, "/blogs/{$blog->id}", $request->user()));
        }

        return back();
    }

    public function preview(Request $request): JsonResponse
    {
        $text = $request->validate(['content' => 'nullable|string|max:50000'])['content'] ?? '';

        return response()->json(['html' => Markdown::html($text)]);
    }
}
