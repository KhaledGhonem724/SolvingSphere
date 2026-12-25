<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\Training;
use App\Models\TrainingWeek;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The weeks of a level: topic, sheet, session, and who came to it. */
class TrainingWeekController extends Controller
{
    use ReadsSchedules;

    public function index(Request $request, Group $group, Training $training): Response
    {
        $students = $training->students()->count();

        return Inertia::render('groups/manage/TrainingWeeks', [
            'community' => GroupManageController::frame($request, $group),
            'training' => $training->card(),
            'students' => $students,
            'weeks' => $training->weeks()->withCount(['problems', 'attendees'])->get()
                ->map(fn (TrainingWeek $week) => $week->only(['id', 'title', 'opens_at', 'attendance_at', 'problems_count', 'attendees_count'])
                    + ['session' => $week->session(), 'canMark' => $week->canMarkAttendance(), 'isOpen' => $week->isOpen()]),
        ]);
    }

    public function create(Request $request, Group $group, Training $training): Response
    {
        return $this->form($request, $group, $training, null);
    }

    public function store(Request $request, Group $group, Training $training): RedirectResponse
    {
        abort_if($training->weeks()->count() >= 60, 422);
        $this->save($request, $training->weeks()->make());

        return to_route('groups.trainings.weeks', [$group, $training])->with('success', 'Week added.');
    }

    public function edit(Request $request, Group $group, Training $training, TrainingWeek $week): Response
    {
        return $this->form($request, $group, $training, $week);
    }

    public function update(Request $request, Group $group, Training $training, TrainingWeek $week): RedirectResponse
    {
        $this->save($request, $week);

        return to_route('groups.trainings.weeks', [$group, $training])->with('success', 'Changes saved.');
    }

    public function destroy(Group $group, Training $training, TrainingWeek $week): RedirectResponse
    {
        $week->delete();

        return to_route('groups.trainings.weeks', [$group, $training])->with('success', 'Week deleted.');
    }

    public function attendance(Request $request, Group $group, Training $training, TrainingWeek $week): Response
    {
        abort_unless($week->canMarkAttendance(), 404);
        $came = $week->attendees()->allRelatedIds();
        $numbers = $group->asksUniversityNumber() ? $group->members()->toBase()->pluck('group_members.university_number', 'users.user_handle') : collect();

        return Inertia::render('groups/manage/TrainingAttendance', [
            'community' => GroupManageController::frame($request, $group),
            'training' => $training->card(),
            'week' => $week->only(['id', 'title', 'attendance_at']) + ['number' => $this->number($training, $week), 'session' => $week->session()],
            'students' => $training->students()->orderBy('users.name')->get(['users.user_handle', 'users.name'])
                ->map(fn (User $student) => $student->only(['user_handle', 'name']) + [
                    'came' => $came->contains($student->user_handle),
                    'university_number' => $numbers[$student->user_handle] ?? null,
                ]),
        ]);
    }

    /** The whole list at once: those who are not in it did not come. */
    public function mark(Request $request, Group $group, Training $training, TrainingWeek $week): RedirectResponse
    {
        abort_unless($week->canMarkAttendance(), 422);
        $present = $request->validate(['present' => 'present|array|max:2000', 'present.*' => 'string'])['present'];

        DB::transaction(function () use ($training, $week, $present) {
            $students = $training->students()->get(['users.user_handle'])->modelKeys();
            // What is known of people who left since is not touched
            $week->attendees()->detach(array_diff($students, $present));
            $week->attendees()->syncWithoutDetaching(array_values(array_intersect($students, $present)));
            $week->update(['attendance_at' => now()]);
        });

        return to_route('groups.trainings.weeks', [$group, $training])->with('success', 'Attendance saved.');
    }

    private function form(Request $request, Group $group, Training $training, ?TrainingWeek $week): Response
    {
        $last = $training->weeks()->get()->last();

        return Inertia::render('groups/manage/TrainingWeekForm', [
            'community' => GroupManageController::frame($request, $group),
            'training' => $training->card(),
            'week' => $week ? $week->only(['id', 'title', 'opens_at', 'session_at', 'session_minutes', 'place', 'slides_url', 'recording_url'])
                + ['number' => $this->number($training, $week), 'problems' => $week->problems->pluck('problem_handle')] : null,
            // A new week is like the last one, seven days later
            'after' => $last ? [
                'opens_at' => $last->opens_at->copy()->addWeek(), 'session_at' => $last->session_at?->copy()->addWeek(),
                'session_minutes' => $last->session_minutes, 'place' => $last->place,
            ] : null,
        ]);
    }

    private function save(Request $request, TrainingWeek $week): void
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:150',
            'opens_at' => 'required|date',
            'session_at' => 'nullable|date',
            'session_minutes' => 'required_with:session_at|integer|min:10|max:720',
            'place' => 'nullable|string|max:100',
            'slides_url' => 'nullable|string|max:500|url:http,https',
            'recording_url' => 'nullable|string|max:500|url:http,https',
            'problems' => 'present|array|max:30',
            'problems.*' => 'required|string|distinct|exists:problems,problem_handle',
        ], self::PROBLEM_MESSAGES);
        $problems = $this->problemOrder($data['problems']);
        unset($data['problems']);

        $data['opens_at'] = $this->siteTime($data['opens_at']);
        $data['session_at'] = isset($data['session_at']) ? $this->siteTime($data['session_at']) : null;
        $data['session_minutes'] ??= 120;

        DB::transaction(function () use ($week, $data, $problems) {
            $week->fill($data);
            // Without a session nobody was there or missed it. The same when it moves to a day that has not come.
            if ($week->attendance_at && ! $week->canMarkAttendance()) {
                $week->attendees()->detach();
                $week->attendance_at = null;
            }
            $week->save();
            $week->problems()->sync($problems);
        });
    }

    private function number(Training $training, TrainingWeek $week): int
    {
        return $training->weeks()->pluck('id')->search($week->id) + 1;
    }
}
