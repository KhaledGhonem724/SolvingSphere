<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\Training;
use App\Models\TrainingWeek;
use App\Services\TrainingProgress;
use App\Support\Markdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** The training as its students see it. */
class TrainingController extends Controller
{
    /** Everything I take now, in all my communities, and what I finished. */
    public function index(Request $request, TrainingProgress $progress): Response
    {
        $user = $request->user();

        return Inertia::render('trainings/Index', [
            'trainings' => $progress->mine($user),
            'finished' => Training::ofMember($user)->with('group:id,name')
                ->join('training_enrollments', fn ($join) => $join->on('training_enrollments.training_id', '=', 'trainings.id')
                    ->where('training_enrollments.user_id', $user->user_handle))
                ->whereNotNull('training_enrollments.finished_at')->orderByDesc('training_enrollments.finished_at')->limit(50)
                ->get(['trainings.*', 'training_enrollments.finished_at'])
                ->map(fn (Training $training) => $training->card() + ['community' => $training->group->name, 'finished_at' => Carbon::parse($training->finished_at)]),
        ]);
    }

    public function show(Request $request, Group $group, Training $training, TrainingProgress $progress): Response
    {
        $user = $request->user();
        $isCoach = $user->can('coach', $group);
        abort_if($training->status === 'draft' && ! $isCoach, 404);

        $me = $progress->rows($training, $user)->first();
        $training->loadMissing('weeks.problems:id,problem_handle,title,difficulty,website', 'finalEvent', 'coach:user_handle,name');
        // The sheets are for the students. Coaches also see the weeks that are not open yet.
        $shown = $training->weeks->filter(fn (TrainingWeek $week) => $isCoach || ($me && $week->isOpen()));
        $states = $me ? $progress->problems($user, $shown->flatMap->problems->pluck('id')->unique()->values()) : null;
        $current = $progress->current($training);
        $mine = collect($me['weeks'] ?? [])->keyBy('id');

        return Inertia::render('trainings/Show', [
            'group' => $group->only(['id', 'name', 'color']),
            'training' => $training->card() + [
                'html' => $training->description ? Markdown::html($training->description) : null,
                'coach' => $training->coach?->name,
            ],
            'weeks' => $training->weeks->map(fn (TrainingWeek $week) => $week->only(['id', 'title', 'opens_at']) + [
                'isOpen' => $week->isOpen(),
                'isCurrent' => $week->is($current),
                'session' => $week->session(),
                'links' => $shown->contains($week) ? $week->only(['slides_url', 'recording_url']) : null,
                'count' => $week->problems->count(),
                'mine' => $mine->get($week->id),
                'problems' => $shown->contains($week) ? $week->problems->map(fn ($problem) => $problem->only(['problem_handle', 'title', 'difficulty', 'website'])
                    + ['mine' => $states[$problem->id] ?? null]) : null,
            ]),
            'asked' => $progress->asked($training) + [
                'final' => $training->finalEvent ? $training->finalEvent->only(['id', 'title', 'starts_at', 'ends_at']) : null,
            ],
            'me' => $me,
            'can' => [
                'enroll' => ! $me && $training->status === 'open' && $group->roleOf($user) !== null,
                'manage' => $isCoach,
            ],
        ]);
    }

    public function enroll(Request $request, Group $group, Training $training): RedirectResponse
    {
        abort_if($training->status === 'draft' && ! $request->user()->can('coach', $group), 404);
        abort_unless($training->status === 'open', 403);
        $training->enrolled()->syncWithoutDetaching([$request->user()->user_handle]);

        return back()->with('success', 'You are enrolled.');
    }

    /** What was solved and attended is kept, for those who come back. */
    public function leave(Request $request, Group $group, Training $training): RedirectResponse
    {
        $training->enrolled()->newPivotStatement()->where('training_id', $training->id)
            ->where('user_id', $request->user()->user_handle)->whereNull('finished_at')->delete();

        return back()->with('success', 'You left the training.');
    }
}
