<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProblemRequest;
use App\Models\Problem;
use App\Models\Tag;
use App\Services\ProblemWriter;
use Illuminate\Support\Facades\DB;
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
        return $this->form($problem);
    }

    public function update(StoreProblemRequest $request, Problem $problem, ProblemWriter $writer)
    {
        $writer->save($problem, $request->validated());

        return to_route('problems.show', $problem)->with('success', 'Problem saved.');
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
        return $problem->isOwn() && $problem->submissions()->doesntExist()
            && DB::table('group_event_problem')->where('problem_id', $problem->id)->doesntExist();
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
                'samples' => $problem->sampleTests(),
                'hidden' => $problem->hiddenTests(),
                'options' => array_map(
                    fn ($text) => ['text' => $text, 'correct' => in_array($text, $judge['answers'] ?? [], true)],
                    $details['options'] ?? [],
                ),
            ] : null,
            'allTags' => Tag::orderBy('name')->pluck('name'),
        ]);
    }
}
