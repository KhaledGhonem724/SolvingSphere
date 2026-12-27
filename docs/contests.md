# Running a contest

A contest belongs to a community or to the whole site. Both have the same pages: problems, scoreboard, solutions, questions and the projector view.

| | Of a community | Of the whole site |
| --- | --- | --- |
| Made by | its coaches, on the community page (Events, New contest) | staff with the authority `manage_contests`, on `/contests` |
| Who sees it | who may read the community | everybody. Visitors without an account see no names and no scoreboard |
| Who plays | members, or teams of the community | who registers |
| Which solutions count | what players send while it runs, also from the page of the problem | only what is sent in this contest |

The form asks who plays (teams of three, or each on their own), the problems, and how many minutes before the end the scoreboard freezes.

## Registration for a contest of the whole site

- People register until the contest ends. The minutes count from the start for everybody, and what somebody sent before registering does not count.
- In a contest of teams there are two ways: the captain of a team of a community enters it, or somebody makes a team for this contest only and sends its link or code to two more people. Such a team needs no community.
- Nobody plays for two sides of one contest.
- Before the start people leave, and captains change who plays. After it only the staff takes somebody out.
- Such a contest takes only problems that are judged here, because a solution on another site belongs to no contest.
- While it runs, nobody on the site reads the code of others for its problems, and there are no AI hints for them.
- Its results do not change the points that teams have in their communities.

## A championship

Teams of the communities play a qualifier, and the best of them meet in the final. The staff makes it on `/contests` (New championship): one form writes both contests, and its page at `/championships/…` shows the standings of each community.

- **The qualifier is one contest for everybody**: the same problems at the same time, so results of different communities can be compared. Each community has its own order, on the page and in the scoreboard.
- Captains enter their teams, as in other contests of the site. There are no teams for this contest only, and communities that take people only by invitation cannot take part, because their name would be shown.
- **Who goes to the final:** the first teams of each community (2 when nobody changes it), then the best of all the others for the extra places. A team that solved nothing never goes. Teams with the same number of problems and the same penalty are ordered by their last solution; if that is equal too, both go.
- They enter by themselves when the hidden results are shown to everybody, or half an hour before the final if nobody showed them. After that the places and the qualifier do not change any more.
- **A team that cannot play** gives its place up on the page of the final, and the next one gets it at once. This ends when the final starts.
- Captains may change who plays in the final, but not take somebody who played for another team in the qualifier.
- **The final takes only new problems:** secret ones from the [workshop](workshop.md) whose check passed and that two reviewers approved. Problems can be added after the championship is made. Its page tells the staff what is missing, also when a problem was changed or used elsewhere afterwards.

The choice of the finalists happens when somebody opens a page of the contests, or every five minutes when the schedule runs (`php artisan schedule:work`).

## Before the start

- New problems that nobody saw are written in the [workshop](workshop.md).
- **Use problems that are judged here.** The solutions of problems from other sites are judged by those sites, so their results come late or not at all.
- Captains enter their teams until the start. After it only coaches can add a team or change its players.
- **Start enough queue workers.** They judge the solutions. Nothing is judged without them:

  ```
  php artisan queue:work --sleep=0.3 --tries=2
  ```

  Each worker judges one solution at a time. This is one more process, not an option of the command: start it as many times as you need workers.

## The secret trial

Before a contest a few people play it in secret, to find what is unclear, too hard or too easy. Who runs the contest invites them on its page (Secret trial), until it starts.

- Each tester has a clock of their own, as long as the contest. The contest itself ends every trial that still runs.
- Their solutions are judged in the same way, but they are in a table of their own (`trial_tries`). No list, profile or ranking shows them, and a secret problem stays secret.
- They write a note on each problem and say how hard it is. The author reads that in the workshop. Who runs the contest sees the results, and the text of the notes only for problems that are open to them.
- **Testers cannot play in the contest**, and players cannot become testers. In a contest of a community, where every member plays, what a tester solves does not count. The same holds later for a secret problem in another contest.
- The authors of secret problems are told who can read them. Somebody who started a trial stays on the list.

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

## After the contest

**Explanations and practice** is a page of every contest that is over. It has the explanation of each problem, the main solution when the problem is from the workshop, and what the reader solved in the contest, solved later, or still has to solve. Solutions that are sent now change nothing in the results. Who runs the contest can write an explanation for this contest, which is shown in place of that of the problem. While a problem is in another running contest, its explanation is hidden.

**Similar solutions** is only for those who run the contest, from its start on. It compares accepted solutions of different sides for the same problem and language:

- Names, numbers, texts, spaces and comments do not matter. Code becomes a row of signs, and pieces of 12 signs are compared. The number is the share of the shorter solution that is in the other one, and pairs from 60% on are shown.
- Very short solutions are left out, and so is what many solutions have in common, and code that everybody was given.
- It does not find a copy in another language, or one from outside the contest.
- **It only says where to look.** Easy problems are often solved in the same way. Read both, and speak with the people, before you decide.

A solution can be stopped from counting there, and counted again. Its owner is told. In the qualifier of a championship do this before the hidden results are shown: afterwards the teams of the final are chosen, and a team is taken out on the page of the final.

## Points of the teams

Every team starts with 1500. When the results are final, each team is compared with each other team of the contest, as in chess: to be placed above a stronger team gives more. The most that one contest can change is 100 points.
