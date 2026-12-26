<?php

namespace App\Http\Controllers\Contests;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Groups\WritesEvents;
use App\Models\GroupEvent;
use App\Notifications\SiteNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/** The list of the contests that everybody can enter, and the form of the staff. ContestController has the pages of each one. */
class SiteContestController extends Controller
{
    use WritesEvents;

    /** Open to visitors who are not signed in. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $all = GroupEvent::where('type', 'contest')->whereNull('group_id')->withCount(['entries', 'allProblems as problems_count']);
        $row = fn (GroupEvent $event) => $event->only(['id', 'title', 'starts_at', 'ends_at', 'for_teams', 'entries_count', 'problems_count'])
            + ['url' => $event->url(), 'state' => $event->state(), 'plays' => $event->isPlayer($user)];

        return Inertia::render('contests/Index', [
            'ahead' => $all->clone()->where('ends_at', '>', now())->orderBy('starts_at')->get()->map($row),
            'ended' => $all->clone()->where('ends_at', '<=', now())->latest('ends_at')->paginate(15)->withQueryString()->through($row),
            'communities' => GroupEvent::aheadInCommunities($user)->limit(10)->get()->map(fn (GroupEvent $event) => $event->only(['id', 'title', 'starts_at', 'ends_at'])
                + ['state' => $event->state(), 'community' => $event->group->only(['name', 'slug', 'membership'])]),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('groups/EventForm', ['group' => null, 'event' => null, 'type' => 'contest', 'secret' => $this->secret($request->user())]);
    }

    public function store(Request $request): RedirectResponse
    {
        return redirect($this->make($request, null)->url())->with('success', 'Contest created.');
    }

    public function edit(Request $request, GroupEvent $event): Response
    {
        return Inertia::render('groups/EventForm', [
            'group' => null, 'event' => $this->fields($this->own($event)), 'type' => 'contest', 'secret' => $this->secret($request->user(), $event),
        ]);
    }

    public function update(Request $request, GroupEvent $event): RedirectResponse
    {
        $start = $this->own($event)->starts_at;
        $this->change($request, $event);
        if ($event->starts_at->ne($start) && $event->starts_at->isFuture()) {
            Notification::send(
                $event->entries()->with('players')->get()->flatMap->players->reject(fn ($player) => $player->is($request->user())),
                new SiteNotification('contest_moved', $event->title, $event->url(), $request->user()),
            );
        }

        return redirect($event->url())->with('success', 'Changes saved.');
    }

    public function destroy(GroupEvent $event): RedirectResponse
    {
        $this->own($event)->delete();

        return to_route('contests.index')->with('success', 'Contest deleted.');
    }

    /** The staff of the contests has no say in those of a community. */
    private function own(GroupEvent $event): GroupEvent
    {
        abort_unless($event->isSiteWide(), 404);

        return $event;
    }
}
