# The problem workshop

New problems for contests are written at `/workshop`. Coaches of communities and people with `manage_problems` can write there.

## Who sees a problem

Only its author and the reviewers that the author invites, until a contest with it starts. Nobody else finds it: not in the lists, the search, the address of its page or the form of a contest. This holds for admins of the site too. Coaches of the contest see "A secret problem" in its place.

- The rule is one global scope, `Problem::VISIBLE`. A query that must see secret problems says so with `withoutGlobalScope`.
- Somebody who can read the database can read the problems. Give that access to nobody who plays.
- What the author and the reviewers who opened it solve in a contest with their problem does not count, nor what their team solves. The same holds for testers of a [secret trial](contests.md#the-secret-trial), who can read the problem too.
- When a contest with the problem ends, everybody sees its explanation and its main solution on the page of the contest.

## What a ready problem has

| Part | What it does |
| --- | --- |
| Validator | Reads one input, prints `OK` or what is wrong. It must also refuse inputs that the check breaks on purpose |
| Generator | Reads one line of the script, prints one test. The same line always gives the same test |
| Script | One line for each test. `random [1..5] 10` makes five |
| Tests by hand | The cases that one thinks of |
| Main solution | Its output is the right answer |
| Second right solution | Agrees with the main one, also on up to 300 small random tests |
| Slow and wrong solutions | The tests must stop them |
| Checker | Only when there are many right answers |

A contest of a community takes a problem after its check passes. "Ready" also needs two reviewers who approved it as it is now: any change of the problem asks them again.

Limits: 10 to 100 hidden tests, 24 MB for all of them together.

## The check

`CheckDraft` runs one step at a time in the queue, and each step puts the next one at its end, so solutions that wait are judged in between. A problem with 15 tests of up to 200,000 numbers and 5 solutions took about two minutes before the judge was made faster. One step can keep a worker busy for half a minute: during a contest have at least two workers (see [contests.md](contests.md)).

The tests of a check that did not pass do not replace the last good ones.

## Judging

A solution stops at the first test that it does not pass, as on Codeforces. One program can print up to 5 MB.
