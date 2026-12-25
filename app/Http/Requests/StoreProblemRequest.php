<?php

namespace App\Http\Requests;

use App\Models\Problem;
use App\Services\Arena\Languages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The problem form of the staff. The type is chosen once, and decides which fields count. */
class StoreProblemRequest extends FormRequest
{
    public function rules(): array
    {
        $problem = $this->route('problem');
        $own = ! $problem || $problem->isOwn();
        // A problem from another site keeps its text and limits. It is judged there, so it needs no tests here.
        $type = $own ? $problem->type ?? $this->input('type') : null;
        $only = fn (string ...$types) => in_array($type, $types, true) ? 'required' : 'exclude';

        return [
            'type' => [$problem ? 'exclude' : 'required', Rule::in(Problem::TYPES)],
            'title' => [$own ? 'required' : 'exclude', 'string', 'max:150'],
            // The question of a quiz can be all in its title
            'statement' => [$own ? 'present' : 'exclude', 'nullable', 'string', 'max:20000'],
            'difficulty' => ['nullable', Rule::in(Problem::DIFFICULTIES)],
            'tags' => 'array|max:10',
            'tags.*' => 'string|max:50',
            'explanation' => 'nullable|string|max:5000',

            'time_limit' => [$limited = $only('code', 'fix', 'sql') === 'required' ? 'nullable' : 'exclude', 'numeric', 'min:0.5', 'max:10'],
            'memory_limit' => [$limited, 'integer', 'min:64', 'max:512'],
            'compare' => [$own ? 'nullable' : 'exclude', Rule::in(['lines', 'numbers'])],

            'language' => [$only('code', 'fix', 'output'), Rule::in(Languages::available())],
            'solution' => [$only('code', 'fix', 'sql'), 'string', 'max:20000'],
            'starter' => [$only('fix'), 'string', 'max:20000'],
            'code' => [$only('output'), 'string', 'max:5000'],
            'schema' => [$only('sql'), 'string', 'max:10000'],
            'ordered' => [$type === 'sql' ? 'nullable' : 'exclude', 'boolean'],

            'samples' => [$only('code', 'fix', 'sql'), 'array', 'min:1', 'max:5'],
            'hidden' => [$only('code', 'fix', 'sql') === 'required' ? 'nullable' : 'exclude', 'array', 'max:100'],
            ...$this->testRules('samples', $type),
            ...$this->testRules('hidden', $type),

            'options' => [$only('choice'), 'array', 'min:2', 'max:8'],
            'options.*.text' => [$only('choice'), 'string', 'max:300', 'distinct:strict', 'not_regex:/\R/'],
            'options.*.correct' => [$only('choice'), 'boolean'],
        ];
    }

    private function testRules(string $list, ?string $type): array
    {
        $runs = in_array($type, ['code', 'fix', 'sql'], true) ? [] : ['exclude'];

        return [
            // A program may need no input
            "{$list}.*.input" => [...$runs, 'present', 'nullable', 'string', 'max:260000'],
            "{$list}.*.output" => [...$runs, 'nullable', 'string', 'max:260000'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Write a title.',
            'solution.required' => 'Write the right solution.',
            'starter.required' => 'Write the code to fix.',
            'code.required' => 'Write the code to show.',
            'schema.required' => 'Write the tables.',
            'samples.min' => 'Add at least one sample test.',
            'samples.required' => 'Add at least one sample test.',
            'samples.max' => 'Too many tests.',
            'hidden.max' => 'Too many tests.',
            'options.min' => 'Add at least two options.',
            'options.required' => 'Add at least two options.',
            'options.*.text.required' => 'Write this option.',
            'options.*.text.distinct' => 'This option is in the list twice.',
        ];
    }
}
