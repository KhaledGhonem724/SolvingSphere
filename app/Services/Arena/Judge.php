<?php

namespace App\Services\Arena;

use App\Models\Problem;

/** Runs an answer to a problem in the sandbox of its language and compares what it prints. */
class Judge
{
    /**
     * Runs one query in SQLite, inside the Python sandbox. Prints the column names, then the rows.
     * The tables come from the problem, and the rows from the test.
     */
    private const SQL_PROGRAM = <<<'PY'
    import json, sqlite3, sys
    schema, query = json.loads(%s)
    db = sqlite3.connect(':memory:')
    db.executescript(schema)
    db.executescript(sys.stdin.read())
    db.commit()
    db.execute('PRAGMA query_only = ON')
    def show(value):
        if value is None:
            return 'NULL'
        return f'{value:.10g}' if isinstance(value, float) else str(value)
    rows = db.execute(query)
    if rows.description is None:
        raise ValueError('The query must return rows')
    print(' | '.join(column[0] for column in rows.description))
    for row in rows:
        print(' | '.join(map(show, row)))
    PY;

    public function __construct(private Scorer $scorer) {}

    /**
     * @param  list<string>  $inputs
     * @param  array{seconds: float, mb: int}  $limits  See Problem::limits()
     * @param  ?callable(int, array): bool  $see  See Sandbox::run()
     * @return list<array{output: string, error: ?string, ms: ?int, mb: ?int}>
     *
     * @throws CompileError
     */
    public function run(string $language, string $code, array $inputs, string $schema = '', array $limits = ['seconds' => 10, 'mb' => 256], ?callable $see = null): array
    {
        if ($language === 'sql') {
            // Encoded twice: the outer JSON text is also a valid Python string
            [$language, $code] = ['python', sprintf(self::SQL_PROGRAM, json_encode(json_encode([$schema, $code], JSON_THROW_ON_ERROR)))];
        }

        return Languages::sandbox($language)->run($code, $inputs, $limits['seconds'], $limits['mb'], $see);
    }

    /**
     * Runs an answer on tests and says which it passed. All of the first ones run, and after them it ends with the first that fails.
     *
     * @param  list<array{input: string, output: string}>  $tests
     * @param  int  $first  How many run in any case
     * @param  ?array{language: string, code: string}  $checker  Decides instead of comparing: see check()
     * @param  ?array{seconds: float, mb: int}  $limits  Others than those of the problem
     * @return list<array{passed: bool, output: string, error: ?string, ms: ?int, mb: ?int}> The outputs are cut. The error is
     *                                                                                       Sandbox::NOT_RUN for those after the end.
     *
     * @throws CompileError
     */
    public function test(Problem $problem, string $language, string $code, array $tests, int $first, ?array $checker = null, ?array $limits = null): array
    {
        $good = true;
        $see = function (int $i, array &$run) use ($problem, $tests, $first, $checker, &$good) {
            $run['passed'] = $run['error'] === null && ($checker !== null || $this->matches($problem, $run['output'], $tests[$i]['output']));
            $good = $good && $run['passed'];
            if ($checker === null || ! $run['passed']) {
                $run['output'] = mb_substr($run['output'], 0, 2000);
            }

            return $good || $i + 1 < $first;
        };
        $runs = $this->run($language, $code, array_column($tests, 'input'), $problem->details['schema'] ?? '', $limits ?? $problem->limits($language), $see);
        $runs = array_map(fn ($run) => $run + ['passed' => false], $runs);

        if ($checker !== null) {
            $asked = array_keys(array_filter($runs, fn ($run) => $run['passed']));
            $said = $this->check($checker, array_map(fn ($i) => $tests[$i] + ['given' => $runs[$i]['output']], $asked));
            foreach ($asked as $at => $i) {
                $runs[$i]['passed'] = $said[$at] === null;
                $runs[$i]['output'] = mb_substr($runs[$i]['output'], 0, 2000);
            }
        }

        // With a checker the end is known only now
        $end = null;
        foreach ($runs as $i => $run) {
            if ($end !== null && $i > $end && $i >= $first) {
                $runs[$i] = ['passed' => false, 'output' => '', 'error' => Sandbox::NOT_RUN, 'ms' => null, 'mb' => null];
            }
            $end ??= $run['passed'] ? null : $i;
        }

        return $runs;
    }

    /**
     * Asks the program of the author whether answers are right, for problems with more than one right answer. It reads a line with
     * three numbers: how many lines the input, the right answer and the given answer have. Then come these lines, in this order.
     * It prints OK, or what is wrong.
     *
     * @param  array{language: string, code: string}  $checker
     * @param  list<array{input: string, output: string, given: string}>  $answers
     * @return list<?string> What is wrong with each, or null
     *
     * @throws CheckerFailed When it does not say anything. That is not the fault of who sent the answer.
     */
    public function check(array $checker, array $answers): array
    {
        if ($answers === []) {
            return [];
        }
        $ask = function (array $answer) {
            $parts = array_map(fn ($part) => rtrim(str_replace("\r", '', $answer[$part])), ['input', 'output', 'given']);

            return implode(' ', array_map(fn ($part) => $part === '' ? 0 : substr_count($part, "\n") + 1, $parts))."\n"
                .implode('', array_map(fn ($part) => $part === '' ? '' : "{$part}\n", $parts));
        };
        $runs = $this->run($checker['language'], $checker['code'], array_map($ask, $answers), limits: ['seconds' => 20, 'mb' => 512]);

        return array_map(function (int $i) use ($runs) {
            $says = trim($runs[$i]['output']);
            if ($runs[$i]['error'] !== null || $says === '') {
                throw new CheckerFailed($i, $runs[$i]['error'] ?? 'It printed nothing.');
            }

            return $says === 'OK' ? null : mb_substr($says, 0, 300);
        }, array_keys($runs));
    }

    public function matches(Problem $problem, string $output, string $expected): bool
    {
        if ($problem->type !== 'sql') {
            // A problem of the workshop is judged in the way that its last check proved
            return ($problem->judge['compare'] ?? $problem->details['compare'] ?? 'lines') === 'numbers'
                ? $this->near($output, $expected)
                : $this->scorer->matches($output, $expected);
        }

        // The names of the columns are free, and the order of the rows too unless the problem asks for one
        $rows = function (string $table) use ($problem) {
            $lines = array_slice(preg_split('/\R/', rtrim($table)), 1);
            if (! ($problem->details['ordered'] ?? false)) {
                sort($lines, SORT_STRING);
            }

            return implode("\n", $lines);
        };

        return $this->scorer->matches($rows($output), $rows($expected));
    }

    /** Word by word, where a number may be off by a millionth. */
    private function near(string $output, string $expected): bool
    {
        $words = fn (string $text) => preg_split('/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        [$given, $right] = [$words($output), $words($expected)];
        if (count($given) !== count($right)) {
            return false;
        }

        foreach ($right as $i => $word) {
            $same = is_numeric($word) && is_numeric($given[$i])
                ? abs($given[$i] - $word) <= 1e-6 * max(1, abs($word))
                : $given[$i] === $word;
            if (! $same) {
                return false;
            }
        }

        return true;
    }
}
