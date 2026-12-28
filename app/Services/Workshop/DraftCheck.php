<?php

namespace App\Services\Workshop;

use App\Jobs\CheckDraft;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\ProblemTest;
use App\Services\Arena\CheckerFailed;
use App\Services\Arena\CompileError;
use App\Services\Arena\Judge;
use App\Services\Arena\Sandbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Proves a problem of the workshop before anybody sees it: makes its tests, checks that they follow the statement, gets the
 * right answers, and sees that each solution does what its author says. It works in small steps, and each is a job of its own,
 * so solutions that people send in the meantime do not wait for all of it.
 *
 * What it finds is in the report of the draft: the step, the tests, one row for each solution, and why it stopped.
 */
class DraftCheck
{
    public const MOST_TESTS = 100;

    /** Fewer say little about a solution. */
    public const LEAST_TESTS = 10;

    /** All inputs and answers together. The judge has them in memory. */
    private const MAX_BYTES = 24 * 1024 * 1024;

    private const MOST_STRESS = 300;

    private const STRESS_PART = 40;

    /** Tests that are made or validated in one step. */
    private const PART = 10;

    /** For the programs of the author that are not judged. */
    private const LIMITS = ['seconds' => 20, 'mb' => 512];

    /** The time limit is at least this many times what the slowest right solution takes. */
    private const ROOM = 2;

    /** A slow solution takes at least this many times the limit, or a faster computer would let it pass. */
    private const TOO_SLOW = 1.5;

    /** Milliseconds for all the tests, out of the time that the judge gives to one answer. */
    private const MOST_TOTAL = 40000;

    public function __construct(private Judge $judge) {}

    /** @return list<string> The lines of a script. "[1..5]" in a line makes five of it. */
    public static function expand(string $script, int $most = self::MOST_TESTS): array
    {
        $lines = [];
        $waiting = array_values(array_filter(array_map('trim', preg_split('/\R/', $script)), fn ($line) => $line !== '' && $line[0] !== '#'));
        while ($waiting !== [] && count($lines) <= $most) {
            $line = array_shift($waiting);
            if (preg_match('/\[(\d{1,6})\.\.(\d{1,6})\]/', $line, $match, PREG_OFFSET_CAPTURE)) {
                [[$range, $at], [$from], [$to]] = $match;
                $more = [];
                for ($n = (int) $from; $n <= (int) $to && count($more) <= $most; $n++) {
                    $more[] = substr_replace($line, (string) $n, $at, strlen($range));
                }
                $waiting = [...$more, ...$waiting];
            } else {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /** Every file of tests ends its lines the same way, without spaces that nobody sees. */
    public static function clean(string $text): string
    {
        return rtrim(preg_replace('/[ \t]+$/m', '', str_replace(["\r\n", "\r"], "\n", $text)), "\n")."\n";
    }

    public function start(ProblemDraft $draft): void
    {
        $written = [...array_map(fn ($test) => ['sample', $test['input']], $draft->samples), ...array_map(fn ($test) => ['manual', $test['input']], $draft->manual)];
        $lines = self::expand($draft->script);
        $report = ['step' => 'tests', 'samples' => count($draft->samples), 'lines' => $lines, 'tests' => [], 'solutions' => [], 'stress' => null,
            'limit' => null, 'error' => null, 'passed' => false, 'hash' => $draft->contentHash(), 'at' => now()->toIso8601String()];

        DB::transaction(function () use ($draft, $written, &$report) {
            $this->newTests($draft)->delete();
            $draft->forceFill(['check_id' => (string) Str::uuid(), 'report' => $report])->save();
            try {
                foreach ($written as [$from, $input]) {
                    $this->keep($draft, $report, self::clean($input), $from);
                }
            } catch (CheckStopped $e) {
                $this->stop($report, $e);
                $draft->check_id = null;
            }
            $draft->report = $report;
            $draft->save();
        });
        if ($draft->check_id !== null) {
            CheckDraft::dispatch($draft->id, $draft->check_id);
        }
    }

    /** One part of the work. Changes the report, and says whether there is more to do. */
    public function step(ProblemDraft $draft): bool
    {
        $report = $draft->report;
        // In the new way, not in that of the last check. This is not saved: publish() reads the problem again
        $draft->problem->judge = array_diff_key($draft->problem->judge ?? [], ['compare' => 0]);
        try {
            $report['step'] = match ($report['step']) {
                'tests' => $this->generate($draft, $report),
                'validate' => $this->validate($draft, $report),
                'answers' => $this->answer($draft, $report),
                'checker' => $this->tryChecker($draft),
                'solutions' => $this->solve($draft, $report),
                'stress' => $this->stress($draft, $report),
                'finish' => $this->finish($draft, $report),
            };
        } catch (CheckStopped $e) {
            $this->stop($report, $e);
        }
        $report['at'] = now()->toIso8601String();
        $draft->report = $report;

        return $report['error'] === null && $report['step'] !== 'done';
    }

    private function stop(array &$report, CheckStopped $e): void
    {
        $report['error'] = ['message' => $e->getMessage(), 'values' => (object) $e->values, 'detail' => mb_substr(mb_scrub($e->detail), 0, 3000)];
    }

    /** Makes the next tests of the script, each twice. */
    private function generate(ProblemDraft $draft, array &$report): string
    {
        $made = count(array_filter($report['tests'], fn ($test) => $test['from'] === 'script'));
        if (count($report['tests']) + count($report['lines']) - $made > self::MOST_TESTS) {
            throw new CheckStopped('There are more than {n} tests.', ['n' => self::MOST_TESTS]);
        }
        $lines = array_slice($report['lines'], $made, self::PART);
        foreach ($this->fromScript($draft, $lines) as $i => $input) {
            $this->keep($draft, $report, $input, 'script', $lines[$i]);
        }

        return $made + count($lines) < count($report['lines']) ? 'tests' : 'validate';
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function fromScript(ProblemDraft $draft, array $lines): array
    {
        if ($lines === []) {
            return [];
        }
        $count = count($lines);
        $runs = $this->run($draft, 'generator', [...$lines, ...$lines], function (int $i, array &$run) use ($count) {
            // The second time only says whether it is the same
            $run['hash'] = md5($run['output'] = self::clean($run['output']));
            $run['output'] = $i < $count ? $run['output'] : '';

            return $run['error'] === null;
        });
        foreach ($lines as $i => $line) {
            foreach ([$runs[$i], $runs[$i + $count]] as $run) {
                if ($run['error'] !== null && $run['error'] !== Sandbox::NOT_RUN) {
                    throw new CheckStopped('The generator stops with an error on the line "{line}".', ['line' => $line], $run['error']);
                }
            }
        }
        foreach ($lines as $i => $line) {
            if (trim($runs[$i]['output']) === '') {
                throw new CheckStopped('The generator prints nothing for the line "{line}".', ['line' => $line]);
            }
            if ($runs[$i]['hash'] !== $runs[$i + $count]['hash']) {
                throw new CheckStopped('The generator gives another test each time for the line "{line}". Take the seed of the random numbers from the line.', ['line' => $line]);
            }
        }

        return array_column(array_slice($runs, 0, $count), 'output');
    }

    private function keep(ProblemDraft $draft, array &$report, string $input, string $from, ?string $line = null): void
    {
        $number = count($report['tests']) + 1;
        $same = array_search($hash = md5($input), array_column($report['tests'], 'hash'), true);
        if ($same !== false) {
            throw new CheckStopped('Test {n} is the same as test {m}.', ['n' => $number, 'm' => $same + 1], $line ?? '');
        }
        $report['tests'][] = ['from' => $from, 'line' => $line, 'hash' => $hash, 'in' => strlen($input), 'out' => 0];
        $this->mustFit($report);
        $draft->problem->hasMany(ProblemTest::class)->create(['is_new' => true, 'position' => $number - 1, 'input' => $input]);
    }

    private function mustFit(array $report): void
    {
        if (array_sum(array_column($report['tests'], 'in')) + array_sum(array_column($report['tests'], 'out')) > self::MAX_BYTES) {
            throw new CheckStopped('All the tests together are bigger than {n} MB. Make fewer big ones.', ['n' => self::MAX_BYTES / 1024 / 1024]);
        }
    }

    private function validate(ProblemDraft $draft, array &$report): string
    {
        $done = $report['validated'] ?? 0;
        $inputs = $this->newTests($draft)->orderBy('position')->skip($done)->take(self::PART)->pluck('input')->all();
        foreach ($this->refusals($draft, $inputs) as $i => $refusal) {
            if ($refusal !== null) {
                throw new CheckStopped('The validator refuses test {n}.', ['n' => $done + $i + 1], $refusal);
            }
        }
        $report['validated'] = $done += count($inputs);
        if ($done < count($report['tests'])) {
            return 'validate';
        }

        // One that says OK to everything is worth nothing
        $broken = $this->broken($this->newTests($draft)->where('position', 0)->value('input'));
        foreach ($this->refusals($draft, array_values($broken)) as $i => $refusal) {
            if ($refusal === null) {
                throw new CheckStopped('The validator says OK to an input that is broken on purpose. It must refuse what the statement does not allow.',
                    detail: array_keys($broken)[$i].":\n".array_values($broken)[$i]);
            }
        }

        return 'answers';
    }

    /** @return array<string, string> The first sample with a mistake in it, by what is wrong */
    private function broken(string $sample): array
    {
        $broken = ['An empty input' => "\n", 'A strange line at the end' => "{$sample}\x01\n"];
        if (preg_match('/^[-+.\d\s]+$/', $sample)) {
            $broken['A letter in place of a number'] = preg_replace('/\S+/', 'x', $sample, 1);
            $broken['A number that is far too big'] = preg_replace('/\S+/', str_repeat('9', 30), $sample, 1);
        }

        return $broken;
    }

    /** @return list<?string> What the validator says against each input, or null */
    private function refusals(ProblemDraft $draft, array $inputs): array
    {
        return array_map(fn ($run) => match (true) {
            $run['error'] !== null => $run['error'],
            trim($run['output']) === 'OK' => null,
            default => trim($run['output']) ?: 'It did not print OK.',
        }, $this->run($draft, 'validator', $inputs));
    }

    /** The main solution gives the right answers. */
    private function answer(ProblemDraft $draft, array &$report): string
    {
        $main = $this->main($draft);
        $tests = $this->newTests($draft)->orderBy('position')->get(['id', 'input']);
        $cells = [];
        $see = function (int $i, array &$run) use ($tests, &$report, &$cells) {
            $output = self::clean($run['output']);
            $run['output'] = '';
            $cells[$i] = ['is' => 'ok', 'ms' => $run['ms'], 'mb' => $run['mb']];
            if ($run['error'] !== null || trim($output) === '') {
                $cells[$i]['is'] = $this->verdict($run + ['passed' => false]);
                $cells[$i]['says'] = $run['error'] ?? 'It printed nothing.';

                return false;
            }
            $report['tests'][$i]['out'] = strlen($output);
            ProblemTest::whereKey($tests[$i]->id)->update(['output' => $output]);

            return true;
        };
        $limits = $draft->problem->limits($main['language']);
        $this->guard(fn () => $this->judge->run($main['language'], $main['code'], $tests->pluck('input')->all(), '', $limits, $see), $main);

        $bad = collect($cells)->search(fn ($cell) => $cell['is'] !== 'ok');
        if ($bad !== false || count($cells) < count($tests)) {
            // When it hangs there is no result at all for the last one
            throw new CheckStopped('The main solution does not finish test {n}.', ['n' => $bad === false ? count($cells) + 1 : $bad + 1], $cells[$bad]['says'] ?? Sandbox::OUT_OF_TIME);
        }
        $this->mustFit($report);
        $report['solutions'][] = ['name' => $main['name'], 'kind' => 'main', 'language' => $main['language'], 'cells' => array_values($cells), 'good' => true, 'says' => null];

        return ($draft->programs['checker'] ?? null) ? 'checker' : 'solutions';
    }

    /** The checker must take the right answers, and refuse nonsense without falling over it. */
    private function tryChecker(ProblemDraft $draft): string
    {
        $tests = $this->newTests($draft)->orderByRaw('LENGTH(input)')->take(5)->get(['input', 'output']);
        $answers = $tests->flatMap(fn (ProblemTest $test) => array_map(fn ($given) => $test->only(['input', 'output']) + ['given' => $given],
            [$test->output, '', 'x', $test->output."x\n", ltrim(substr($test->output, 0, intdiv(strlen($test->output), 2)).' x')]))->values()->all();
        foreach ($this->ask($draft, $answers) as $i => $refusal) {
            $right = $i % 5 === 0;
            if ($right !== ($refusal === null)) {
                throw new CheckStopped($right ? 'The checker refuses the answer of the main solution.' : 'The checker says OK to an answer that is nonsense.',
                    detail: "{$answers[$i]['input']}---\n{$answers[$i]['given']}".($refusal === null ? '' : "\n---\n{$refusal}"));
            }
        }

        return 'solutions';
    }

    /** The next one of the other solutions, on all the tests. */
    private function solve(ProblemDraft $draft, array &$report): string
    {
        $others = array_values(array_filter($draft->solutions, fn ($solution) => $solution['kind'] !== 'main'));
        $solution = $others[count($report['solutions']) - 1] ?? null;
        if ($solution === null) {
            return $draft->stress === '' ? 'finish' : 'stress';
        }
        ['name' => $name, 'kind' => $kind, 'language' => $language, 'code' => $code] = $solution;
        $row = ['name' => $name, 'kind' => $kind, 'language' => $language, 'cells' => [], 'good' => false, 'says' => null];

        $limits = $draft->problem->limits($language);
        $allowed = $limits['seconds'] * 1000;
        if ($kind === 'slow') {
            $limits['seconds'] *= self::TOO_SLOW;
        }
        $tests = $this->newTests($draft)->orderBy('position')->toBase()->get(['input', 'output'])->map(fn ($test) => (array) $test)->all();
        try {
            $runs = $this->judge->test($draft->problem, $language, $code, $tests, $kind === 'wrong' ? count($tests) : 0, $draft->programs['checker'] ?? null, $limits);
        } catch (CompileError $e) {
            $report['solutions'][] = ['says' => 'It does not compile.', 'detail' => mb_substr($e->getMessage(), 0, 2000)] + $row;

            return 'solutions';
        } catch (CheckerFailed $e) {
            throw new CheckStopped('The checker stops with an error on an answer of "{name}".', ['name' => $name], $e->getMessage());
        }
        $row['cells'] = array_map(fn ($run) => ['is' => $this->verdict($run), 'ms' => $run['ms'], 'mb' => $run['mb']]
            + ($run['passed'] || $run['error'] === null || $run['error'] === Sandbox::NOT_RUN ? [] : ['says' => $run['error']]), $runs);

        $seen = array_count_values(array_column($row['cells'], 'is'));
        $tooMuch = ($seen['time'] ?? 0) + ($seen['memory'] ?? 0);
        $mistakes = ($seen['wrong'] ?? 0) + ($seen['error'] ?? 0);
        $row['good'] = match ($kind) {
            'right' => $tooMuch + $mistakes === 0,
            'slow' => $mistakes === 0 && $tooMuch > 0,
            'wrong' => $tooMuch + $mistakes > 0,
        };
        $row['says'] = $row['good'] ? null : match (true) {
            $kind === 'right' => 'It must pass every test.',
            $kind === 'wrong' => 'It passes every test. Add a test that catches its mistake.',
            $mistakes > 0 => 'It must be right, and only too slow.',
            max(array_column($row['cells'], 'ms')) > $allowed => 'It is only a little too slow. Make the biggest tests bigger, or the time limit shorter.',
            default => 'It is not too slow for these tests. Make them bigger.',
        };
        $report['solutions'][] = $row;

        return 'solutions';
    }

    private function verdict(array $run): string
    {
        return match (true) {
            $run['passed'] => 'ok',
            $run['error'] === null => 'wrong',
            $run['error'] === Sandbox::OUT_OF_TIME => 'time',
            $run['error'] === Sandbox::OUT_OF_MEMORY => 'memory',
            $run['error'] === Sandbox::NOT_RUN => 'skipped',
            default => 'error',
        };
    }

    /** Many small tests that nobody chose, where two right solutions must agree. */
    private function stress(ProblemDraft $draft, array &$report): string
    {
        $lines = self::expand($draft->stress, self::MOST_STRESS);
        if (count($lines) > self::MOST_STRESS) {
            throw new CheckStopped('There are more than {n} small tests.', ['n' => self::MOST_STRESS]);
        }
        // In parts, so that the solutions of a contest do not wait long for the judge
        $done = $report['stress']['count'] ?? 0;
        $inputs = array_values($this->fromScript($draft, array_slice($lines, $done, self::STRESS_PART)));
        foreach ($this->refusals($draft, $inputs) as $i => $refusal) {
            if ($refusal !== null) {
                throw new CheckStopped('The validator refuses one of the small tests.', detail: "{$refusal}\n---\n{$inputs[$i]}");
            }
        }

        $main = $this->main($draft);
        $right = $this->guard(fn () => $this->judge->run($main['language'], $main['code'], $inputs, '', $draft->problem->limits($main['language'])), $main);
        $tests = [];
        foreach ($right as $i => $run) {
            if ($run['error'] !== null) {
                $report['stress'] = ['count' => $done + $i, 'input' => mb_substr($inputs[$i], 0, 5000)];
                throw new CheckStopped('The main solution does not finish one of the small tests.', detail: "{$run['error']}\n---\n{$inputs[$i]}");
            }
            $tests[] = ['input' => $inputs[$i], 'output' => $run['output']];
        }

        foreach ($draft->solutions as $solution) {
            if (! in_array($solution['kind'], ['right', 'slow'], true)) {
                continue;
            }
            try {
                $runs = $this->guard(fn () => $this->judge->test($draft->problem, $solution['language'], $solution['code'], $tests, 0, $draft->programs['checker'] ?? null), $solution);
            } catch (CheckerFailed $e) {
                throw new CheckStopped('The checker stops with an error on an answer of "{name}".', ['name' => $solution['name']], $e->getMessage());
            }
            foreach ($runs as $i => $run) {
                if (! $run['passed']) {
                    $report['stress'] = ['count' => $done + $i, 'input' => mb_substr($inputs[$i], 0, 5000)];
                    throw new CheckStopped('"{a}" and "{b}" give different answers for a small test, so one of them is wrong.', ['a' => $main['name'], 'b' => $solution['name']],
                        "{$inputs[$i]}---\n{$main['name']}: {$tests[$i]['output']}---\n{$solution['name']}: ".($run['error'] ?? $run['output']));
                }
            }
        }
        $report['stress'] = ['count' => $done + count($inputs)];

        return $report['stress']['count'] < count($lines) ? 'stress' : 'finish';
    }

    private function finish(ProblemDraft $draft, array &$report): string
    {
        $bad = array_filter($report['solutions'], fn ($row) => ! $row['good']);
        $slowest = null;
        foreach (array_filter($report['solutions'], fn ($row) => in_array($row['kind'], ['main', 'right'], true) && $row['good']) as $row) {
            $allowed = $draft->problem->limits($row['language'])['seconds'] * 1000;
            $most = max(array_column($row['cells'], 'ms'));
            if ($slowest === null || $most / $allowed > $slowest['ms'] / $slowest['allowed']) {
                $slowest = ['name' => $row['name'], 'ms' => $most, 'allowed' => $allowed];
            }
            if (array_sum(array_column($row['cells'], 'ms')) > self::MOST_TOTAL) {
                throw new CheckStopped('"{name}" needs too long for all the tests together. Make fewer big ones.', ['name' => $row['name']]);
            }
        }
        $report['limit'] = $slowest;
        if ($bad !== []) {
            throw new CheckStopped('Not every solution does what you say about it. Look at the table.');
        }
        if ($slowest['allowed'] < $slowest['ms'] * self::ROOM) {
            throw new CheckStopped('The time limit is too short: "{name}" needs more than half of it. Make the limit longer or the tests smaller.', ['name' => $slowest['name']]);
        }
        if ($report['hash'] !== $draft->contentHash()) {
            throw new CheckStopped('The problem changed during the check. Start it again.');
        }

        $this->publish($draft, $report);
        $draft->passed_hash = $report['hash'];
        $report['passed'] = true;

        return 'done';
    }

    /** From now on answers are judged on the new tests. */
    private function publish(ProblemDraft $draft, array $report): void
    {
        DB::transaction(function () use ($draft, $report) {
            /** @var Problem $problem */
            $problem = $draft->problem()->lockForUpdate()->first();
            $samples = $this->newTests($draft)->where('position', '<', $report['samples'])->orderBy('position')->get();
            $problem->tests()->delete();
            $this->newTests($draft)->where('position', '<', $report['samples'])->delete();
            $hidden = $this->newTests($draft)->update(['is_new' => false]);

            $judge = array_diff_key($problem->judge ?? [], ['tests' => 0, 'checker' => 0, 'compare' => 0]);
            $problem->update([
                'testcases' => json_encode($samples->map->only(['input', 'output']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'judge' => ['stored' => $hidden, 'compare' => $problem->details['compare'] ?? 'lines'] + array_filter(['checker' => $draft->programs['checker'] ?? null]) + $judge,
            ]);
            $draft->setRelation('problem', $problem);
        });
    }

    private function newTests(ProblemDraft $draft)
    {
        return ProblemTest::where('problem_id', $draft->problem_id)->where('is_new', true);
    }

    private function main(ProblemDraft $draft): array
    {
        return collect($draft->solutions)->firstWhere('kind', 'main') ?? throw new CheckStopped('Write the main solution first.');
    }

    /** Runs the generator or the validator. */
    private function run(ProblemDraft $draft, string $program, array $inputs, ?callable $see = null): array
    {
        $names = ['generator' => 'The generator does not compile.', 'validator' => 'The validator does not compile.'];
        ['language' => $language, 'code' => $code] = $draft->programs[$program] ?? throw new CheckStopped($names[$program]);
        try {
            return $this->judge->run($language, $code, $inputs, limits: self::LIMITS, see: $see);
        } catch (CompileError $e) {
            throw new CheckStopped($names[$program], detail: $e->getMessage());
        }
    }

    private function ask(ProblemDraft $draft, array $answers): array
    {
        try {
            return $this->judge->check($draft->programs['checker'], $answers);
        } catch (CompileError $e) {
            throw new CheckStopped('The checker does not compile.', detail: $e->getMessage());
        } catch (CheckerFailed $e) {
            throw new CheckStopped('The checker stops with an error on an answer that is nonsense. It must refuse such answers.',
                detail: "{$e->getMessage()}\n---\n{$answers[$e->answer]['given']}");
        }
    }

    /** Runs a solution that has to compile. */
    private function guard(callable $run, array $solution): array
    {
        try {
            return $run();
        } catch (CompileError $e) {
            throw new CheckStopped('The solution "{name}" does not compile.', ['name' => $solution['name']], $e->getMessage());
        }
    }
}
