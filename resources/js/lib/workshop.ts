export type ProgramName = 'generator' | 'validator' | 'checker';
export type Program = { language: string; code: string };
export type Kind = 'main' | 'right' | 'slow' | 'wrong';
export type Solution = { name: string; kind: Kind; language: string; code: string };
export type DraftState = 'checking' | 'ready' | 'checked' | 'draft';
export type Verdict = 'ok' | 'wrong' | 'time' | 'memory' | 'error' | 'skipped';

export interface Report {
    step: 'tests' | 'validate' | 'answers' | 'checker' | 'solutions' | 'stress' | 'finish' | 'done';
    /** How many of the tests are samples */
    samples: number;
    /** What the script makes */
    lines: string[];
    tests: Array<{ from: 'sample' | 'manual' | 'script'; line: string | null; in: number; out: number }>;
    solutions: Array<{
        name: string;
        kind: Kind;
        language: string;
        cells: Array<{ is: Verdict; ms: number | null; mb: number | null; says?: string }>;
        good: boolean;
        says: string | null;
        detail?: string;
    }>;
    stress: { count: number; input?: string } | null;
    /** The slowest right solution */
    limit: { name: string; ms: number; allowed: number } | null;
    error: { message: string; values: Record<string, string | number>; detail: string } | null;
    passed: boolean;
    /** The problem changed since */
    old: boolean;
}

export const STATES: Record<DraftState, { label: string; color: string }> = {
    draft: { label: 'Being written', color: 'bg-muted text-muted-foreground' },
    checking: { label: 'Being checked', color: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-200' },
    checked: { label: 'The check passed', color: 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200' },
    ready: { label: 'Ready', color: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-200' },
};

export const KINDS: Record<Kind, { label: string; about: string }> = {
    main: { label: 'The main one', about: 'Its output is the right answer of every test.' },
    right: { label: 'Right, in another way', about: 'It must agree with the main one on every test.' },
    slow: { label: 'Right but too slow', about: 'It must run out of time, or the tests are too small.' },
    wrong: { label: 'Wrong on purpose', about: 'A mistake that people will make. At least one test must catch it.' },
};

/** What a good problem has, in the order in which one writes it, and the tab where it is. */
export const NEEDS: Array<{ key: string; tab: 'problem' | 'tests' | 'solutions'; text: string }> = [
    { key: 'statement', tab: 'problem', text: 'A statement' },
    { key: 'difficulty', tab: 'problem', text: 'A difficulty' },
    { key: 'samples', tab: 'tests', text: 'At least one sample' },
    { key: 'validator', tab: 'tests', text: 'A validator, which refuses tests that break the statement' },
    { key: 'checker', tab: 'tests', text: 'A checker, because there are many right answers' },
    { key: 'generator', tab: 'tests', text: 'A generator, which makes the tests of the script' },
    { key: 'tests', tab: 'tests', text: 'At least {n} hidden tests' },
    { key: 'stress', tab: 'tests', text: 'Small random tests, to compare the right solutions on' },
    { key: 'main', tab: 'solutions', text: 'The main solution' },
    { key: 'second', tab: 'solutions', text: 'A second solution that is right, also if it is slow' },
    { key: 'wrong', tab: 'solutions', text: 'A wrong solution that the tests catch' },
];

/** A start for each program, for a problem that reads n and then n numbers. */
export const EXAMPLES: Record<ProgramName, Record<string, string>> = {
    generator: {
        python: `import random

# It reads one line of the script, such as: random 3 10
kind, seed, size = input().split()
random.seed(int(seed))  # the same line always gives the same test
n = int(size)

if kind == 'equal':
    a = [7] * n
elif kind == 'biggest':
    a = [10**9 - random.randint(0, 5) for _ in range(n)]
else:
    a = [random.randint(1, 10) for _ in range(n)]

print(n)
print(*a)
`,
        cpp: `#include <bits/stdc++.h>
using namespace std;

int main() {
    // It reads one line of the script, such as: random 3 10
    string kind;
    long long seed, n;
    cin >> kind >> seed >> n;
    mt19937_64 random(seed);  // the same line always gives the same test
    auto between = [&](long long low, long long high) { return low + (long long)(random() % (unsigned long long)(high - low + 1)); };

    cout << n << "\\n";
    for (int i = 0; i < n; i++) {
        long long x = kind == "equal" ? 7 : kind == "biggest" ? between(999999995, 1000000000) : between(1, 10);
        cout << x << (i + 1 < n ? " " : "\\n");
    }
}
`,
    },
    validator: {
        python: `import re, sys

def need(ok, why):
    if not ok:
        print(why)
        sys.exit()

def whole(text, low, high):
    good = re.fullmatch(r'0|-?[1-9][0-9]{0,18}', text) and low <= int(text) <= high
    need(good, f'"{text[:20]}" is not a number from {low} to {high}')
    return int(text)

lines = sys.stdin.read().split('\\n')
need(len(lines) == 3 and lines[2] == '', 'There must be 2 lines')
n = whole(lines[0], 1, 200000)
a = lines[1].split(' ')
need(len(a) == n, f'There must be {n} numbers in the second line')
for x in a:
    whole(x, 1, 10**9)

print('OK')
`,
        cpp: `#include <bits/stdc++.h>
using namespace std;

void need(bool ok, string why) {
    if (!ok) {
        cout << why << endl;
        exit(0);
    }
}

long long whole(const string& text, long long low, long long high) {
    bool good = !text.empty() && text.size() <= 18 && text.find_first_not_of("0123456789") == string::npos && (text == "0" || text[0] != '0');
    need(good && stoll(text) >= low && stoll(text) <= high, "'" + text.substr(0, 20) + "' is not a number from " + to_string(low) + " to " + to_string(high));
    return stoll(text);
}

int main() {
    vector<string> lines;
    for (string line; getline(cin, line);) lines.push_back(line);
    need(lines.size() == 2, "There must be 2 lines");
    long long n = whole(lines[0], 1, 200000);

    vector<string> a;
    stringstream second(lines[1]);
    for (string x; getline(second, x, ' ');) a.push_back(x);
    need((long long)a.size() == n, "There must be n numbers in the second line");
    for (auto& x : a) whole(x, 1, 1000000000);

    cout << "OK" << endl;
}
`,
    },
    checker: {
        python: `import sys

# The first line says how many lines the input, the right answer and the given answer have
lines = sys.stdin.read().split('\\n')
a, b, c = map(int, lines[0].split())
data, right, given = lines[1:1 + a], lines[1 + a:1 + a + b], lines[1 + a + b:1 + a + b + c]

def refuse(why):
    print(why)
    sys.exit()

# Here: print any number of the list. Never trust what is in "given"
if len(given) != 1:
    refuse('There must be one line')
if given[0] not in data[1].split():
    refuse('This number is not in the list')
print('OK')
`,
        cpp: `#include <bits/stdc++.h>
using namespace std;

vector<string> read(int count) {
    vector<string> lines(count);
    for (auto& line : lines) getline(cin, line);
    return lines;
}

int main() {
    // The first line says how many lines the input, the right answer and the given answer have
    int a, b, c;
    cin >> a >> b >> c;
    cin.ignore();
    auto data = read(a), right = read(b), given = read(c);

    // Here: print any number of the list. Never trust what is in "given"
    if (given.size() != 1) {
        cout << "There must be one line" << endl;
        return 0;
    }
    stringstream list(data[1]);
    for (string x; list >> x;) {
        if (x == given[0]) {
            cout << "OK" << endl;
            return 0;
        }
    }
    cout << "This number is not in the list" << endl;
}
`,
    },
};

export const SCRIPT_EXAMPLE = `random [1..5] 10
random [6..9] 1000
equal 1 200000
biggest 2 200000`;
