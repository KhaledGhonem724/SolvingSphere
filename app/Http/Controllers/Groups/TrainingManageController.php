<?php

namespace App\Http\Controllers\Groups;

use App\Events\ChatChanged;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Group;
use App\Models\Training;
use App\Models\TrainingWeek;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Services\TrainingProgress;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Where coaches make the levels of the training and follow their students. */
class TrainingManageController extends Controller
{
    use ReadsSchedules;

    public function index(Request $request, Group $group): Response
    {
        return Inertia::render('groups/manage/Trainings', [
            'community' => GroupManageController::frame($request, $group),
            'trainings' => $group->trainings()->with('coach:user_handle,name')->withCount('weeks')->get()
                ->map(fn (Training $training) => $training->card() + [
                    'coach' => $training->coach?->name,
                    'weeks_count' => $training->weeks_count,
                    'students_count' => $training->students()->count(),
                ]),
        ]);
    }

    public function create(Request $request, Group $group): Response
    {
        return $this->form($request, $group, null);
    }

    public function store(Request $request, Group $group): RedirectResponse
    {
        $data = $this->validated($request, $group);
        // Weeks at the same hour, one after the other. The coach fills in topics and problems afterwards.
        $plan = $request->validate([
            'weeks' => 'required|integer|min:1|max:30',
            'opens_at' => 'required|date',
            'session_at' => 'nullable|date|after_or_equal:opens_at',
            'place' => 'nullable|string|max:100',
        ], ['session_at.after_or_equal' => 'The first session cannot be before the first week opens.']);
        $opens = $this->siteTime($plan['opens_at']);
        $session = isset($plan['session_at']) ? $this->siteTime($plan['session_at']) : null;

        $training = DB::transaction(function () use ($group, $data, $plan, $opens, $session) {
            $training = $group->trainings()->create($data);
            foreach (range(0, $plan['weeks'] - 1) as $week) {
                $training->weeks()->create([
                    'opens_at' => $opens->copy()->addWeeks($week),
                    'session_at' => $session?->copy()->addWeeks($week),
                    'place' => $plan['place'] ?? null,
                ]);
            }

            return $training;
        });

        return to_route('groups.trainings.weeks', [$group, $training])->with('success', 'Level created. Now fill in its weeks.');
    }

    /** The follow-up page: every student and every week. */
    public function students(Request $request, Group $group, Training $training, TrainingProgress $progress): Response
    {
        $rows = $progress->rows($training);
        $enrolled = $training->enrolled()->allRelatedIds();
        $higher = $group->trainings()->where('level', '>', $training->level)->where('status', '!=', 'draft')->get();

        return Inertia::render('groups/manage/TrainingStudents', [
            'community' => GroupManageController::frame($request, $group),
            'training' => $training->card(),
            'weeks' => $training->weeks->map(fn (TrainingWeek $week) => $week->only(['id', 'title']) + ['isOpen' => $week->isOpen()]),
            'asked' => $progress->asked($training) + ['final' => $training->finalEvent?->title],
            'students' => $rows,
            // Where those who are ready can go: the level above, which may run more than once
            'next' => $higher->where('level', $higher->min('level'))->values()->map->card(),
            'others' => $group->members()->whereNotIn('users.user_handle', $enrolled)->orderBy('users.name')->limit(1000)
                ->get(['users.user_handle', 'users.name'])->map->only(['user_handle', 'name']),
        ]);
    }

    public function edit(Request $request, Group $group, Training $training): Response
    {
        return $this->form($request, $group, $training);
    }

    public function update(Request $request, Group $group, Training $training): RedirectResponse
    {
        $training->update($this->validated($request, $group));

        return back()->with('success', 'Changes saved.');
    }

    public function destroy(Group $group, Training $training): RedirectResponse
    {
        $training->delete();

        return to_route('groups.trainings.index', $group)->with('success', 'Level deleted.');
    }

    /** Also brings back somebody who was marked as finished by mistake. */
    public function add(Request $request, Group $group, Training $training): RedirectResponse
    {
        $handle = ltrim(trim($request->validate(['user_handle' => 'required|string|max:255'])['user_handle']), '@');
        $member = $group->members()->find($handle);
        if (! $member) {
            return back()->withErrors(['user_handle' => 'Nobody in this community has this username.']);
        }
        $changed = $training->enrolled()->syncWithoutDetaching([$member->user_handle => ['finished_at' => null]]);
        if ($changed['attached'] && $training->status !== 'draft') {
            $this->tell(new Collection([$member]), 'training', $training, $request);
        }

        return back()->with('success', $changed['attached'] ? 'Student added.' : 'Changes saved.');
    }

    /** The students did what was asked. With "to" they also start another level. */
    public function finish(Request $request, Group $group, Training $training): RedirectResponse
    {
        $students = $this->chosen($request, $training);
        $to = $request->validate(['to' => 'nullable|integer'])['to'] ?? null;
        // Drafts are not shown to students, so nobody is sent there
        $next = $to ? $group->trainings()->where('status', '!=', 'draft')->whereKeyNot($training->id)->findOrFail($to) : null;

        $new = DB::transaction(function () use ($training, $students, $next) {
            $training->enrolled()->newPivotStatement()->where('training_id', $training->id)
                ->whereIn('user_id', $students->modelKeys())->whereNull('finished_at')->update(['finished_at' => now(), 'updated_at' => now()]);

            return $next ? $next->enrolled()->syncWithoutDetaching($students->modelKeys())['attached'] : [];
        });
        if ($next) {
            $this->tell($students->whereIn('user_handle', $new), 'training', $next, $request);
        } else {
            $this->tell($students->whereNull('pivot.finished_at'), 'training_done', $training, $request);
        }

        return back()->with('success', $next ? 'Students moved to the next level.' : 'Students marked as finished.');
    }

    public function remove(Request $request, Group $group, Training $training): RedirectResponse
    {
        $training->enrolled()->detach($this->chosen($request, $training)->modelKeys());

        return back()->with('success', 'Students removed from the level.');
    }

    /** One private message to each of the chosen students, from the coach who writes it. */
    public function message(Request $request, Group $group, Training $training): RedirectResponse
    {
        $content = $request->validate(['content' => 'required|string|max:4000'])['content'];
        $coach = $request->user();
        $sent = 0;

        foreach ($this->chosen($request, $training) as $student) {
            // Somebody who blocked the coach stays unreached
            if ($student->is($coach) || $coach->hasBlockWith($student)) {
                continue;
            }
            $conversation = Conversation::open($coach, $student);
            $message = $conversation->messages()->create(['user_id' => $coach->user_handle, 'content' => $content]);
            $conversation->markRead($coach, $message->id);
            ChatChanged::tell($conversation);
            $sent++;
        }

        return $sent ? back()->with('success', $sent === 1 ? 'Message sent.' : 'Messages sent.') : back()->with('error', 'You cannot message these people.');
    }

    /** @return Collection<int, User> those of the sent handles who are students of this level */
    private function chosen(Request $request, Training $training): Collection
    {
        $handles = $request->validate(['handles' => 'required|array|max:200', 'handles.*' => 'string'])['handles'];
        $students = $training->students()->whereKey($handles)->get();
        abort_if($students->isEmpty(), 422);

        return $students;
    }

    private function tell(Collection $people, string $kind, Training $training, Request $request): void
    {
        Notification::send(
            $people->reject(fn (User $person) => $person->is($request->user())),
            new SiteNotification($kind, $training->title, $training->card()['url'], $request->user()),
        );
    }

    private function form(Request $request, Group $group, ?Training $training): Response
    {
        return Inertia::render('groups/manage/TrainingForm', [
            'community' => GroupManageController::frame($request, $group),
            'training' => $training ? $training->card() + $training->only(['description', 'coach_id', 'min_solved', 'min_attended', 'final_event_id']) : null,
            'nextLevel' => min(20, (int) $group->trainings()->max('level') + ($group->trainings()->exists() ? 1 : 0)),
            'coaches' => $group->members()->wherePivotIn('role', ['admin', 'coach'])->orderBy('users.name')
                ->get(['users.user_handle', 'users.name'])->map->only(['user_handle', 'name']),
            'contests' => $group->events()->where('type', 'contest')->latest('starts_at')->limit(50)->get(['id', 'title', 'starts_at']),
        ]);
    }

    private function validated(Request $request, Group $group): array
    {
        return $request->validate([
            'level' => 'required|integer|min:0|max:20',
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:5000',
            'status' => ['required', Rule::in(Training::STATUSES)],
            'coach_id' => ['nullable', 'string', function ($attribute, $value, $fail) use ($group) {
                if (! $group->members()->wherePivotIn('role', ['admin', 'coach'])->whereKey($value)->exists()) {
                    $fail('Choose a coach of this community.');
                }
            }],
            'min_solved' => 'required|integer|min:0|max:100',
            'min_attended' => 'required|integer|min:0|max:30',
            'final_event_id' => ['nullable', Rule::exists('group_events', 'id')->where('group_id', $group->id)->where('type', 'contest')],
        ]);
    }
}
