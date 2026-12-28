<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProblemRequest;
use App\Models\Problem;
use App\Models\Tag;
use App\Services\Arena\Languages;
use App\Services\ProblemWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Staff write problems here, and give any problem hidden tests. */
class ProblemEditorController extends Controller
{
    public function create()
    {
        return $this->form(null);
    }

    public function store(StoreProblemRequest $request, ProblemWriter $writer)
    {
        $problem = $writer->save(new Problem, $request->validated());

        return to_route('problems.show', $problem)->with('success', 'Problem saved.');
    }

    public function edit(Problem $problem)
    {
        // Its tests come from the workshop
        if ($draft = $problem->draft) {
            return to_route('workshop.show', $draft);
        }

        return $this->form($problem);
    }

    public function update(StoreProblemRequest $request, Problem $problem, ProblemWriter $writer)
    {
        abort_if($problem->draft()->exists(), 403);
        $writer->save($problem, $request->validated());

        return to_route('problems.show', $problem)->with('success', 'Problem saved.');
    }

    /** The inputs of many tests, from a program that the staff wrote. Nothing is saved. */
    public function generate(Request $request, ProblemWriter $writer)
    {
        $data = $request->validate([
            'language' => ['required', Rule::in(Languages::available())],
            'generator' => 'required|string|max:20000',
            'count' => 'required|integer|min:1|max:50',
        ], ['generator.required' => 'Write the code that makes the tests.']);

        return response()->json(['inputs' => $writer->generate($data['language'], $data['generator'], (int) $data['count'])]);
    }

    public function destroy(Problem $problem)
    {
        // Deleting it would also delete what people did
        if (! $this->canDelete($problem)) {
            return back()->with('error', 'This problem is in use, so it cannot be deleted.');
        }
        $problem->delete();

        return to_route('problems.index')->with('success', 'Problem deleted.');
    }

    private function canDelete(Problem $problem): bool
    {
        return $problem->isOwn() && $problem->draft()->doesntExist() && $problem->submissions()->doesntExist()
            && DB::table('group_event_problem')->where('problem_id', $problem->id)->doesntExist()
            && DB::table('training_week_problem')->where('problem_id', $problem->id)->doesntExist();
    }

    private function form(?Problem $problem)
    {
        $judge = $problem->judge ?? [];
        $details = $problem->details ?? [];

        return Inertia::render('staff/problems/Edit', [
            'problem' => $problem ? [
                ...$problem->only(['problem_handle', 'title', 'type', 'difficulty', 'website']),
                'own' => $problem->isOwn(),
                'canDelete' => $this->canDelete($problem),
                'statement' => $problem->isOwn() ? $problem->statement : '',
                'tags' => $problem->tags()->pluck('name'),
                'explanation' => $judge['explanation'] ?? '',
                'language' => $details['language'] ?? $judge['language'] ?? 'python',
                'solution' => $judge['solution'] ?? '',
                'starter' => $details['starter'] ?? '',
                'code' => $details['code'] ?? '',
                'schema' => $details['schema'] ?? '',
                'ordered' => $details['ordered'] ?? false,
                'compare' => $details['compare'] ?? 'lines',
                'time_limit' => $problem->timelimit === '' ? '' : (string) (float) $problem->timelimit,
                'memory_limit' => $problem->memorylimit === '' ? '' : (string) (int) $problem->memorylimit,
                'samples' => $problem->sampleTests(),
                'hidden' => $problem->hiddenTests(),
                'options' => array_map(
                    fn ($text) => ['text' => $text, 'correct' => in_array($text, $judge['answers'] ?? [], true)],
                    $details['options'] ?? [],
                ),
            ] : null,
            'languages' => Languages::available(),
            'allTags' => Tag::inUse()->orderBy('name')->pluck('name'),
        ]);
    }
}
