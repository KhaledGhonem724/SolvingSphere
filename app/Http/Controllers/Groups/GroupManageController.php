<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\TrainingWeek;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/** The pages from which coaches and admins run their community. */
class GroupManageController extends Controller
{
    public function overview(Request $request, Group $group): Response
    {
        $weeks = fn () => TrainingWeek::whereHas('training', fn ($training) => $training->where('group_id', $group->id)->where('status', '!=', 'draft'))
            ->with('training:id,group_id,level,title,status');
        $row = fn (TrainingWeek $week) => $week->only(['id', 'title', 'opens_at']) + ['training' => $week->training->card(), 'session' => $week->session()];
        $session = $weeks()->whereNotNull('session_at')->where('session_at', '>=', today())->whereNull('attendance_at')->orderBy('session_at')->first();

        return Inertia::render('groups/manage/Overview', [
            'community' => self::frame($request, $group),
            'members' => $group->members()->count(),
            // Sessions that ended and nobody marked who came, not older than a month
            'unmarked' => $weeks()->whereNull('attendance_at')->whereBetween('session_at', [now()->subMonth(), now()->subHours(3)])
                ->whereHas('training.enrolled')->orderBy('session_at')->limit(5)->get()->map($row),
            // Weeks that opened or will in a few days, and have no problems yet
            'unprepared' => $weeks()->doesntHave('problems')->whereBetween('opens_at', [now()->subWeek(), now()->addDays(5)])
                ->orderBy('opens_at')->limit(5)->get()->map($row),
            'session' => $session ? $row($session) + ['students' => $session->training->students()->count(), 'canMark' => $session->canMarkAttendance()] : null,
            'coaches' => $group->members()->wherePivotIn('role', ['admin', 'coach'])->count(),
            'events' => $group->events()->withCount('allProblems as problems_count')->where('ends_at', '>', now())->orderBy('starts_at')->limit(5)->get()
                ->map(fn (GroupEvent $event) => $event->only(['id', 'type', 'title', 'starts_at', 'ends_at', 'problems_count']) + ['state' => $event->state()]),
        ]);
    }

    public function requests(Request $request, Group $group): Response
    {
        $people = $group->requests()->orderBy('group_members.created_at')->orderBy('group_members.id')->get();
        // Two people with one number: a mistake, or somebody using the number of another
        $numbers = $group->people()->toBase()->whereNotNull('university_number')->pluck('university_number')->countBy();

        return Inertia::render('groups/manage/Requests', [
            'community' => self::frame($request, $group),
            'requests' => $people->map(fn (User $person) => $person->only(['user_handle', 'name', 'solved_problems']) + [
                'university_number' => $person->pivot->university_number,
                'sameNumber' => ($numbers[$person->pivot->university_number ?? ''] ?? 0) > 1,
                'asked_at' => $person->pivot->created_at,
            ]),
        ]);
    }

    /** Accept one request, or all those that were on the page. */
    public function accept(Request $request, Group $group): RedirectResponse
    {
        $handles = $request->validate(['handles' => 'required|array|max:500', 'handles.*' => 'string'])['handles'];
        $people = $group->requests()->whereKey($handles)->get();
        abort_if($people->isEmpty(), 422);

        $group->people()->newPivotStatement()->where('group_id', $group->id)->where('status', 'requested')
            ->whereIn('user_id', $people->modelKeys())->update(['status' => 'active', 'updated_at' => now()]);
        Notification::send($people, new SiteNotification('group_joined', $group->name, "/groups/{$group->id}", $request->user()));

        return back()->with('success', $people->count() === 1 ? 'Request accepted.' : 'Requests accepted.');
    }

    public function refuse(Group $group, User $user): RedirectResponse
    {
        abort_unless($group->requests()->whereKey($user->user_handle)->exists(), 422);
        $group->people()->detach($user);

        return back()->with('success', 'Request refused.');
    }

    public function people(Request $request, Group $group): Response
    {
        $search = mb_substr(trim((string) $request->query('search')), 0, 100);
        $row = fn (User $person) => $person->only(['user_handle', 'name'])
            + ['role' => $person->pivot->role, 'university_number' => $person->pivot->university_number];

        return Inertia::render('groups/manage/People', [
            'community' => self::frame($request, $group),
            'search' => $search,
            'people' => $group->members()
                ->when($search !== '', fn ($query) => Like::any($query, ['users.name', 'users.user_handle', 'group_members.university_number'], $search))
                ->orderByRaw("case group_members.role when 'admin' then 1 when 'coach' then 2 else 3 end")->orderBy('name')
                ->paginate(50)->withQueryString()->through($row),
            'invited' => $group->people()->wherePivot('status', 'invited')->orderBy('name')->get()->map($row),
        ]);
    }

    /** What the frame around every management page needs. */
    public static function frame(Request $request, Group $group): array
    {
        return $group->card() + [
            'owner_id' => $group->owner_id,
            'asksNumber' => $group->asksUniversityNumber(),
            'requests' => $group->requests()->count(),
            'isAdmin' => $request->user()->can('administer', $group),
            'isOwner' => $request->user()->can('own', $group),
        ];
    }
}
