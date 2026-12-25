<?php

namespace App\Http\Controllers\Arena;

use App\Http\Controllers\Controller;
use App\Jobs\RunPromptAttempt;
use App\Models\PromptAttempt;
use App\Models\PromptProblem;
use App\Support\TextOverlap;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PromptArenaController extends Controller
{
    public function index(Request $request)
    {
        $mine = fn ($query) => $query->where('owner_id', $request->user()->user_handle);

        return Inertia::render('Arena/Index', [
            'problems' => PromptProblem::orderBy('position')
                ->select(['id', 'slug', 'title', 'difficulty'])
                ->withCount(['attempts' => $mine])
                ->withMax(['attempts as best_score' => $mine], 'score')
                ->get(),
        ]);
    }

    public function show(Request $request, PromptProblem $problem)
    {
        $handle = $request->user()->user_handle;

        return Inertia::render('Arena/Show', [
            'problem' => $problem->only(['slug', 'title', 'difficulty', 'statement'])
                + ['samples' => $problem->tests()->where('is_sample', true)->get(['input', 'expected'])],
            'attempts' => $problem->attempts()->where('owner_id', $handle)->latest('id')->limit(20)->get([
                'id', 'number', 'prompt', 'status', 'code', 'passed', 'total', 'results', 'score_parts', 'score', 'error', 'model', 'model_ms',
            ]),
            'attemptsLeft' => max(0, config('services.arena_ai.daily_limit') - $this->usedToday($handle)),
        ]);
    }

    public function store(Request $request, PromptProblem $problem)
    {
        $validated = $request->validate(['prompt' => 'required|string|min:10|max:2000']);
        $handle = $request->user()->user_handle;

        if (TextOverlap::share($validated['prompt'], $problem->statement) > 0.5) {
            $this->reject('Explain the solution in your own words instead of copying the problem text.');
        }

        // A worker that died leaves its attempt behind, so old ones do not block forever
        $busy = PromptAttempt::where('owner_id', $handle)
            ->whereIn('status', ['queued', 'running'])
            ->where('created_at', '>', now()->subMinutes(15))
            ->exists();

        if ($busy) {
            $this->reject('Your previous attempt is still running.');
        }

        if ($this->usedToday($handle) >= config('services.arena_ai.daily_limit')) {
            $this->reject('You have used all your attempts for today.');
        }

        // Attempts that failed on our side do not count against the player
        $number = $problem->attempts()->where('owner_id', $handle)->where('status', '!=', 'error')->count() + 1;

        RunPromptAttempt::dispatch($problem->attempts()->create([
            'owner_id' => $handle,
            'number' => $number,
            'prompt' => $validated['prompt'],
            'status' => 'queued',
        ]));

        return back();
    }

    private function usedToday(string $handle): int
    {
        return PromptAttempt::where('owner_id', $handle)
            ->where('status', '!=', 'error')
            ->where('created_at', '>=', now()->startOfDay())
            ->count();
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['prompt' => $message]);
    }
}
