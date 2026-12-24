<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\User;
use App\Services\GroupScores;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What anybody sees of the communities: the list, and the page of each one. */
class CommunityController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = mb_substr(trim((string) $request->query('search')), 0, 100);
        $type = in_array($request->query('type'), Group::TYPES, true) ? $request->query('type') : 'all';
        $open = $request->boolean('open');

        $groups = Group::listedFor($user)
            ->when($search !== '', fn ($query) => Like::any($query, ['name', 'city'], $search))
            ->when($type !== 'all', fn ($query) => $query->where('type', $type))
            ->when($open, fn ($query) => $query->where('membership', 'open'))
            ->withCount('members')->orderByDesc('members_count')->orderBy('id')
            ->paginate(20)->withQueryString();
        $mine = $user ? Group::listedFor($user)->whereHas('people', fn ($people) => $people->where('users.user_handle', $user->user_handle))
            ->orderBy('name')->get() : collect();

        $shown = $groups->getCollection()->concat($mine);
        $events = $this->events($user, $shown->pluck('id')->unique());
        $places = $user ? $user->belongsToMany(Group::class, 'group_members', 'user_id', 'group_id')
            ->withPivot('role', 'status')->get()->keyBy('id') : collect();

        $row = fn (Group $group) => $group->card() + [
            'my_status' => $places->get($group->id)?->pivot->status,
            'my_role' => $group->owner_id === $user?->user_handle ? 'owner' : $places->get($group->id)?->pivot->role,
            'event' => $this->event($events->get($group->id)?->first()),
        ];

        return Inertia::render('communities/Index', [
            'mine' => $mine->map($row)->values(),
            'groups' => $groups->through(fn (Group $group) => $row($group) + ['members_count' => $group->members_count]),
            'filters' => ['search' => $search, 'type' => $type, 'open' => $open],
            'contests' => GroupEvent::where('type', 'contest')->where('ends_at', '>', now())
                ->whereHas('group', fn ($query) => $query->showingEventsTo($user))
                ->with('group:id,name,slug,membership')->orderBy('starts_at')->limit(5)->get()
                ->map(fn (GroupEvent $event) => $this->event($event) + ['community' => $event->group->only(['name', 'slug', 'membership'])]),
        ]);
    }

    public function show(Request $request, Group $group, GroupScores $scores): Response
    {
        $user = $request->user();
        $me = $user ? $group->people()->find($user->user_handle)?->pivot : null;
        $canRead = $group->canBeReadBy($user);

        $contests = fn () => $group->events()->where('type', 'contest')->withCount('problems');
        $showsEvents = Group::showingEventsTo($user)->whereKey($group->id)->exists();
        $next = $showsEvents ? $contests()->where('starts_at', '>', now())->orderBy('starts_at')->first() : null;
        $last = $showsEvents ? $contests()->where('starts_at', '<=', now())->orderByDesc('starts_at')->first() : null;

        return Inertia::render('communities/Show', [
            'group' => $group->card() + $group->only(['tagline', 'description', 'art']) + ['members_count' => $group->members()->count()],
            'me' => [
                'status' => $me?->status,
                'canRead' => $canRead,
                'canManage' => $me?->status === 'active' && in_array($me->role, ['admin', 'coach'], true),
            ],
            // The topics of each level, for everybody who may see the names of the contests too
            'trainings' => $showsEvents ? $group->trainings()->where('status', '!=', 'draft')->with('weeks:id,training_id,title,opens_at')->get()->map->outline() : [],
            'next' => $next ? $this->event($next) + ['problems_count' => $next->problems_count] : null,
            'last' => $last ? $this->event($last) + ['problems_count' => $last->problems_count] + $this->standing($last, $scores, $canRead) : null,
        ]);
    }

    /** The page where somebody joins. Its address can be shared: it asks visitors to sign in and brings them back. */
    public function join(Request $request, Group $group): Response|RedirectResponse
    {
        $me = $group->people()->find($request->user()->user_handle)?->pivot;
        $needsNumber = $group->asksUniversityNumber() && ! $me?->university_number;
        if ($me?->status === 'active' && ! $needsNumber) {
            return to_route('groups.show', $group);
        }
        // Not a word about how to join a community that takes nobody but the invited
        abort_if($group->membership === 'invite' && ! $me, 404);

        return Inertia::render('communities/Join', [
            'group' => $group->card(),
            'status' => $me?->status,
            'needsNumber' => $needsNumber,
        ]);
    }

    public function logo(Group $group): StreamedResponse
    {
        abort_unless($group->logo && Storage::disk('local')->exists($group->logo), 404);

        return Storage::disk('local')->response($group->logo, null, [
            'Cache-Control' => ($group->is_public ? 'public' : 'private').', max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The event each community has now or next. */
    private function events(?User $user, Collection $ids): Collection
    {
        return GroupEvent::whereIn('group_id', $ids)->where('ends_at', '>', now())
            ->whereHas('group', fn ($query) => $query->showingEventsTo($user))
            ->orderBy('starts_at')->get(['id', 'group_id', 'type', 'title', 'starts_at', 'ends_at'])->groupBy('group_id');
    }

    private function event(?GroupEvent $event): ?array
    {
        return $event ? $event->only(['id', 'type', 'title', 'starts_at', 'ends_at']) + ['state' => $event->state()] : null;
    }

    /** How many took part, and for those who may read the community also the first three. */
    private function standing(GroupEvent $event, GroupScores $scores, bool $canRead): array
    {
        $results = Cache::remember("group-event-top:{$event->id}", 30, function () use ($event, $scores) {
            $rows = $scores->results($event);

            return ['people' => $rows->count(), 'top' => $rows->take(3)->map(fn ($row) => array_intersect_key($row, array_flip(['rank', 'name', 'solved'])))->values()->all()];
        });

        return ['people' => $results['people'], 'top' => $canRead ? $results['top'] : []];
    }
}
