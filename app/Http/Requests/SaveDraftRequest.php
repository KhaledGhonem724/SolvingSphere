<?php

namespace App\Http\Requests;

use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Services\Arena\Languages;
use App\Services\Workshop\DraftCheck;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A problem of the workshop. It is saved while it is not finished, so little is required here: the check says what is missing. */
class SaveDraftRequest extends FormRequest
{
    public function rules(): array
    {
        $language = Rule::in(Languages::available());
        $code = 'string|max:60000';

        return [
            'title' => 'required|string|max:150',
            'statement' => 'nullable|string|max:20000',
            'difficulty' => ['nullable', Rule::in(Problem::DIFFICULTIES)],
            'tags' => 'array|max:10',
            'tags.*' => 'string|max:50',
            'explanation' => 'nullable|string|max:10000',
            'time_limit' => 'required|numeric|min:0.5|max:10',
            'memory_limit' => 'required|integer|min:64|max:512',
            'compare' => ['required', Rule::in(['lines', 'numbers', 'checker'])],

            'samples' => 'present|array|max:5',
            'samples.*.input' => 'required|string|max:10000',
            'manual' => 'present|array|max:50',
            'manual.*.input' => 'required|string|max:260000',
            'script' => ['nullable', 'string', 'max:5000', $this->fewer(DraftCheck::MOST_TESTS)],
            'stress' => ['nullable', 'string', 'max:200', 'not_regex:/\R/', $this->fewer(300)],

            'programs' => 'required|array:generator,validator,checker',
            'programs.*' => 'nullable|array:language,code',
            'programs.*.language' => ['required_with:programs.*.code', $language],
            'programs.*.code' => "nullable|{$code}",

            'solutions' => ['present', 'array', 'max:20', function (string $name, array $solutions, Closure $fail) {
                if (count(array_filter($solutions, fn ($solution) => ($solution['kind'] ?? null) === 'main')) > 1) {
                    $fail('Only one solution is the main one.');
                }
            }],
            'solutions.*.name' => 'required|string|max:60|distinct',
            'solutions.*.kind' => ['required', Rule::in(ProblemDraft::KINDS)],
            'solutions.*.language' => ['required', $language],
            'solutions.*.code' => "required|{$code}",
        ];
    }

    private function fewer(int $most): Closure
    {
        return function (string $name, ?string $script, Closure $fail) use ($most) {
            if (count(DraftCheck::expand((string) $script, $most)) > $most) {
                $fail('Too many tests.');
            }
        };
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Write a title.',
            'samples.max' => 'Too many tests.',
            'manual.max' => 'Too many tests.',
            'samples.*.input.required' => 'Write the input of this test, or remove it.',
            'manual.*.input.required' => 'Write the input of this test, or remove it.',
            'solutions.*.name.required' => 'Give this solution a name.',
            'solutions.*.name.distinct' => 'Two solutions have the same name.',
            'solutions.*.code.required' => 'Write this solution, or remove it.',
        ];
    }

    /** @return array<string, mixed> The columns of the draft */
    public function draft(): array
    {
        $tests = fn (array $list) => array_map(fn ($test) => ['input' => DraftCheck::clean($test['input'])], array_values($list));
        $programs = array_map(fn ($program) => trim($program['code'] ?? '') === '' ? null : ['language' => $program['language'], 'code' => $program['code']],
            $this->validated('programs') + ['generator' => null, 'validator' => null, 'checker' => null]);
        // The main one first, as in the table of the check
        $solutions = collect($this->validated('solutions'))->map(fn ($one) => ['name' => $one['name'], 'kind' => $one['kind'], 'language' => $one['language'], 'code' => $one['code']])
            ->sortBy(fn ($one) => $one['kind'] === 'main' ? 0 : 1)->values()->all();

        return [
            'samples' => $tests($this->validated('samples')), 'manual' => $tests($this->validated('manual')),
            'script' => (string) $this->validated('script'), 'stress' => (string) $this->validated('stress'),
            'programs' => ['generator' => $programs['generator'], 'validator' => $programs['validator'],
                'checker' => $this->validated('compare') === 'checker' ? $programs['checker'] : null],
            'solutions' => $solutions,
        ];
    }
}
