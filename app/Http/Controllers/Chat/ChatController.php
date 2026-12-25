<?php

namespace App\Http\Controllers\Chat;

use App\Events\ChatChanged;
use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\Report;
use App\Models\User;
use App\Support\Markdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    /** Messages sent to the page at once */
    private const PAGE = 50;

    /** New people one can write to in a day, against spam */
    private const NEW_CHATS_PER_DAY = 20;

    public function index(Request $request): Response
    {
        return $this->page($request->user(), null);
    }

    public function show(Request $request, Conversation $conversation): Response
    {
        $this->readable($request->user(), $conversation);

        return $this->page($request->user(), $conversation);
    }

    /** Opens the private chat with someone, new or old. */
    public function start(Request $request): RedirectResponse
    {
        $user = $request->user();
        $handle = $request->validate(['user_handle' => 'required|string|max:255'])['user_handle'];
        $other = User::find(ltrim(trim($handle), '@'));

        $fail = fn (string $message) => throw ValidationException::withMessages(['user_handle' => $message]);
        if (! $other) {
            $fail('No user has this username.');
        }
        if ($other->is($user)) {
            $fail('You cannot chat with yourself.');
        }

        $conversation = Conversation::between($user, $other);
        if (! $conversation) {
            if ($user->hasBlockWith($other)) {
                $fail('You cannot message this person.');
            }
            $key = "new-chats:{$user->user_handle}";
            if (RateLimiter::tooManyAttempts($key, self::NEW_CHATS_PER_DAY)) {
                $fail('You started many new chats today. Try again tomorrow.');
            }
            RateLimiter::hit($key, 86400);
            $conversation = Conversation::create(['first_id' => $user->user_handle, 'second_id' => $other->user_handle]);
        }

        return to_route('chat.show', $conversation);
    }

    public function group(Request $request, Group $group): RedirectResponse
    {
        Gate::authorize('participate', $group);

        return to_route('chat.show', Conversation::firstOrCreate(['group_id' => $group->id]));
    }

    /** The newest messages, or the ones before a message the page already has. */
    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->readable($user, $conversation);
        $before = $request->validate(['before' => 'nullable|integer'])['before'] ?? null;

        return response()->json($this->batch($user, $conversation, $before));
    }

    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->readable($user, $conversation);
        $content = $request->validate(['content' => 'required|string|max:4000'])['content'];
        $other = $conversation->otherThan($user);
        abort_if($other && $user->hasBlockWith($other), 403);

        $message = $conversation->messages()->create(['user_id' => $user->user_handle, 'content' => $content]);
        $conversation->markRead($user, $message->id);
        ChatChanged::tell($conversation);

        return response()->json($this->row($message->setRelation('author', $user)), 201);
    }

    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $this->readable($user, $conversation);
        $last = (int) $request->validate(['last' => 'required|integer'])['last'];
        $conversation->markRead($user, min($last, (int) $conversation->messages()->max('id')));

        return $this->unread($request);
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json(['unread' => Conversation::unreadCount($request->user())]);
    }

    /** The sender takes a message back. Coaches of a group can do it for everyone in it. */
    public function remove(Request $request, ChatMessage $message): JsonResponse
    {
        $user = $request->user();
        $conversation = $message->conversation;
        $this->readable($user, $conversation);
        abort_unless($message->user_id === $user->user_handle || ($conversation->group && $user->can('coach', $conversation->group)), 403);

        // The text stays only when the staff still have to read it
        $reported = Report::where('reportable_type', ChatMessage::class)->where('reportable_id', $message->id)->exists();
        $message->update(['removed_at' => $message->removed_at ?? now()] + ($reported ? [] : ['content' => '']));
        ChatChanged::tell($conversation);

        return response()->json($this->row($message));
    }

    public function block(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422);
        $request->user()->blocked()->syncWithoutDetaching([$user->user_handle]);

        return back();
    }

    public function unblock(Request $request, User $user): RedirectResponse
    {
        $request->user()->blocked()->detach($user->user_handle);

        return back();
    }

    private function readable(User $user, Conversation $conversation): void
    {
        abort_unless($conversation->canBeReadBy($user), 404);
    }

    private function page(User $user, ?Conversation $open): Response
    {
        $other = $open?->otherThan($user);

        return Inertia::render('Chat', [
            'conversations' => fn () => $this->conversations($user, $open),
            'open' => $open ? [
                'id' => $open->id,
                'title' => $open->group->name ?? $other->name,
                'handle' => $other?->user_handle,
                'group_id' => $open->group_id,
                'blockedByMe' => $other && $user->blocked()->whereKey($other->user_handle)->exists(),
                'canSend' => ! $other || ! $user->hasBlockWith($other),
                'isAdmin' => $open->group && $user->can('coach', $open->group),
            ] : null,
            'batch' => fn () => $open ? $this->batch($user, $open) : null,
            'blocked' => fn () => $user->blocked()->orderBy('name')->get(['users.user_handle', 'users.name'])->map->only(['user_handle', 'name']),
        ]);
    }

    private function conversations(User $user, ?Conversation $open): Collection
    {
        $rows = Conversation::for($user)
            // An empty chat is listed only while its starter has it open
            ->where(fn ($query) => $query->has('messages')->orWhere('id', $open?->id))
            ->with(['group:id,name', 'first:user_handle,name', 'second:user_handle,name'])
            ->withCount(['messages as unread' => fn ($messages) => $messages->unreadBy($user)])
            ->withMax(['messages as last_id' => fn ($messages) => $messages->shownTo($user)], 'id')
            ->orderByDesc('last_id')->limit(100)->get();
        $last = ChatMessage::with('author:user_handle,name')->findMany($rows->pluck('last_id')->filter())->keyBy('id');

        return $rows->map(function (Conversation $conversation) use ($user, $last) {
            $message = $last[$conversation->last_id] ?? null;

            return [
                'id' => $conversation->id,
                'title' => $conversation->group->name ?? $conversation->otherThan($user)->name,
                'isGroup' => $conversation->group_id !== null,
                'unread' => $conversation->unread,
                'last' => $message ? [
                    'text' => $message->removed_at ? null : Markdown::excerpt($message->content, 80),
                    'author' => $message->author->name,
                    'mine' => $message->user_id === $user->user_handle,
                    'created_at' => $message->created_at,
                ] : null,
            ];
        });
    }

    /** @return array{messages: array, more: bool} oldest first */
    private function batch(User $user, Conversation $conversation, ?int $before = null): array
    {
        $rows = $conversation->messages()->shownTo($user)->with('author:user_handle,name')
            ->when($before, fn ($query) => $query->where('id', '<', $before))
            ->latest('id')->limit(self::PAGE + 1)->get();

        return [
            'messages' => $rows->take(self::PAGE)->reverse()->map(fn ($message) => $this->row($message))->values()->all(),
            'more' => $rows->count() > self::PAGE,
        ];
    }

    private function row(ChatMessage $message): array
    {
        return [
            'id' => $message->id,
            'user_handle' => $message->user_id,
            'name' => $message->author->name,
            'html' => $message->removed_at ? null : Markdown::html($message->content),
            'created_at' => $message->created_at,
        ];
    }
}
