<?php

namespace App\Http\Controllers\Groups;

use App\Models\ContestQuestion;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\User;
use App\Notifications\SiteNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Contestants ask, coaches answer one side or everybody, and announce what nobody asked. */
class ContestQuestionController extends ContestController
{
    /** The most that one side may have waiting for an answer. */
    private const WAITING = 5;

    public function index(Request $request, Group $group, GroupEvent $event): Response
    {
        $isCoach = $request->user()->can('coach', $group);
        $places = $event->allProblems->modelKeys();

        return Inertia::render('contests/Questions', [
            'contest' => fn () => self::frame($request, $event),
            'questions' => fn () => $event->questions()->with('user:user_handle,name')
                ->when(! $isCoach, fn ($query) => $query->visibleTo($event->side($request->user())))
                ->latest('id')->limit(200)->get()->map(fn (ContestQuestion $row) => $row->only(['id', 'question', 'answer', 'answered_at', 'is_public', 'created_at']) + [
                    // Everybody reads the question, but not whose it is
                    'by' => $isCoach || in_array($row->user_id, $event->side($request->user()), true) ? $row->user?->name : null,
                    'problem' => $row->problem_id === null ? null : array_search($row->problem_id, $places, true),
                ]),
        ]);
    }

    public function ask(Request $request, Group $group, GroupEvent $event): RedirectResponse
    {
        abort_unless($event->isPlayer($request->user()), 403);
        if ($event->state() !== 'running') {
            throw ValidationException::withMessages(['question' => 'Questions are open during the contest only.']);
        }
        $data = $this->read($request, $event, ['question' => 'required|string|max:1000']);
        if ($event->questions()->whereIn('user_id', $event->side($request->user()))->whereNull('answered_at')->count() >= self::WAITING) {
            throw ValidationException::withMessages(['question' => 'Wait for an answer to your other questions first.']);
        }
        $event->questions()->create($data + ['user_id' => $request->user()->user_handle]);

        return back()->with('success', 'Your question was sent to the coaches.');
    }

    public function announce(Request $request, Group $group, GroupEvent $event): RedirectResponse
    {
        $event->questions()->create($this->read($request, $event, ['answer' => 'required|string|max:1000']) + ['answered_at' => now(), 'is_public' => true]);

        return back()->with('success', 'Everybody in the contest sees it now.');
    }

    /** Also changes an answer that was given before. */
    public function answer(Request $request, Group $group, GroupEvent $event, ContestQuestion $question): RedirectResponse
    {
        $question->update($request->validate(['answer' => 'required|string|max:1000', 'is_public' => 'required|boolean']) + ['answered_at' => now()]);

        if ($question->user) {
            $side = User::whereIn('user_handle', $event->side($question->user))->get();
            Notification::send($side, new SiteNotification('contest_answer', $event->title, "{$event->url()}/questions", $request->user()));
        }

        return back()->with('success', 'Answer sent.');
    }

    /** The text, and the problem it is about by its place in the contest. */
    private function read(Request $request, GroupEvent $event, array $rules): array
    {
        $data = $request->validate($rules + ['problem' => 'nullable|integer|min:0|max:'.($event->allProblems->count() - 1)]);
        $place = $data['problem'] ?? null;
        unset($data['problem']);

        return $data + ['problem_id' => $place === null ? null : $event->allProblems[$place]->id];
    }
}
