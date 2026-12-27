<?php

namespace App\Http\Controllers\Contests;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Groups\WritesEvents;
use App\Models\Championship;
use App\Models\ContestTrial;
use App\Models\GroupEvent;
use App\Services\ChampionshipSeats;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The list of the contests that everybody can enter, and the form of the staff. ContestController has the pages of each one. */
class SiteContestController extends Controller
{
    use WritesEvents;

    /** Open to visitors who are not signed in. */
    public function index(Request $request, ChampionshipSeats $seats): Response
    {
        $seats->settleAll();
        $user = $request->user();
        $all = GroupEvent::where('type', 'contest')->whereNull('group_id')->whereNull('championship_id')->withCount(['entries', 'allProblems as problems_count']);
        $row = fn (GroupEvent $event) => $event->only(['id', 'title', 'starts_at', 'ends_at', 'for_teams', 'entries_count', 'problems_count'])
            + ['url' => $event->url(), 'state' => $event->state(), 'plays' => $event->isPlayer($user)];

        return Inertia::render('contests/Index', [
            // What I was asked to try before the others
            'trials' => $user ? ContestTrial::where('user_id', $user->user_handle)->whereHas('event', fn ($event) => $event->where('starts_at', '>', now()))->with('event')->get()
                ->map(fn (ContestTrial $trial) => ['id' => $trial->id, 'title' => $trial->event->title, 'starts_at' => $trial->event->starts_at, 'state' => $trial->state()]) : [],
            // The last ones, with those that go on first
            'championships' => Championship::with(['qualifier' => fn ($event) => $event->withCount('entries'), 'final'])->latest('id')->limit(6)->get()
                ->map(fn (Championship $row) => $row->only(['id', 'title']) + [
                    'url' => $row->url(), 'stage' => $row->stage(), 'teams' => $row->qualifier->entries_count,
                    'qualifier_at' => $row->qualifier->starts_at, 'final_at' => $row->final->starts_at,
                ])->sortBy(fn (array $row) => $row['stage'] === 'ended')->values(),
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

    public function edit(Request $request, GroupEvent $event): Response|RedirectResponse
    {
        // Both contests of a championship have one form
        if ($event->championship_id) {
            return to_route('championships.edit', $event->championship_id);
        }

        return Inertia::render('groups/EventForm', [
            'group' => null, 'event' => $this->fields($this->own($event)), 'type' => 'contest', 'secret' => $this->secret($request->user(), $event),
        ]);
    }

    public function update(Request $request, GroupEvent $event): RedirectResponse
    {
        $start = $this->own($event)->starts_at;
        $this->change($request, $event);
        $this->tellNewTime($event, $start, $request->user());

        return redirect($event->url())->with('success', 'Changes saved.');
    }

    public function destroy(GroupEvent $event): RedirectResponse
    {
        $this->own($event)->delete();

        return to_route('contests.index')->with('success', 'Contest deleted.');
    }

    /** The staff of the contests has no say in those of a community, and those of a championship are not changed alone. */
    private function own(GroupEvent $event): GroupEvent
    {
        abort_unless($event->isSiteWide() && $event->championship_id === null, 404);

        return $event;
    }
}
