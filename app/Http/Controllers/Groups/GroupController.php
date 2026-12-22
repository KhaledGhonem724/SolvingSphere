<?php

namespace App\Http\Controllers\Groups;

use App\Enums\VisibilityStatus;
use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GroupController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('search'));
        $mine = $request->boolean('mine');
        $isMine = fn ($people) => $people->where('users.user_handle', $user->user_handle);

        $groups = Group::listedFor($user)
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($mine, fn ($query) => $query->whereHas('people', $isMine))
            ->withCount('members')
            ->with(['people' => $isMine])
            ->latest('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Group $group) => $group->only(['id', 'name', 'description', 'membership', 'members_count', 'status'])
                + ['my_status' => $group->people->first()?->pivot->status]);

        return Inertia::render('groups/Index', ['groups' => $groups, 'filters' => ['search' => $search, 'mine' => $mine]]);
    }

    public function create(): Response
    {
        return Inertia::render('groups/Form', ['group' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $group = Group::create($this->validated($request) + ['owner_id' => $request->user()->user_handle]);
        $group->people()->attach($request->user(), ['role' => 'admin', 'status' => 'active']);

        return to_route('groups.show', $group)->with('success', 'Group created.');
    }

    public function show(Request $request, Group $group): Response
    {
        $user = $request->user();
        $me = $group->people()->find($user->user_handle)?->pivot;
        $isStaff = $user->hasAuthority('manage_groups');
        $isMember = $me?->status === 'active';
        $isAdmin = $isMember && $me->role === 'admin';

        // Not found instead of forbidden, so private groups are not revealed
        abort_unless(Group::listedFor($user)->whereKey($group->id)->exists(), 404);

        $canSee = $isStaff || $isMember || $group->membership === 'open';
        $people = $canSee
            ? $group->people()->orderBy('group_members.role')->orderBy('name')->get()->map(fn (User $person) => [
                'user_handle' => $person->user_handle,
                'name' => $person->name,
                'role' => $person->pivot->role,
                'status' => $person->pivot->status,
            ])
            : collect();

        return Inertia::render('groups/Show', [
            'group' => $group->only(['id', 'name', 'description', 'membership', 'owner_id', 'status']) + ['members_count' => $group->members()->count()],
            'me' => ['status' => $me?->status, 'isAdmin' => $isAdmin, 'isOwner' => $group->owner_id === $user->user_handle, 'isStaff' => $isStaff],
            'canSee' => $canSee,
            'members' => $people->where('status', 'active')->values(),
            'pending' => $isAdmin ? $people->where('status', '!=', 'active')->values() : [],
            'items' => $canSee ? $this->items($group) : [],
            'shareable' => $isMember ? $this->shareable($group, $user) : [],
        ]);
    }

    public function edit(Request $request, Group $group): Response
    {
        $this->ownerOnly($request, $group);

        return Inertia::render('groups/Form', ['group' => $group->only(['id', 'name', 'description', 'membership'])]);
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        $this->ownerOnly($request, $group);
        $group->update($this->validated($request));

        return to_route('groups.show', $group)->with('success', 'Group updated.');
    }

    public function destroy(Request $request, Group $group): RedirectResponse
    {
        $this->ownerOnly($request, $group);
        $group->delete();

        return to_route('groups.index')->with('success', 'Group deleted.');
    }

    /** Staff only: see routes/groups.php */
    public function toggleStatus(Group $group): RedirectResponse
    {
        $group->update(['status' => $group->status === VisibilityStatus::Visible ? VisibilityStatus::Hidden : VisibilityStatus::Visible]);

        return back()->with('success', 'Group is now '.$group->status->value.'.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'description' => 'nullable|string|max:2000',
            'membership' => ['required', Rule::in(['open', 'apply', 'invite'])],
        ]);
    }

    private function ownerOnly(Request $request, Group $group): void
    {
        abort_unless($group->owner_id === $request->user()->user_handle, 403);
    }

    private function items(Group $group): array
    {
        $containers = fn (string $type, string $path) => $group->{$type}()->get()->map(fn ($item) => [
            'type' => $type,
            'id' => $item->id,
            'title' => $item->title,
            'owner_id' => $item->owner_id,
            // The owner chose to share it, so members get the share link of a private one
            'url' => $item->visibility === 'private' ? "{$path}/shared/{$item->share_token}" : "{$path}/{$item->id}",
        ]);

        $blogs = $group->blogs()->where('blogs.status', VisibilityStatus::Visible)->get()->map(fn ($blog) => [
            'type' => 'blogs', 'id' => $blog->id, 'title' => $blog->title, 'owner_id' => $blog->owner_id, 'url' => "/blogs/{$blog->id}",
        ]);

        return [...$containers('sheets', '/sheet'), ...$containers('topics', '/topics'), ...$blogs];
    }

    /** The user's own sheets, topics and blogs that are not in the group yet. */
    private function shareable(Group $group, User $user): array
    {
        $options = [];
        foreach (Group::ITEMS as $type) {
            $items = $group->{$type}()->getRelated()->newQuery()
                ->where('owner_id', $user->user_handle)
                ->whereNotIn('id', $group->{$type}()->allRelatedIds())
                ->orderBy('title')
                ->get(['id', 'title']);

            foreach ($items as $item) {
                $options[] = ['type' => $type, 'id' => $item->id, 'title' => $item->title];
            }
        }

        return $options;
    }
}
