<?php

namespace App\Services;

use App\Models\Problem;
use App\Models\Tag;
use App\Services\Arena\CompileError;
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
    /** All the tests of one problem. They are read again for every answer. */
    private const MAX_BYTES = 4 * 1024 * 1024;

    public function __construct(private Judge $judge) {}

    /**
     * Runs a program that prints one test for each number from 1 to the count, which it reads as its input.
     *
     * @return list<string>
     */
    public function generate(string $language, string $code, int $count): array
    {
        set_time_limit(config('services.arena_sandbox.timeout') + 60);
        $runs = $this->run('generator', $language, $code, array_map(strval(...), range(1, $count)));
        foreach ($runs as $i => $run) {
            if ($run['error'] !== null || trim($run['output']) === '') {
                $this->refuse('generator', $run['error'] === null ? 'This code prints nothing.' : 'This code stopped with an error.', 'Test '.($i + 1).': '.$run['error']);
            }
        }

        return array_column($runs, 'output');
    }

    /** @param array<string, mixed> $data What StoreProblemRequest lets through */
    public function save(Problem $problem, array $data): Problem
    {
        // The programs may need two full runs
        set_time_limit(2 * config('services.arena_sandbox.timeout') + 90);

        $problem->fill(['difficulty' => $data['difficulty'] ?? null]);

        // A problem from another site keeps its own text, and is judged there
        $own = ! $problem->exists || $problem->isOwn();
        if ($own) {
            $problem->fill([
                'title' => trim($data['title']),
                'statement' => $data['statement'] ?? '',
                'timelimit' => isset($data['time_limit']) ? (float) $data['time_limit'].' Sec' : '',
                'memorylimit' => isset($data['memory_limit']) ? (int) $data['memory_limit'].' MB' : '',
            ]);
        }
        if (! $problem->exists) {
            $problem->fill([
                'problem_handle' => self::handle(trim($data['title'])),
                'website' => $problem->website ?? Problem::OWN_SITE,
                'link' => $problem->link ?? '', 'notes' => '',
                'type' => $data['type'],
            ]);
        }

        if ($own) {
            $problem->fill(match ($problem->type) {
                'choice' => $this->choice($data),
                'output' => $this->output($data),
                default => $this->tests($problem, $data),
            });
        }
        $problem->judge = ['explanation' => $data['explanation'] ?? ''] + ($problem->judge ?? []);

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
        [$run] = $this->run('code', $data['language'], $data['code'], ['']);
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
        if ($problem->type !== 'sql' && ($data['compare'] ?? 'lines') === 'numbers') {
            $details['compare'] = 'numbers';
        }
        $problem->details = $details;

        $tests = [...$data['samples'], ...($data['hidden'] ?? [])];
        $inputs = array_map(fn ($test) => (string) $test['input'], $tests);
        $runs = $this->run('solution', $language, $data['solution'], $inputs, $details['schema'] ?? '', $problem->limits($language));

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
            try {
                $broken = $this->judge->run($language, $data['starter'], $inputs, '', $problem->limits($language));
            } catch (CompileError) {
                // That is one more thing to fix
                $broken = [['output' => '', 'error' => 'Does not compile']];
            }
            $caught = array_filter($broken, fn ($run, $i) => $run['error'] !== null || ! $this->judge->matches($problem, $run['output'], $tests[$i]['output']), ARRAY_FILTER_USE_BOTH);
            if ($caught === []) {
                $this->refuse('starter', 'This code passes every test, so there is nothing to fix. Add a test that it fails.');
            }
        }

        if (array_sum(array_map(fn ($test) => strlen($test['input']) + strlen($test['output']), $tests)) > self::MAX_BYTES) {
            $this->refuse('hidden', 'All the tests together are too big. Keep them under 4 MB.');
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

    /** Runs a program of the staff, which is the value of this field. */
    private function run(string $field, string $language, string $code, array $inputs, string $schema = '', ?array $limits = null): array
    {
        try {
            return $this->judge->run($language, $code, $inputs, $schema, $limits ?? ['seconds' => 10, 'mb' => 256]);
        } catch (CompileError $e) {
            $this->refuse($field, 'This code does not compile.', $e->getMessage());
        }
    }

    /** @return never The detail is what the program said, so it is not translated */
    private function refuse(string $field, string $message, string $detail = '')
    {
        throw ValidationException::withMessages([$field => $message] + ($detail === '' ? [] : ['detail' => mb_substr($detail, 0, 1000)]));
    }

    /** A name for the address of its page that no other problem has. */
    public static function handle(string $title): string
    {
        $base = mb_substr(Str::slug($title), 0, 80) ?: 'problem';
        // "create" is a page
        for ($handle = $base, $n = 2; $handle === 'create' || Problem::withoutGlobalScope(Problem::VISIBLE)->where('problem_handle', $handle)->exists(); $n++) {
            $handle = "{$base}-{$n}";
        }

        return $handle;
    }
}
