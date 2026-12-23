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
     * @return list<array{output: string, error: ?string, ms: ?int}>
     */
    public function run(string $language, string $code, array $inputs, string $schema = ''): array
    {
        return match ($language) {
            'python' => $this->python->run($code, $inputs),
            'javascript' => $this->javascript->run($code, $inputs),
            // Encoded twice: the outer JSON text is also a valid Python string
            'sql' => $this->python->run(sprintf(self::SQL_PROGRAM, json_encode(json_encode([$schema, $code], JSON_THROW_ON_ERROR))), $inputs),
        };
    }

    public function matches(Problem $problem, string $output, string $expected): bool
    {
        if ($problem->type !== 'sql') {
            return $this->scorer->matches($output, $expected);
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
}
