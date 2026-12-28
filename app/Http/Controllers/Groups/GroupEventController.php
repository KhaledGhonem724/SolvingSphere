<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Notifications\SiteNotification;
use App\Services\GroupScores;
use App\Support\Markdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/** Assignments and contests of a group. */
class GroupEventController extends Controller
{
    use WritesEvents;

    public function create(Request $request, Group $group): Response
    {
        return Inertia::render('groups/EventForm', [
            'group' => $group->only(['id', 'name']),
            'event' => null,
            'type' => $request->query('type') === 'contest' ? 'contest' : 'assignment',
            'secret' => $request->query('type') === 'contest' ? $this->secret($request->user()) : [],
        ]);
    }

    public function store(Request $request, Group $group): RedirectResponse
    {
        $event = $this->make($request, $group);

        Notification::send(
            $group->members()->get()->reject(fn ($member) => $member->is($request->user())),
            new SiteNotification('group_event', $event->title, $event->url(), $request->user()),
        );

        return to_route('groups.events.show', [$group, $event])->with('success', $event->type === 'contest' ? 'Contest created.' : 'Assignment created.');
    }

    /** The page of an assignment. A contest has more pages: see ContestController. */
    public function show(Request $request, Group $group, GroupEvent $event, GroupScores $scores): Response
    {
        if ($event->type === 'contest') {
            return app(ContestController::class)->show($request, $event);
        }

        return Inertia::render('groups/Event', [
            'group' => $group->only(['id', 'name']),
            'event' => $event->only(['id', 'type', 'title', 'starts_at', 'ends_at']) + ['state' => $event->state(), 'html' => Markdown::html($event->description)],
            'problems' => $event->problems->map->only(['problem_handle', 'title', 'difficulty']),
            'results' => $scores->results($event),
            'isCoach' => $request->user()->can('coach', $group),
        ]);
    }

    public function edit(Request $request, Group $group, GroupEvent $event): Response
    {
        return Inertia::render('groups/EventForm', [
            'group' => $group->only(['id', 'name']),
            'event' => $this->fields($event),
            'type' => $event->type,
            'secret' => $event->type === 'contest' ? $this->secret($request->user(), $event) : [],
        ]);
    }

    public function update(Request $request, Group $group, GroupEvent $event): RedirectResponse
    {
        $this->change($request, $event);

        return to_route('groups.events.show', [$group, $event])->with('success', 'Changes saved.');
    }

    public function destroy(Group $group, GroupEvent $event): RedirectResponse
    {
        $event->delete();

        return to_route('groups.show', [$group, 'tab' => 'events'])->with('success', $event->type === 'contest' ? 'Contest deleted.' : 'Assignment deleted.');
    }
}
