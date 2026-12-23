<?php

namespace App\Http\Controllers\Blogs;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

use App\Models\Blog;
use App\Models\Comment;
use App\Models\User;

use App\Enums\VisibilityStatus;
use App\Notifications\SiteNotification;

class CommentController extends Controller
{
    use AuthorizesRequests;

    public function store(Request $request, Blog $blog)
    {
        $user = $request->user();
        abort_unless($blog->status === VisibilityStatus::Visible
            || $blog->owner_id === $user->user_handle
            || $user->hasAuthority('manage_blogs'), 404);

        $validated = $request->validate([
            'content' => 'required|string|max:1000',
            'parent_id' => ['nullable', Rule::exists('comments', 'id')->where('blog_id', $blog->id)],
        ]);

        $comment = $blog->comments()->create([
            'content' => $validated['content'],
            'commenter_id' => Auth::user()->user_handle,
            'parent_id' => $validated['parent_id'] ?? null,
        ]);

        $this->notify($comment, $blog, $user);

        return back()->with('success', 'Comment added successfully');
    }

    /** Tells the person answered, and the blog's author when that is someone else. */
    private function notify(Comment $comment, Blog $blog, User $author): void
    {
        $answered = $comment->parent?->user;

        foreach (['reply' => $answered, 'comment' => $blog->owner] as $kind => $user) {
            if ($user && ! $user->is($author) && ($kind === 'reply' || ! $user->is($answered))) {
                $user->notify(new SiteNotification($kind, $blog->title, "/blogs/{$blog->id}", $author));
            }
        }
    }

    public function update(Request $request, Comment $comment)
    {
        $this->authorize('update', $comment);

        $request->validate([
            'content' => 'required|string|max:2000',
        ]);

        $comment->update([
            'content' => $request->input('content'),
        ]);

        return redirect()->route('blogs.show', $comment->blog_id)
            ->with('success', 'Comment updated successfully.');
    }

    public function destroy(Comment $comment)
    {
        $this->authorize('delete', $comment);
        $comment->delete();

        return redirect()->route('blogs.show', $comment->blog_id)
            ->with('success', 'Comment deleted successfully.');
    }
}
