<?php

namespace App\Services;

use App\Models\Problem;
use App\Models\Tag;
use App\Services\Arena\Judge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves a problem written by the staff. The right outputs always come from running the
 * right solution, so a problem that cannot be solved is never saved.
 */
class ProblemWriter
{
    public function __construct(private Judge $judge) {}

    /** @param array<string, mixed> $data What StoreProblemRequest lets through */
    public function save(Problem $problem, array $data): Problem
    {
        // The programs may need two full runs
        set_time_limit(2 * config('services.arena_sandbox.timeout') + 30);

        $problem->fill(['difficulty' => $data['difficulty'] ?? null]);

        // A problem from another site keeps its own text. Only its tests can change.
        if (! $problem->exists || $problem->isOwn()) {
            $problem->fill(['title' => trim($data['title']), 'statement' => $data['statement'] ?? '']);
        }
        if (! $problem->exists) {
            $problem->fill([
                'problem_handle' => $this->handle(trim($data['title'])),
                'website' => $problem->website ?? Problem::OWN_SITE,
                'link' => $problem->link ?? '', 'timelimit' => '', 'memorylimit' => '', 'notes' => '',
                'type' => $data['type'],
            ]);
        }

        $problem->fill(match ($problem->type) {
            'choice' => $this->choice($data),
            'output' => $this->output($data),
            default => $this->tests($problem, $data),
        });
        $problem->judge = ['explanation' => $data['explanation'] ?? ''] + $problem->judge;

        DB::transaction(function () use ($problem, $data) {
            $problem->save();
            $problem->tags()->sync(array_unique(array_map(fn ($name) => Tag::named($name)->id, $data['tags'] ?? [])));
        });

        return $problem;
    }

    private function choice(array $data): array
    {
        foreach ($data['options'] as &$option) {
            $option['text'] = trim($option['text']);
        }
        unset($option);
        $right = array_column(array_filter($data['options'], fn ($option) => $option['correct']), 'text');
        if ($right === []) {
            throw ValidationException::withMessages(['options' => 'Mark at least one right answer.']);
        }

        return [
            'testcases' => '[]',
            'details' => ['options' => array_column($data['options'], 'text'), 'several' => count($right) > 1],
            'judge' => ['answers' => $right],
        ];
    }

    private function output(array $data): array
    {
        [$run] = $this->judge->run($data['language'], $data['code'], ['']);
        if ($run['error'] !== null) {
            $this->refuse('code', 'This code stopped with an error.', $run['error']);
        }
        if (trim($run['output']) === '') {
            $this->refuse('code', 'This code prints nothing.');
        }

        return [
            'testcases' => '[]',
            'details' => ['language' => $data['language'], 'code' => $data['code']],
            'judge' => ['answer' => $run['output']],
        ];
    }

    /** For the types that run what the user writes. */
    private function tests(Problem $problem, array $data): array
    {
        $language = $problem->type === 'sql' ? 'sql' : $data['language'];
        $details = match ($problem->type) {
            'sql' => ['schema' => $data['schema'], 'ordered' => (bool) ($data['ordered'] ?? false)],
            'fix' => ['language' => $language, 'starter' => $data['starter']],
            default => [],
        };
        $problem->details = $details;

        $tests = [...$data['samples'], ...($data['hidden'] ?? [])];
        $inputs = array_map(fn ($test) => (string) $test['input'], $tests);
        $runs = $this->judge->run($language, $data['solution'], $inputs, $details['schema'] ?? '');

        foreach ($tests as $i => &$test) {
            $field = $i < count($data['samples']) ? "samples.{$i}" : 'hidden.'.($i - count($data['samples']));
            if ($runs[$i]['error'] !== null) {
                $this->refuse($field, 'The right solution stops with an error on this test.', $runs[$i]['error']);
            }
            if (($test['output'] ?? '') === '') {
                $test['output'] = $runs[$i]['output'];
            } elseif (! $this->judge->matches($problem, $runs[$i]['output'], $test['output'])) {
                $this->refuse($field, 'The right solution gives another output for this test.', $runs[$i]['output']);
            }
            $test = ['input' => $inputs[$i], 'output' => $test['output']];
        }
        unset($test);

        if ($problem->type === 'fix') {
            $broken = $this->judge->run($language, $data['starter'], $inputs);
            $caught = array_filter($broken, fn ($run, $i) => $run['error'] !== null || ! $this->judge->matches($problem, $run['output'], $tests[$i]['output']), ARRAY_FILTER_USE_BOTH);
            if ($caught === []) {
                $this->refuse('starter', 'This code passes every test, so there is nothing to fix. Add a test that it fails.');
            }
        }

        return [
            'testcases' => json_encode(array_slice($tests, 0, count($data['samples'])), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'judge' => [
                'tests' => array_slice($tests, count($data['samples'])),
                'solution' => $data['solution'],
                'language' => $language,
            ],
        ];
    }

    /** @return never The detail is what the program said, so it is not translated */
    private function refuse(string $field, string $message, string $detail = '')
    {
        throw ValidationException::withMessages([$field => $message] + ($detail === '' ? [] : ['detail' => mb_substr($detail, 0, 1000)]));
    }

    private function handle(string $title): string
    {
        $base = mb_substr(Str::slug($title), 0, 80) ?: 'problem';
        // "create" is a page
        for ($handle = $base, $n = 2; $handle === 'create' || Problem::where('problem_handle', $handle)->exists(); $n++) {
            $handle = "{$base}-{$n}";
        }

        return $handle;
    }
}
