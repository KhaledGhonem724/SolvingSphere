# Running a contest

A coach creates it on the community page (Events, New contest): who plays (teams of three, or each on their own), the problems, and how many minutes before the end the scoreboard freezes.

## Before the start

- New problems that nobody saw are written in the [workshop](workshop.md).
- **Use problems that are judged here.** The solutions of problems from other sites are judged by those sites, so their results come late or not at all.
- Captains enter their teams until the start. After it only coaches can add a team or change its players.
- **Start enough queue workers.** They judge the solutions. Nothing is judged without them:

  ```
  php artisan queue:work --sleep=0.3 --tries=2
  ```

  Each worker judges one solution at a time. This is one more process, not an option of the command: start it as many times as you need workers.

## How many workers

Measured on 25 December 2026 on one Windows computer with 12 threads, which also ran the site. A solution takes about 2.2 seconds, nearly all of it to start the sandbox, so the number of tests changes little. A try on the samples costs the same as a solution.

| Workers | Solutions a minute |
| --- | --- |
| 1 | 24 |
| 2 | 43 |
| 4 | 67 |
| 6 | 78 |

With 150 people in 50 teams, 4 PHP processes and 2 workers (MySQL), all with an open page that asks for news:

| | 32 solutions a minute | 150 solutions a minute |
| --- | --- | --- |
| Failed requests | 0 | 0 |
| Scoreboard, 95% of the requests | 0.4 s | 2.0 s |
| Wait for a result, half of them | 4 s | over 25 s, and growing |

So 2 workers are enough for a usual contest of 50 teams, and 4 for its last minutes. More than one worker for each 3 threads makes the pages slower and judges little more.

## Freeze and results

- After the freeze nobody sees new results of others: not on the scoreboard, the list of solutions, the page of the problem or the ranking of the community. Everybody still sees their own.
- The projector page never shows a hidden result by itself, also when a coach opens it. After the end a coach shows them there one by one, with the space bar or the button, and then to everybody.
- Without that, everybody sees them three days after the end.

## Points of the teams

Every team starts with 1500. When the results are final, each team is compared with each other team of the contest, as in chess: to be placed above a stronger team gives more. The most that one contest can change is 100 points.
