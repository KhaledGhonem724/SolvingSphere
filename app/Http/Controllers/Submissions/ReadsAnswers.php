<?php

namespace App\Http\Controllers\Submissions;

use App\Jobs\RunSamples;
use App\Models\Problem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** What the form of a problem sends: code, or the picked options of a quiz. */
trait ReadsAnswers
{
    /** @return array{code: string, language: string} */
    private function answer(Request $request, Problem $problem): array
    {
        return $problem->type === 'choice' ? $this->chosen($request, $problem) : $this->code($request, $problem);
    }

    /** @return array{code: string, language: string} */
    private function code(Request $request, Problem $problem): array
    {
        return $request->validate([
            'code' => 'required|string|max:65000',
            'language' => ['required', Rule::in($problem->languages())],
        ], ['language.in' => 'This problem cannot be solved in this language.']);
    }

    /** The picked options, one on each line, so the submission still makes sense after the problem changes. */
    private function chosen(Request $request, Problem $problem): array
    {
        $options = $problem->details['options'];
        $picked = $request->validate([
            'answers' => 'required|array|max:'.count($options),
            'answers.*' => 'integer|distinct|min:0|max:'.(count($options) - 1),
        ], ['answers.required' => 'Choose an answer.'])['answers'];
        sort($picked);

        return ['code' => implode("\n", array_map(fn ($i) => $options[$i], $picked)), 'language' => 'text'];
    }

    /** Runs the code on the samples, which is not a try. The page asks for the result with the name it gets here. */
    private function runSamples(Request $request, Problem $problem): JsonResponse
    {
        abort_unless($problem->canBeJudged() && ! $problem->isQuiz(), 422);
        $data = $this->code($request, $problem);
        $run = (string) Str::uuid();
        RunSamples::dispatch($this->runKey($run), $problem, $data['language'], $data['code']);

        return response()->json(['run' => $run]);
    }

    private function sampleRun(string $run): JsonResponse
    {
        return response()->json(Cache::get($this->runKey($run), ['status' => 'waiting']));
    }

    /** Nobody finds the run of somebody else. */
    private function runKey(string $run): string
    {
        return 'sample-run:'.Auth::user()->user_handle.":{$run}";
    }
}
