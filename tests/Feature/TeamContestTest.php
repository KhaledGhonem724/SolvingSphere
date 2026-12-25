<?php

use App\Jobs\JudgeSubmission;
use App\Jobs\RunSamples;
use App\Models\ContestQuestion;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use App\Services\Arena\Judge;
use App\Services\ContestBoard;
use App\Services\TeamRatings;
use Illuminate\Support\Facades\Queue;

/*
| One contest of three hours on four problems, played by three teams, with a freeze for the last hour. The places and
| penalties that are expected here were counted by hand, by the rules of the ICPC: minutes, and 20 for each wrong try
| before a solution. The tests travel through it.
*/

beforeEach(function () {
    $this->start = now()->startOfMinute()->addDay();
    $names = ['coach', 'a1', 'a2', 'a3', 'a4', 'b1', 'b2', 'b3', 'c1', 'c2', 'c3', 'alone', 'stranger'];
    $this->people = collect($names)->mapWithKeys(fn ($handle) => [$handle => User::factory()->create(['user_handle' => $handle, 'name' => $handle])]);
    $this->group = Group::create(['name' => 'Club', 'membership' => 'apply', 'owner_id' => 'coach']);
    foreach (array_diff($names, ['stranger']) as $handle) {
        $this->group->people()->attach($handle, ['role' => $handle === 'coach' ? 'admin' : 'member', 'status' => 'active']);
    }
    $this->teams = collect(['Ants' => ['a1', 'a2', 'a3', 'a4'], 'Bees' => ['b1', 'b2', 'b3'], 'Cats' => ['c1', 'c2', 'c3']])->map(function ($people, $name) {
        $team = $this->group->teams()->create(['name' => $name, 'captain_id' => $people[0]]);
        foreach ($people as $place => $handle) {
            $team->people()->attach($handle, ['status' => 'active', 'is_reserve' => $place === 3]);
        }

        return $team;
    });
    $tests = json_encode([['input' => '1', 'output' => '1']]);
    $this->problems = Problem::factory()->count(4)->sequence(fn ($sequence) => ['problem_handle' => "problem-{$sequence->index}"])->create(['testcases' => $tests]);
    $this->event = $this->group->events()->create([
        'type' => 'contest', 'title' => 'Cup', 'user_id' => 'coach', 'for_teams' => true, 'freeze_minutes' => 60,
        'starts_at' => $this->start, 'ends_at' => $this->start->copy()->addHours(3),
    ]);
    $this->event->problems()->sync($this->problems->mapWithKeys(fn ($problem, $place) => [$problem->id => ['position' => $place]]));
    $this->url = $this->event->url();

    $this->as = fn (string $handle) => $this->actingAs($this->people[$handle]);
    $this->enter = fn () => $this->teams->each(fn ($team) => $this->event->entries()->create(['team_id' => $team->id, 'name' => $team->name])
        ->setPlayers($team->members()->wherePivot('is_reserve', false)->pluck('users.user_handle')->all()));
    $this->at = fn (int $minute) => $this->travelTo($this->start->copy()->addMinutes($minute));
    $this->send = fn (string $handle, int $problem, bool $right, int $minute, string $says = 'Wrong answer') => Submission::factory()->create([
        'owner_id' => $handle, 'problem_id' => $this->problems[$problem]->id, 'status' => 'done', 'result' => $right ? 'succeeded' : 'failed',
        'oj_response' => $right ? 'Passed all the tests' : $says, 'created_at' => $this->start->copy()->addMinutes($minute),
    ]);
    $this->play = function () {
        foreach ([
            // Ants: A at 10, B at 50 after two wrong tries of two players, C wrong once, then right in the freeze
            ['a1', 0, true, 10], ['a2', 1, false, 20], ['a1', 1, false, 30], ['a3', 1, true, 50], ['a2', 2, false, 100], ['a2', 2, true, 150],
            // Bees: A at 5, first of all. B at 60. D right in the freeze after a wrong try in it
            ['b1', 0, true, 5], ['b2', 1, true, 60], ['b3', 3, false, 130], ['b3', 3, true, 170],
            // Cats: A at 40. A try that did not compile costs nothing, and one after the solution neither. B wrong in the freeze
            ['c1', 0, false, 15, Submission::NOT_COMPILED], ['c1', 0, true, 40], ['c2', 0, false, 45], ['c3', 1, false, 125],
            // Not in a team here, too early and too late: none of it counts
            ['alone', 3, true, 20], ['a4', 3, true, 20], ['c1', 1, true, -5], ['c1', 2, true, 181],
        ] as $try) {
            ($this->send)(...$try);
        }
    };
    $this->short = fn (array $rows) => array_map(fn ($row) => [$row['rank'], $row['name'], $row['solved'], $row['penalty'],
        implode(' ', array_map(fn ($cell) => match ($cell['state']) {
            'none' => '.',
            'solved' => $cell['minutes'].($cell['wrong'] ? "+{$cell['wrong']}" : '').($cell['first'] ? '!' : ''),
            'tried' => "-{$cell['wrong']}",
            'pending' => "?{$cell['wrong']}/{$cell['hidden']}",
        }, $row['cells']))], $rows);
});

test('the scoreboard is what was counted by hand, before the freeze and after it', function () {
    ($this->enter)();
    ($this->play)();
    $board = app(ContestBoard::class);
    $final = [
        // 5 + 60 + (170 + 20) = 255
        [1, 'Bees', 3, 255, '5! 60 . 170+1!'],
        // 10 + (50 + 40) + (150 + 20) = 270
        [2, 'Ants', 3, 270, '10 50+2! 150+1! .'],
        [3, 'Cats', 1, 40, '40 -1 . .'],
    ];

    ($this->at)(119);
    expect(($this->short)($board->rows($this->event)))->toBe($final); // Only the test knows the future: nothing is frozen yet

    ($this->at)(175);
    ContestBoard::forget($this->event->id);
    expect(($this->short)($board->rows($this->event)))->toBe([
        [1, 'Bees', 2, 65, '5! 60 . ?0/2'],
        [2, 'Ants', 2, 100, '10 50+2! ?1/1 .'],
        [3, 'Cats', 1, 40, '40 ?0/1 . .'],
    ])->and(($this->short)($board->rows($this->event, real: true)))->toBe($final);

    // It stays so after the end, until the results are shown
    ($this->at)(300);
    ContestBoard::forget($this->event->id);
    expect($board->rows($this->event)[0]['solved'])->toBe(2);
    ($this->as)('a1')->post("{$this->url}/reveal")->assertForbidden();
    ($this->as)('coach')->post("{$this->url}/reveal")->assertRedirect("{$this->url}/scoreboard");
    expect(($this->short)($board->rows($this->event->refresh())))->toBe($final);
});

test('the steps of the reveal lead from the public scoreboard to the real one', function () {
    ($this->enter)();
    ($this->play)();
    ($this->at)(200);
    $board = app(ContestBoard::class);
    $rows = $board->rows($this->event);
    $names = [];
    foreach ($board->reveal($this->event) as $step) {
        $from = array_search($step['key'], array_column($rows, 'key'), true);
        [$row] = array_splice($rows, $from, 1);
        expect($row['cells'][$step['problem']]['state'])->toBe('pending');
        $row['cells'][$step['problem']] = $step['cell'];
        array_splice($rows, $step['to'], 0, [['solved' => $step['solved'], 'penalty' => $step['penalty']] + $row]);
        $names[] = $row['name'].' '.$step['cell']['state'].' '.($step['to'] + 1);
    }

    // The Ants go up to the first place, and the Bees take it back
    expect($names)->toBe(['Cats tried 3', 'Ants solved 1', 'Bees solved 1']);
    $plain = fn (array $list) => array_map(fn ($row) => array_diff_key($row, ['rank' => 0]), $list);
    expect($plain($rows))->toEqual($plain($board->rows($this->event, real: true)));
});

test('before the start captains enter their teams, and after it only coaches', function () {
    [$ants, $bees] = [$this->teams['Ants'], $this->teams['Bees']];
    ($this->as)('a2')->put("{$this->url}/entry", ['team_id' => $ants->id])->assertForbidden();
    ($this->as)('a1')->put("{$this->url}/entry", ['team_id' => $bees->id])->assertForbidden();
    $this->put("{$this->url}/entry", ['team_id' => $ants->id, 'players' => ['a1', 'b1']])->assertSessionHasErrors('players');
    $this->put("{$this->url}/entry", ['team_id' => $ants->id, 'players' => ['a1', 'a2', 'a3', 'a4']])->assertSessionHasErrors('players');

    // The reserve plays only when it is chosen
    $this->put("{$this->url}/entry", ['team_id' => $ants->id])->assertSessionHasNoErrors();
    expect($this->event->entries()->sole()->players->modelKeys())->toBe(['a1', 'a2', 'a3']);
    $this->put("{$this->url}/entry", ['team_id' => $ants->id, 'players' => ['a1', 'a4']])->assertSessionHasNoErrors();
    expect($this->event->entries()->sole()->players->modelKeys())->toBe(['a1', 'a4']);
    $this->get($this->url)->assertInertia(fn ($page) => $page->component('contests/Show')->where('contest.plays', true)->has('contest.problems', 0)->has('choices', 1));

    ($this->at)(10);
    $this->put("{$this->url}/entry", ['team_id' => $ants->id, 'players' => ['a1', 'a2']])->assertSessionHasErrors('team_id');
    ($this->as)('coach')->put("{$this->url}/entry", ['team_id' => $bees->id])->assertSessionHasNoErrors();
    ($this->as)('b1')->delete("{$this->url}/entry/{$this->event->entries()->latest('id')->first()->id}")->assertStatus(422);

    // Somebody who changed teams plays for one of them only
    $bees->people()->attach('a4', ['status' => 'active', 'is_reserve' => true]);
    ($this->as)('coach')->put("{$this->url}/entry", ['team_id' => $bees->id, 'players' => ['b1', 'a4']])->assertSessionHasErrors('players');
    expect($this->event->entries()->latest('id')->first()->players->modelKeys())->toBe(['b1', 'b2', 'b3']);
});

test('the results of a contest stay when a team changes or goes', function () {
    ($this->enter)();
    ($this->play)();
    ($this->at)(200);
    $this->teams['Bees']->update(['name' => 'Wasps']);
    $this->teams['Ants']->delete();
    $this->event->update(['revealed_at' => now()]);

    expect(array_column(app(ContestBoard::class)->rows($this->event), 'name'))->toBe(['Bees', 'Ants', 'Cats']);
});

test('nobody learns a hidden result in another place', function () {
    ($this->enter)();
    ($this->play)();
    $hidden = Submission::where('owner_id', 'b3')->where('result', 'succeeded')->sole();
    ($this->at)(200);

    ($this->as)('a1')->get("/submissions/{$hidden->id}")->assertNotFound();
    $ids = fn () => collect($this->get('/submissions')->viewData('page')['props']['submissions']['data'])->pluck('owner.user_handle')->all();
    // My own team is not hidden from me: a2 solved in the freeze
    expect($ids())->toContain('a2', 'b1')->not->toContain('b3');
    $this->get("/groups/{$this->group->id}?tab=ranking")->assertInertia(fn ($page) => $page->where('ranking', fn ($rows) => collect($rows)->firstWhere('user_handle', 'b3')['total'] === 0));
    $this->get("{$this->url}/scoreboard?real=1")->assertInertia(fn ($page) => $page->where('real', false)->where('rows.0.solved', 2)->where('contest.me.solved', 3));
    $this->get("{$this->url}/screen")->assertInertia(fn ($page) => $page->has('steps', 0)->where('rows.0.solved', 2));

    // A coach asks for it, and the screen for the hall starts with what everybody sees
    ($this->as)('coach')->get("/submissions/{$hidden->id}")->assertOk();
    $this->get("{$this->url}/scoreboard")->assertInertia(fn ($page) => $page->where('real', false)->where('rows.0.solved', 2));
    $this->get("{$this->url}/scoreboard?real=1")->assertInertia(fn ($page) => $page->where('real', true)->where('rows.0.solved', 3));
    $this->get("{$this->url}/screen")->assertInertia(fn ($page) => $page->has('steps', 3)->where('rows.0.solved', 2));

    // A coach who forgets does not hide them for ever
    $this->travel(4)->days();
    ($this->as)('a1')->get("/submissions/{$hidden->id}")->assertOk();
});

test('a team reads its own code during the contest, and nobody else does but coaches', function () {
    ($this->enter)();
    $mine = ($this->send)('a2', 0, true, 10);
    ($this->at)(20);
    $locked = fn (string $handle) => ($this->as)($handle)->get("/submissions/{$mine->id}")->viewData('page')['props']['locked'];
    expect(array_map($locked, ['a2', 'a1', 'b1', 'a4', 'coach']))->toBe([false, false, true, true, false]);

    $page = "{$this->url}/problems/{$this->problems[0]->problem_handle}";
    ($this->as)('a1')->get($page)->assertInertia(fn ($page) => $page->component('contests/Problem')->has('tries', 1)->where('tries.0.by', 'a2')->where('last', null)
        ->where('contest.me.cells.0.state', 'solved')->where('contest.me.rank', 1)->missing('problem.judge'));
    ($this->as)('b1')->get($page)->assertInertia(fn ($page) => $page->has('tries', 0));
    $this->get("{$this->url}/submissions")->assertInertia(fn ($page) => $page->has('submissions.data', 0));
    ($this->as)('coach')->get("{$this->url}/submissions")->assertInertia(fn ($page) => $page->has('submissions.data', 1)->where('submissions.data.0.minutes', 10));
});

test('a contest is played from its own pages', function () {
    Queue::fake();
    ($this->enter)();
    $handle = $this->problems[1]->problem_handle;
    ($this->as)('a1')->get("{$this->url}/problems/{$handle}")->assertRedirect($this->url);
    ($this->as)('stranger')->get("{$this->url}/problems/{$handle}")->assertNotFound();

    ($this->at)(30);
    $code = ['code' => 'print(1)', 'language' => 'python'];
    ($this->as)('a1')->post("/problems/{$handle}/submissions/create", $code + ['contest' => $this->event->id])->assertRedirect("{$this->url}/problems/{$handle}");
    $this->post("/problems/{$handle}/submissions/create", $code)->assertRedirect("/problems/{$handle}");
    Queue::assertPushed(JudgeSubmission::class, 2);

    // Trying the samples sends nothing
    $run = $this->postJson("/problems/{$handle}/run", $code)->assertOk()->json('run');
    $this->getJson("/problems/{$handle}/run/{$run}")->assertExactJson(['status' => 'waiting']);
    expect(Submission::count())->toBe(2);
    $judge = $this->mock(Judge::class);
    $judge->shouldReceive('run')->andReturn([['output' => "1\n", 'error' => null, 'ms' => 3, 'mb' => 9]]);
    $judge->shouldReceive('matches')->andReturn(true);
    Queue::pushed(RunSamples::class)->sole()->handle($judge);
    $this->getJson("/problems/{$handle}/run/{$run}")->assertJsonPath('runs.0.passed', true);
    ($this->as)('a2')->getJson("/problems/{$handle}/run/{$run}")->assertExactJson(['status' => 'waiting']);

    ($this->at)(181);
    ($this->as)('a1')->get("{$this->url}/problems/{$handle}")->assertRedirect("/problems/{$handle}");
    $this->post("/problems/{$handle}/submissions/create", $code + ['contest' => $this->event->id])->assertRedirect("/problems/{$handle}");
});

test('questions go to the coaches, and answers to one team or to everybody', function () {
    ($this->enter)();
    $ask = fn (string $handle, array $more = []) => ($this->as)($handle)->post("{$this->url}/questions", $more + ['question' => "From {$handle}", 'problem' => 1]);
    $ask('a1')->assertSessionHasErrors('question');
    ($this->at)(20);
    $ask('alone')->assertForbidden();
    $ask('a1', ['problem' => 9])->assertSessionHasErrors('problem');
    $ask('a1')->assertSessionHasNoErrors();
    $question = ContestQuestion::sole();
    expect($question->problem_id)->toBe($this->problems[1]->id);

    $seen = fn (string $handle) => count(($this->as)($handle)->get("{$this->url}/questions")->viewData('page')['props']['questions']);
    expect(array_map($seen, ['a1', 'a2', 'b1', 'coach']))->toBe([1, 1, 0, 1]);
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('contest.waiting', 1));

    ($this->as)('a1')->patch("{$this->url}/questions/{$question->id}", ['answer' => 'Me', 'is_public' => true])->assertForbidden();
    ($this->as)('coach')->patch("{$this->url}/questions/{$question->id}", ['answer' => 'Yes', 'is_public' => false])->assertSessionHasNoErrors();
    expect($seen('b1'))->toBe(0)->and($this->people['a2']->notifications()->sole()->type)->toBe('contest_answer')
        ->and($this->people['b1']->notifications()->count())->toBe(0);
    ($this->as)('coach')->patch("{$this->url}/questions/{$question->id}", ['answer' => 'Yes', 'is_public' => true]);
    ($this->as)('b1')->get("{$this->url}/questions")->assertInertia(fn ($page) => $page->has('questions', 1)->where('questions.0.by', null)->where('questions.0.answer', 'Yes')
        ->where('contest.answered_at', fn ($at) => $at !== null));

    ($this->as)('b1')->post("{$this->url}/announcements", ['answer' => 'x'])->assertForbidden();
    ($this->as)('coach')->post("{$this->url}/announcements", ['answer' => 'Pizza'])->assertSessionHasNoErrors();
    expect($seen('c1'))->toBe(2);

    foreach (range(1, 5) as $n) {
        $ask($n % 2 ? 'c1' : 'c2')->assertSessionHasNoErrors();
    }
    $ask('c3')->assertSessionHasErrors('question');
});

test('teams get points when the results are shown', function () {
    ($this->enter)();
    ($this->play)();
    $rows = fn () => collect(($this->as)('a1')->get("/groups/{$this->group->id}?tab=teams")->viewData('page')['props']['teams']['teams']);
    ($this->at)(200);
    expect($rows()->pluck('contests')->unique()->all())->toBe([0]);

    ($this->as)('coach')->post("{$this->url}/reveal");
    // Equal before it, so two wins give half of the most, and a win and a defeat nothing
    expect($rows()->map(fn ($row) => [$row['rank'], $row['name'], $row['rating']])->all())->toBe([[1, 'Bees', 1550], [2, 'Ants', 1500], [3, 'Cats', 1450]]);

    // A new end hides and counts again
    ($this->as)('coach')->put($this->url, ['title' => 'Cup', 'starts_at' => $this->start->toIso8601String(), 'ends_at' => $this->start->copy()->addMinutes(160)->toIso8601String(),
        'freeze_minutes' => 0, 'problems' => $this->problems->pluck('problem_handle')->all()])->assertSessionHasNoErrors();
    expect($rows()->first()['name'])->toBe('Ants');
});

test('to win against a stronger team gives more', function () {
    $ratings = app(TeamRatings::class);
    $new = $ratings->after([1 => 1700, 2 => 1500], [1 => 2, 2 => 1]);
    // Expected of the weaker: 1 / (1 + 10^(200/400)) = 0.2403, so it wins 100 × 0.7597
    expect(round($new[2], 1))->toBe(1576.0)->and(round($new[1], 1))->toBe(1624.0)
        ->and($ratings->after([], [1 => 1, 2 => 1]))->toEqual([1 => 1500, 2 => 1500])
        ->and($ratings->after([], [1 => 1]))->toEqual([1 => 1500]);
});

test('the form keeps teams and the freeze', function () {
    $data = ['type' => 'contest', 'title' => 'New', 'starts_at' => now()->addHour()->toIso8601String(), 'ends_at' => now()->addHours(2)->toIso8601String(),
        'problems' => [$this->problems[0]->problem_handle], 'for_teams' => true, 'freeze_minutes' => 20];
    ($this->as)('coach')->post("/groups/{$this->group->id}/events", ['freeze_minutes' => 60] + $data)->assertSessionHasErrors('freeze_minutes');
    $this->post("/groups/{$this->group->id}/events", $data)->assertSessionHasNoErrors();
    $event = GroupEvent::latest('id')->first();
    expect($event->for_teams)->toBeTrue()->and($event->freezesAt()->equalTo($event->ends_at->copy()->subMinutes(20)))->toBeTrue();

    // With teams in it, it stays a contest of teams
    $event->entries()->create(['team_id' => $this->teams['Ants']->id, 'name' => 'Ants']);
    $this->put($event->url(), ['for_teams' => false] + $data)->assertSessionHasNoErrors();
    expect($event->refresh()->for_teams)->toBeTrue();
    $this->get("{$event->url()}/edit")->assertInertia(fn ($page) => $page->where('event.hasTeams', true)->where('event.freeze_minutes', 20));

    // Assignments have neither, and none of these pages
    $this->post("/groups/{$this->group->id}/events", ['type' => 'assignment'] + $data)->assertSessionHasNoErrors();
    $assignment = GroupEvent::latest('id')->first();
    expect($assignment->for_teams)->toBeFalse()->and($assignment->freeze_minutes)->toBe(0);
    $this->get("{$assignment->url()}/scoreboard")->assertNotFound();
});

test('the last contest of a training counts for the whole team', function () {
    ($this->enter)();
    $training = $this->group->trainings()->create(['level' => 1, 'title' => 'L', 'status' => 'open', 'final_event_id' => $this->event->id]);
    $training->enrolled()->attach(['a1', 'a2', 'c1']);
    ($this->send)('a1', 0, false, 10);
    ($this->at)(20);
    ($this->as)('coach')->get("/groups/{$this->group->id}/manage/trainings/{$training->id}")
        ->assertInertia(fn ($page) => $page->where('students', fn ($rows) => collect($rows)->pluck('final', 'user_handle')->all() === ['a1' => true, 'a2' => true, 'c1' => false]));
});
