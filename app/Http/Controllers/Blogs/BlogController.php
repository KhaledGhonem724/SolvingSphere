<?php

namespace App\Http\Controllers\Blogs;

use App\Enums\VisibilityStatus;
use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Comment;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Support\Like;
use App\Support\Markdown;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BlogController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = [
            'title' => $request->input('title', ''),
            'blog_type' => $request->input('blog_type', ''),
            'owner_id' => $request->input('owner_id', ''),
            'tags' => array_map('intval', (array) $request->input('tags', [])),
            'match_all_tags' => $request->boolean('match_all_tags'),
            'my_blogs_only' => $request->boolean('my_blogs_only'),
            'saved' => $request->boolean('saved'),
            'following' => $request->boolean('following'),
        ];

        // Hidden blogs and drafts are listed for their owner only
        $blogs = Blog::where(fn ($query) => $query->published()->when($user, fn ($q) => $q->orWhere('owner_id', $user->user_handle)))
            ->when($filters['title'], fn ($query, $title) => Like::any($query, ['title'], $title))
            ->when(in_array($filters['blog_type'], Blog::TYPES, true), fn ($query) => $query->where('blog_type', $filters['blog_type']))
            ->when($filters['owner_id'], fn ($query, $owner) => $query->where('owner_id', $owner))
            ->when($filters['tags'], fn ($query, $tags) => $query
                ->whereHas('tags', fn ($q) => $q->whereIn('tags.id', $tags), '>=', $filters['match_all_tags'] ? count($tags) : 1));

        if ($user) {
            $blogs->when($filters['my_blogs_only'], fn ($query) => $query->where('owner_id', $user->user_handle))
                ->when($filters['saved'], fn ($query) => $query->whereIn('id', $user->bookmarks()->select('blogs.id')))
                ->when($filters['following'], fn ($query) => $query->whereIn('owner_id', $user->following()->select('users.user_handle')));
        }

        return Inertia::render('Blogs/Index', [
            'blogs' => $blogs->with(['owner:user_handle,name', 'tags:id,name'])
                ->withCount('comments')->withExists(['comments as is_answered' => fn ($comments) => $comments->where('is_accepted', true)])
                ->latest()->latest('id')->paginate(12)->withQueryString()
                ->through(fn (Blog $blog) => $blog->only(['id', 'title', 'blog_type', 'score', 'owner', 'tags', 'created_at', 'is_draft', 'comments_count', 'is_answered'])
                    + ['excerpt' => Markdown::excerpt($blog->content)]),
            'allTags' => Tag::inUse()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Blogs/Form', ['blog' => null, 'tags' => Tag::inUse()->orderBy('name')->pluck('name')]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $tags] = $this->validated($request);
        $blog = Blog::create($data + ['owner_id' => $request->user()->user_handle]);
        $blog->tags()->sync($tags);

        if (! $blog->is_draft) {
            $this->tellFollowers($blog);
        }

        return to_route('blogs.show', $blog)->with('success', $blog->is_draft ? 'Draft saved.' : 'Blog created successfully');
    }

    public function show(Request $request, Blog $blog): Response
    {
        $user = $request->user();
        abort_unless($blog->canBeReadBy($user), 404);

        $blog->load([
            'owner:user_handle,name',
            'tags:id,name',
            // Only root comments: the 'replies' relationship loads all nested replies
            'comments' => fn ($query) => $query->whereNull('parent_id')->with(['user:user_handle,name', 'replies'])
                ->orderByDesc('is_accepted')->oldest(),
        ]);
        $votes = $blog->reactions()->toBase()->pluck('value', 'user_id');

        return Inertia::render('Blogs/Show', [
            'blog' => $blog->only(['id', 'title', 'blog_type', 'score', 'owner', 'owner_id', 'tags', 'created_at', 'is_draft', 'status'])
                + ['html' => Markdown::html($blog->content), 'comments' => $blog->comments->map(fn (Comment $comment) => $this->thread($comment))],
            'votes' => [
                'likes' => $votes->filter(fn ($value) => (int) $value === 1)->count(),
                'dislikes' => $votes->filter(fn ($value) => (int) $value === -1)->count(),
                'mine' => (int) ($votes[$user?->user_handle] ?? 0),
            ],
            'isSaved' => (bool) $user?->bookmarks()->whereKey($blog->id)->exists(),
            'isFollowing' => (bool) $user?->following()->whereKey($blog->owner_id)->exists(),
        ]);
    }

    public function edit(Blog $blog): Response
    {
        $this->authorize('update', $blog);

        return Inertia::render('Blogs/Form', [
            'blog' => $blog->only(['id', 'title', 'content', 'blog_type', 'is_draft']) + ['tags' => $blog->tags()->pluck('name')],
            'tags' => Tag::inUse()->orderBy('name')->pluck('name'),
        ]);
    }

    public function update(Request $request, Blog $blog): RedirectResponse
    {
        $this->authorize('update', $blog);
        [$data, $tags] = $this->validated($request);

        // A published blog may have comments already, so it does not become a draft again
        $published = $blog->is_draft && ! $data['is_draft'];
        $data['is_draft'] = $blog->is_draft && $data['is_draft'];

        $blog->fill($data);
        if ($published) {
            $blog->created_at = now(); // Its date is the day readers could see it
        }
        $blog->save();
        $blog->tags()->sync($tags);

        if ($published) {
            $this->tellFollowers($blog);
        }

        return to_route('blogs.show', $blog)->with('success', match (true) {
            $published => 'Blog created successfully',
            $blog->is_draft => 'Draft saved.',
            default => 'Blog updated successfully',
        });
    }

    public function destroy(Blog $blog): RedirectResponse
    {
        $this->authorize('delete', $blog);
        $blog->delete();

        return to_route('blogs.index')->with('success', 'Blog deleted successfully');
    }

    public function manage(): Response
    {
        return Inertia::render('staff/Blogs', [
            // Drafts are private
            'blogs' => Blog::where('is_draft', false)->latest('id')->paginate(20, ['id', 'title', 'owner_id', 'status', 'created_at']),
        ]);
    }

    public function toggleStatus(Blog $blog): RedirectResponse
    {
        $blog->update(['status' => $blog->status === VisibilityStatus::Visible ? VisibilityStatus::Hidden : VisibilityStatus::Visible]);

        return back()->with('success', 'Blog status updated.');
    }

    /** @return array{0: array<string, mixed>, 1: Collection<int, int>} the fields, and the ids of the tags */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:50000',
            'blog_type' => ['required', Rule::in(Blog::TYPES)],
            'tags' => 'sometimes|array|max:10',
            'tags.*' => 'string|max:50',
            'is_draft' => 'sometimes|boolean',
        ]);
        $tags = collect($data['tags'] ?? [])->map(fn ($name) => trim($name))->filter()
            ->map(fn ($name) => Tag::named($name)->id)->unique()->values();
        unset($data['tags']);

        return [['is_draft' => (bool) ($data['is_draft'] ?? false)] + $data, $tags];
    }

    private function tellFollowers(Blog $blog): void
    {
        if ($blog->status === VisibilityStatus::Visible) {
            Notification::send($blog->owner->followers()->get(), new SiteNotification('blog', $blog->title, "/blogs/{$blog->id}", $blog->owner));
        }
    }

    private function thread(Comment $comment): array
    {
        return $comment->only(['id', 'content', 'commenter_id', 'created_at', 'user', 'is_accepted']) + [
            'html' => Markdown::html($comment->content),
            'replies' => $comment->replies->map(fn (Comment $reply) => $this->thread($reply))->all(),
        ];
    }
}
