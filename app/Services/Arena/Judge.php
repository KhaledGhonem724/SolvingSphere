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

    public function __construct(private PythonSandbox $python, private JavaScriptSandbox $javascript, private Scorer $scorer) {}

    /**
     * @param  list<string>  $inputs
     * @param  array{seconds: float, mb: int}  $limits  See Problem::limits()
     * @return list<array{output: string, error: ?string, ms: ?int, mb: ?int}>
     */
    public function run(string $language, string $code, array $inputs, string $schema = '', array $limits = ['seconds' => 10, 'mb' => 256]): array
    {
        $limits = [$limits['seconds'], $limits['mb']];

        return match ($language) {
            'python' => $this->python->run($code, $inputs, ...$limits),
            'javascript' => $this->javascript->run($code, $inputs, ...$limits),
            // Encoded twice: the outer JSON text is also a valid Python string
            'sql' => $this->python->run(sprintf(self::SQL_PROGRAM, json_encode(json_encode([$schema, $code], JSON_THROW_ON_ERROR))), $inputs, ...$limits),
        };
    }

    public function matches(Problem $problem, string $output, string $expected): bool
    {
        if ($problem->type !== 'sql') {
            return ($problem->details['compare'] ?? 'lines') === 'numbers'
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
