<?php

namespace App\Http\Controllers\Groups;

use App\Enums\VisibilityStatus;
use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\GroupPost;
use App\Models\Training;
use App\Models\User;
use App\Services\GroupScores;
use App\Services\TeamPages;
use App\Services\TrainingProgress;
use App\Support\Contrast;
use App\Support\Markdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GroupController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('groups/Form', ['group' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $group = new Group($this->validated($request) + ['owner_id' => $request->user()->user_handle]);
        $this->setLogo($request, $group);
        $group->save();
        $group->people()->attach($request->user(), ['role' => 'admin', 'status' => 'active']);

        return to_route('groups.show', $group)->with('success', 'Community created.');
    }

    private const TABS = ['posts', 'training', 'events', 'teams', 'ranking', 'shared', 'members'];

    public function show(Request $request, Group $group, GroupScores $scores, TrainingProgress $progress, TeamPages $teams): Response
    {
        $user = $request->user();
        $me = $group->people()->find($user->user_handle)?->pivot;
        $isStaff = $user->hasAuthority('manage_groups');
        $isMember = $me?->status === 'active';
        $isCoach = $isMember && in_array($me->role, ['admin', 'coach'], true);

        $canSee = $isStaff || $isMember || $group->membership === 'open';
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'posts';
        $period = in_array($request->query('period'), ['month', 'all'], true) ? $request->query('period') : 'week';

        return Inertia::render('groups/Show', [
            'tab' => $tab,
            // Only the open tab is loaded
            'posts' => $canSee && $tab === 'posts' ? $this->posts($group) : null,
            'events' => $canSee && $tab === 'events' ? $this->events($group) : [],
            // Where captains look for something to play
            'championships' => $canSee && in_array($tab, ['events', 'teams'], true) && $group->membership !== 'invite' ? $this->championships($group) : [],
            'teams' => $canSee && $tab === 'teams' ? $teams->for($group, $user, $isMember, $isCoach, $request->integer('team') ?: null) : null,
            'trainings' => $canSee && $tab === 'training' ? $this->trainings($group, $user, $isCoach) : [],
            // The sheet of this week and the next session of the levels I take
            'mine' => $isMember && in_array($tab, ['posts', 'training'], true) ? $progress->mine($user, $group) : [],
            'period' => $period,
            'ranking' => $canSee && $tab === 'ranking'
                ? $scores->ranking($group, ['week' => now()->subWeek(), 'month' => now()->subMonth(), 'all' => null][$period], $user)->take(100) : [],
            'group' => $group->card() + $group->only(['description', 'owner_id']) + ['members_count' => $group->members()->count()],
            'me' => ['status' => $me?->status, 'isCoach' => $isCoach, 'isOwner' => $group->owner_id === $user->user_handle, 'isStaff' => $isStaff],
            'needsNumber' => $isMember && $group->asksUniversityNumber() && ! $me->university_number,
            'canSee' => $canSee,
            // Never the university numbers: those are for the pages of coaches and admins
            'members' => $canSee && $tab === 'members' ? $this->members($group) : [],
            'requests' => $isCoach ? $group->requests()->count() : 0,
            'items' => $canSee ? $this->items($group) : [],
            'shareable' => $isMember ? $this->shareable($group, $user) : [],
        ]);
    }

    public function edit(Request $request, Group $group): Response
    {
        return Inertia::render('groups/Form', [
            'group' => GroupManageController::frame($request, $group) + $group->only(['tagline', 'description', 'art', 'is_public']),
        ]);
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        $group->fill($this->validated($request, $group));
        $old = $group->logo;
        $this->setLogo($request, $group);
        $group->save();
        if ($old && $old !== $group->logo) {
            Storage::disk('local')->delete($old);
        }

        return to_route('groups.edit', $group)->with('success', 'Community updated.');
    }

    public function destroy(Group $group): RedirectResponse
    {
        $group->delete();
        if ($group->logo) {
            Storage::disk('local')->delete($group->logo);
        }

        return to_route('communities.index')->with('success', 'Community deleted.');
    }

    /** Staff only: see routes/groups.php */
    public function toggleStatus(Group $group): RedirectResponse
    {
        $group->update(['status' => $group->status === VisibilityStatus::Visible ? VisibilityStatus::Hidden : VisibilityStatus::Visible]);

        return back()->with('success', 'Group is now '.$group->status->value.'.');
    }

    private function validated(Request $request, ?Group $group = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            // An old link stops working when this changes, so only the owner may do it
            'slug' => [$group && $request->user()->can('own', $group) ? 'sometimes' : 'exclude', 'required', 'string', 'max:60',
                'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('groups', 'slug')->ignore($group)],
            'type' => ['sometimes', Rule::in(Group::TYPES)],
            'city' => 'nullable|string|max:60',
            'tagline' => 'nullable|string|max:150',
            'description' => 'nullable|string|max:2000',
            'membership' => ['required', Rule::in(['open', 'apply', 'invite'])],
            'is_public' => 'sometimes|boolean',
            'color' => ['sometimes', 'bail', 'required', 'regex:/^#[0-9a-f]{6}$/i', function ($attribute, $value, $fail) {
                if (Contrast::withWhite($value) < 4.5) {
                    $fail('This color is too light: white text on it is hard to read.');
                }
            }],
            'art' => ['sometimes', Rule::in(Group::ART)],
            // Not SVG: a file like that can carry a script
            'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024|dimensions:min_width=64,min_height=64,max_width=3000,max_height=3000',
        ], [
            'slug.regex' => 'Use only small English letters, numbers and dashes.',
            'slug.unique' => 'Another community has this link.',
            'logo.dimensions' => 'The logo must be between 64 and 3000 pixels wide and high.',
        ]);
        unset($data['logo']);
        if ($data['membership'] === 'invite') {
            $data['is_public'] = false;
        }

        return $data;
    }

    /** Kept outside the public folder, because the logo of a private community is private too. */
    private function setLogo(Request $request, Group $group): void
    {
        if ($request->hasFile('logo')) {
            $group->logo = $request->file('logo')->store('community-logos', 'local');
        } elseif ($request->boolean('remove_logo')) {
            $group->logo = null;
        }
    }

    private function members(Group $group): Collection
    {
        return $group->members()->orderByRaw("case group_members.role when 'admin' then 1 when 'coach' then 2 else 3 end")->orderBy('name')->get()
            ->map(fn (User $person) => $person->only(['user_handle', 'name']) + ['role' => $person->pivot->role]);
    }

    private function posts(Group $group): LengthAwarePaginator
    {
        $row = fn (GroupPost $post) => $post->only(['id', 'is_pinned', 'created_at']) + ['html' => Markdown::html($post->content), 'author' => $post->author];

        return $group->posts()->whereNull('parent_id')->with(['author:user_handle,name', 'replies.author:user_handle,name'])
            ->orderByDesc('is_pinned')->latest('id')->paginate(15)->withQueryString()
            ->through(fn (GroupPost $post) => $row($post) + ['replies' => $post->replies->map($row)]);
    }

    /** Those that did not end, and how many teams of this community are in. */
    private function championships(Group $group): Collection
    {
        return GroupEvent::whereNotNull('championship_id')->where('round', 'qualifier')
            ->whereHas('championship.final', fn ($final) => $final->where('ends_at', '>', now()))
            ->with('championship')->withCount(['entries' => fn ($entries) => $entries->where('group_id', $group->id)])->orderBy('starts_at')->get()
            ->map(fn (GroupEvent $event) => $event->only(['id', 'title', 'starts_at', 'entries_count']) + ['url' => $event->championship->url(), 'state' => $event->state()]);
    }

    private function events(Group $group): Collection
    {
        return $group->events()->withCount('allProblems as problems_count')->orderByDesc('ends_at')->limit(50)->get()
            ->map(fn (GroupEvent $event) => $event->only(['id', 'type', 'title', 'starts_at', 'ends_at', 'problems_count']) + ['state' => $event->state()]);
    }

    private function trainings(Group $group, User $user, bool $isCoach): Collection
    {
        $mine = $user->belongsToMany(Training::class, 'training_enrollments', 'user_id', 'training_id')->withPivot('finished_at')->get()->keyBy('id');

        return $group->trainings()->when(! $isCoach, fn ($query) => $query->where('status', '!=', 'draft'))
            ->with(['coach:user_handle,name', 'weeks:id,training_id,title,opens_at'])->get()
            ->map(fn (Training $training) => $training->outline() + [
                'coach' => $training->coach?->name,
                'mine' => $mine->has($training->id) ? ($mine[$training->id]->pivot->finished_at ? 'finished' : 'enrolled') : null,
            ]);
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

        $blogs = $group->blogs()->published()->get()->map(fn ($blog) => [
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
                ->when($type === 'blogs', fn ($query) => $query->where('is_draft', false))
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
