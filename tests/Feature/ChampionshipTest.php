<?php

use App\Jobs\JudgeSubmission;
use App\Models\Authority;
use App\Models\Championship;
use App\Models\ContestTeam;
use App\Models\Group;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Services\ChampionshipSeats;
use App\Services\ContestBoard;
use Illuminate\Support\Facades\Queue;

/*
| A championship: a qualifier of two hours on two problems, and a final a week later. Three communities, "Ants" with three
| teams, "Bees" with two and "Cats" with one. The captain of the team A1 is "a1", and so on; each team has one player.
*/

beforeEach(function () {
    Queue::fake([JudgeSubmission::class]);
    $this->start = now()->startOfMinute()->addDay();
    $person = fn (string $handle) => User::factory()->create(['user_handle' => $handle, 'name' => strtoupper($handle)]);
    $this->people = collect(['staff', 'other'])->mapWithKeys(fn ($handle) => [$handle => $person($handle)]);
    $role = Role::create(['name' => 'Contests', 'description' => '']);
    $role->authorities()->attach(Authority::firstOrCreate(['name' => 'manage_contests'], ['description' => '']));
    $this->people['staff']->update(['role_id' => $role->id]);

    $this->groups = $this->teams = [];
    foreach (['Ants' => 3, 'Bees' => 2, 'Cats' => 1] as $name => $count) {
        $group = $this->groups[$name] = Group::create(['name' => $name, 'membership' => 'apply', 'owner_id' => 'other']);
        for ($n = 1; $n <= $count; $n++) {
            $handle = strtolower($name[0]).$n;
            $this->people[$handle] = $person($handle);
            $group->people()->attach($handle, ['role' => 'member', 'status' => 'active']);
            $this->teams[$handle] = $group->teams()->create(['name' => strtoupper($handle), 'captain_id' => $handle]);
            $this->teams[$handle]->people()->attach($handle, ['status' => 'active']);
        }
    }
    $this->problems = Problem::factory()->count(2)->sequence(fn ($sequence) => ['problem_handle' => "problem-{$sequence->index}"])
        ->create(['testcases' => json_encode([['input' => '1', 'output' => '1']])]);

    $this->as = fn (string $handle) => $this->actingAs($this->people[$handle]->refresh());
    $this->at = fn (int $minute) => $this->travelTo($this->start->copy()->addMinutes($minute));
    $this->form = fn (array $changes = []) => array_replace_recursive([
        'title' => 'Cup', 'description' => null, 'places' => 1, 'wildcards' => 1,
        'qualifier' => ['starts_at' => $this->start->toIso8601String(), 'ends_at' => $this->start->copy()->addHours(2)->toIso8601String(), 'freeze_minutes' => 30, 'problems' => ['problem-0', 'problem-1']],
        'final' => ['starts_at' => $this->start->copy()->addDays(7)->toIso8601String(), 'ends_at' => $this->start->copy()->addDays(7)->addHours(3)->toIso8601String(), 'freeze_minutes' => 0, 'problems' => []],
    ], $changes);
    $this->make = function (array $changes = []) {
        ($this->as)('staff')->post('/championships', ($this->form)($changes))->assertSessionHasNoErrors();

        return Championship::latest('id')->first();
    };
    $this->enter = fn (Championship $cup, array $handles) => collect($handles)->each(fn ($handle) => ($this->as)($handle)
        ->put("/contests/{$cup->qualifier->id}/entry", ['team_id' => $this->teams[$handle]->id])->assertSessionHasNoErrors());
    // A right solution in the qualifier, at a minute
    $this->solve = function (Championship $cup, string $handle, int $problem, int $minute) {
        ($this->at)($minute);
        ($this->as)($handle)->post("/problems/problem-{$problem}/submissions/create", ['code' => 'x', 'language' => 'python', 'contest' => $cup->qualifier->id])->assertSessionHasNoErrors();
        Submission::latest('id')->first()->finish(true, 'Passed all the tests', []);
    };
    // A secret problem of the workshop, ready when two people approved it
    $this->secret = function (string $handle, int $approvals = 2) {
        $problem = Problem::factory()->create(['problem_handle' => $handle, 'is_secret' => true, 'statement' => 'Add.', 'difficulty' => 'easy', 'testcases' => json_encode([['input' => '1', 'output' => '1']])]);
        $draft = new ProblemDraft([
            'samples' => [['input' => '1', 'output' => '1']], 'manual' => array_fill(0, 20, '1'), 'stress' => 'small',
            'programs' => ['generator' => 'g', 'validator' => 'v', 'checker' => null],
            'solutions' => [['name' => 'a', 'kind' => 'main'], ['name' => 'b', 'kind' => 'right'], ['name' => 'c', 'kind' => 'wrong']],
        ]);
        $draft->forceFill(['problem_id' => $problem->id, 'author_id' => 'staff'])->save();
        $draft->forceFill(['passed_hash' => $draft->refresh()->contentHash()])->save();
        foreach (['other', 'c1'] as $index => $reviewer) {
            $draft->everyReviewer()->attach($reviewer, ['is_active' => true, 'seen_at' => now(), 'approved_hash' => $index < $approvals ? $draft->reviewHash() : null]);
        }

        return $draft;
    };
    $this->inFinal = fn (Championship $cup) => $cup->final->entries()->orderBy('id')->pluck('seat', 'name')->all();
});

test('the first of each community go to the final, and then the best of the others', function () {
    $row = fn (string $key, int $solved, int $penalty, int $last = 0) => ['key' => $key, 'solved' => $solved, 'penalty' => $penalty,
        'cells' => $solved ? [['state' => 'solved', 'minutes' => $last]] : [['state' => 'tried', 'minutes' => null]]];
    $rows = [$row('a', 5, 100), $row('b', 4, 50), $row('c', 4, 60), $row('d', 3, 10), $row('e', 1, 90), $row('f', 0, 0)];
    $groups = ['a' => 1, 'b' => 1, 'c' => 1, 'd' => 2, 'e' => null, 'f' => 3];
    $pick = ChampionshipSeats::pick(...);

    expect($pick($rows, $groups, 1, 0))->toBe(['a' => 'community', 'd' => 'community'])
        ->and($pick($rows, $groups, 1, 2))->toBe(['a' => 'community', 'b' => 'wildcard', 'c' => 'wildcard', 'd' => 'community'])
        // Who solved nothing never goes, also when there is room. Without a community there is the other way
        ->and($pick($rows, $groups, 5, 5))->toBe(['a' => 'community', 'b' => 'community', 'c' => 'community', 'd' => 'community', 'e' => 'wildcard'])
        // Without "a" the next one comes
        ->and($pick($rows, array_diff_key($groups, ['a' => 0]), 1, 1))->toBe(['b' => 'community', 'c' => 'wildcard', 'd' => 'community'])
        // The earlier last solution is better, and teams that are equal in everything go together
        ->and($pick([$row('x', 1, 30, 30), $row('y', 1, 30, 10)], ['x' => 1, 'y' => 1], 1, 0))->toBe(['y' => 'community'])
        ->and($pick([$row('x', 1, 30, 30), $row('y', 1, 30, 30)], ['x' => 1, 'y' => 1], 1, 0))->toBe(['x' => 'community', 'y' => 'community'])
        ->and($pick([], [], 2, 2))->toBe([]);
});

test('only the staff makes, changes and deletes a championship, and its contests have no form of their own', function () {
    foreach (['a1', 'other'] as $handle) {
        ($this->as)($handle)->get('/championships/create')->assertForbidden();
        $this->post('/championships', ($this->form)())->assertForbidden();
    }
    $cup = ($this->make)();
    $q = $cup->qualifier;
    expect($q->only(['group_id', 'type', 'title', 'for_teams', 'freeze_minutes']))->toBe(['group_id' => null, 'type' => 'contest', 'title' => 'Cup', 'for_teams' => true, 'freeze_minutes' => 30])
        ->and($q->allProblems->pluck('problem_handle')->all())->toBe(['problem-0', 'problem-1'])->and($cup->final->for_teams)->toBeTrue()->and($cup->stage())->toBe('open');

    $this->get('/championships/create')->assertOk()->assertInertia(fn ($page) => $page->component('championships/Form')->where('championship', null));
    $this->get("/championships/{$cup->id}/edit")->assertOk()->assertInertia(fn ($page) => $page->where('championship.places', 1)->where('rounds.qualifier.problems', ['problem-0', 'problem-1']));
    $this->get("/contests/{$q->id}/edit")->assertRedirect("/championships/{$cup->id}/edit");
    $this->delete("/contests/{$q->id}")->assertNotFound();

    foreach ([
        ['final' => ['starts_at' => $this->start->copy()->addMinutes(150)->toIso8601String()]],
        ['qualifier' => ['ends_at' => $this->start->copy()->subHour()->toIso8601String()]],
        ['qualifier' => ['freeze_minutes' => 120]],
        ['places' => 0],
    ] as $index => $wrong) {
        $this->put("/championships/{$cup->id}", ($this->form)($wrong))->assertSessionHasErrors(['final.starts_at', 'qualifier.ends_at', 'qualifier.freeze_minutes', 'places'][$index]);
    }

    ($this->enter)($cup, ['a1']);
    ($this->as)('staff')->put("/championships/{$cup->id}", ($this->form)(['title' => 'New Cup', 'qualifier' => ['starts_at' => $this->start->copy()->addMinutes(10)->toIso8601String()]]))->assertSessionHasNoErrors();
    expect($q->refresh()->title)->toBe('New Cup')->and($this->people['a1']->notifications()->sole()->type)->toBe('contest_moved');

    ($this->as)('a1')->delete("/championships/{$cup->id}")->assertForbidden();
    ($this->as)('staff')->delete("/championships/{$cup->id}")->assertRedirect('/contests');
    expect($q->fresh())->toBeNull()->and(ContestTeam::count())->toBe(0);
});

test('only captains of teams of public communities enter the qualifier', function () {
    $cup = ($this->make)();
    $url = "/contests/{$cup->qualifier->id}";
    ($this->enter)($cup, ['a1', 'b1']);
    expect($cup->qualifier->entries()->pluck('group_id', 'name')->all())->toBe(['A1' => $this->groups['Ants']->id, 'B1' => $this->groups['Bees']->id]);

    ($this->as)('a2')->get($url)->assertInertia(fn ($page) => $page->where('contest.round', 'qualifier')->has('choices', 1));
    $this->put("{$url}/entry", ['team_id' => $this->teams['b2']->id])->assertForbidden();
    // No teams that were made for this only
    $this->post("{$url}/entry", ['name' => 'Friends'])->assertSessionHasErrors('entry');
    $this->post("{$url}/entry/join", ['code' => 'X'])->assertSessionHasErrors('entry');
    // Everybody would read the name of a community that hides itself
    $this->groups['Cats']->update(['membership' => 'invite']);
    ($this->as)('c1')->get($url)->assertInertia(fn ($page) => $page->has('choices', 0));
    $this->put("{$url}/entry", ['team_id' => $this->teams['c1']->id])->assertForbidden();
    // Nobody enters the final
    ($this->as)('a1')->get("/contests/{$cup->final->id}")->assertInertia(fn ($page) => $page->where('contest.round', 'final')->has('choices', 0));
    $this->put("/contests/{$cup->final->id}/entry", ['team_id' => $this->teams['a1']->id])->assertSessionHasErrors('team_id');

    foreach (['events', 'teams'] as $tab) {
        $this->get("/groups/{$this->groups['Ants']->id}?tab={$tab}")->assertInertia(fn ($page) => $page->has('championships', 1)->where('championships.0.entries_count', 1));
    }
});

test('when the results are shown the teams enter the final by themselves, and hear about it', function () {
    $cup = ($this->make)();
    ($this->enter)($cup, ['a1', 'a2', 'a3', 'b1', 'b2', 'c1']);
    ($this->solve)($cup, 'a1', 0, 10);
    ($this->solve)($cup, 'a2', 0, 20);
    ($this->solve)($cup, 'b1', 0, 30);
    ($this->solve)($cup, 'a1', 1, 40);
    // After the freeze: the best of Ants changes, and nobody may know it yet
    ($this->solve)($cup, 'b2', 0, 100);
    ($this->solve)($cup, 'b2', 1, 101);

    ($this->at)(110);
    $page = "/championships/{$cup->id}";
    ($this->as)('a3')->get($page)->assertOk()->assertInertia(fn ($page) => $page->where('championship.stage', 'qualifier')->where('isFrozen', true)->has('standings', 3)
        ->where('standings.0.name', 'Ants')->where('standings.0.isMine', true)->where('standings.0.teams.0.seat', 'community')->where('standings.0.teams.1.seat', 'wildcard')
        ->where('standings.1.teams.0.name', 'B1')->where('standings.1.teams.0.seat', 'community')->where('standings.1.teams.1.seat', null)
        ->where('standings.2.teams.0.seat', null)->has('finalists', 0)->where('missing', []));

    ($this->at)(125);
    $this->get($page)->assertInertia(fn ($page) => $page->where('championship.stage', 'results')->where('championship.isSettled', false));
    expect($cup->final->entries()->count())->toBe(0);
    ($this->as)('staff')->get($page)->assertInertia(fn ($page) => $page->where('missing', ['final_problems', 'reveal']));

    $this->post("/contests/{$cup->qualifier->id}/reveal")->assertSessionHasNoErrors();
    // C1 solved nothing. The wildcard is the better of A2 and B1
    expect(($this->inFinal)($cup))->toBe(['A1' => 'community', 'B2' => 'community', 'A2' => 'wildcard'])
        ->and($this->people['a2']->notifications()->where('type', 'championship_qualified')->sole()->data['url'])->toBe("/contests/{$cup->final->id}")
        ->and($this->people['b1']->notifications()->where('type', 'championship_qualified')->count())->toBe(0);
    ($this->as)('a1')->get($page)->assertInertia(fn ($page) => $page->where('championship.stage', 'final_ahead')->has('finalists', 3)->where('mine.qualified', true));
    $this->get("/contests/{$cup->final->id}")->assertInertia(fn ($page) => $page->where('contest.plays', true)->where('entry.isMine', true)->has('choices', 1));

    // Only once, and what decided it does not change any more
    $this->travel(5)->minutes();
    app(ChampionshipSeats::class)->settle($cup->refresh());
    expect($cup->final->entries()->count())->toBe(3);
    ($this->as)('staff')->put($page, ($this->form)(['places' => 5, 'qualifier' => ['problems' => []]]))->assertSessionHasNoErrors();
    expect($cup->refresh()->places)->toBe(1)->and($cup->qualifier->allProblems()->count())->toBe(2);

    // Visitors see no names
    auth()->logout();
    $this->get($page)->assertOk()->assertInertia(fn ($page) => $page->has('standings', 0)->has('finalists', 0)->where('communities', 3)->where('missing', []));
    $this->get('/contests')->assertInertia(fn ($page) => $page->has('championships', 1)->where('championships.0.teams', 6)->has('ahead', 0)->has('ended.data', 0));
});

test('results that nobody shows do not stop the final', function () {
    $soon = $this->start->copy()->addHours(4);
    $cup = ($this->make)(['final' => ['starts_at' => $soon->toIso8601String(), 'ends_at' => $soon->copy()->addHour()->toIso8601String()]]);
    ($this->enter)($cup, ['a1']);
    ($this->solve)($cup, 'a1', 0, 100);
    ($this->at)(205);
    $this->get('/contests')->assertOk();
    expect($cup->final->entries()->count())->toBe(0);
    ($this->at)(211);
    $this->get('/contests')->assertOk();
    expect($cup->final->entries()->pluck('name')->all())->toBe(['A1'])->and($cup->qualifier->refresh()->isFrozen())->toBeFalse();
});

test('solutions that wait for the judge are waited for', function () {
    $cup = ($this->make)(['qualifier' => ['freeze_minutes' => 0]]);
    ($this->enter)($cup, ['a1', 'a2']);
    ($this->solve)($cup, 'a1', 0, 10);
    ($this->at)(119);
    ($this->as)('a2')->post('/problems/problem-0/submissions/create', ['code' => 'x', 'language' => 'python', 'contest' => $cup->qualifier->id]);
    ($this->at)(121);
    app(ChampionshipSeats::class)->settleAll();
    expect($cup->refresh()->settled_at)->toBeNull();
    Submission::latest('id')->first()->finish(true, 'Passed all the tests', []);
    app(ChampionshipSeats::class)->settleAll();
    expect(($this->inFinal)($cup->refresh()))->toBe(['A1' => 'community', 'A2' => 'wildcard']);
});

test('a team that gives its place up is replaced by the next one', function () {
    $cup = ($this->make)(['qualifier' => ['freeze_minutes' => 0]]);
    ($this->enter)($cup, ['a1', 'a2', 'a3', 'b1']);
    foreach (['a1', 'a2', 'a3', 'b1'] as $index => $handle) {
        ($this->solve)($cup, $handle, 0, 10 * ($index + 1));
    }
    ($this->at)(130);
    app(ChampionshipSeats::class)->settleAll();
    expect(($this->inFinal)($cup))->toBe(['A1' => 'community', 'A2' => 'wildcard', 'B1' => 'community']);
    $entry = fn (string $name) => $cup->final->entries()->where('name', $name)->first();
    $url = "/contests/{$cup->final->id}/entry";

    ($this->as)('a2')->delete("{$url}/{$entry('A1')->id}")->assertForbidden();
    ($this->as)('a1')->delete("{$url}/{$entry('A1')->id}")->assertSessionHasNoErrors();
    // A2 has the place of the community now, and its extra place goes to A3
    expect(($this->inFinal)($cup))->toBe(['A2' => 'community', 'B1' => 'community', 'A3' => 'wildcard'])
        ->and($this->people['a3']->notifications()->where('type', 'championship_qualified')->count())->toBe(1)
        ->and($this->people['a2']->notifications()->where('type', 'championship_qualified')->count())->toBe(1);
    $this->get("/championships/{$cup->id}")->assertInertia(fn ($page) => $page->where('mine.declined', true)->where('mine.qualified', false)->where('standings.0.teams.0.declined', true));
    $this->put($url, ['team_id' => $this->teams['a1']->id])->assertSessionHasErrors('team_id');

    // The last player who leaves gives it up too, and with nobody left the place stays empty
    ($this->as)('a3')->delete("{$url}/{$entry('A3')->id}/players/a3")->assertSessionHasNoErrors();
    expect(($this->inFinal)($cup))->toBe(['A2' => 'community', 'B1' => 'community']);
    // The staff takes a team out, and its players hear it
    ($this->as)('staff')->delete("{$url}/{$entry('B1')->id}")->assertSessionHasNoErrors();
    expect(($this->inFinal)($cup))->toBe(['A2' => 'community'])->and($this->people['b1']->notifications()->where('type', 'championship_out')->count())->toBe(1);

    // After the start nobody comes in
    $this->travelTo($cup->final->starts_at->copy()->addMinute());
    ($this->as)('staff')->delete("{$url}/{$entry('A2')->id}")->assertSessionHasNoErrors();
    expect($cup->final->entries()->count())->toBe(0);
});

test('a team plays the final with its own people', function () {
    // The captain of A1 may take the reserve, but not somebody who played for another team
    $this->people['r'] = User::factory()->create(['user_handle' => 'r']);
    $this->groups['Ants']->people()->attach('r', ['role' => 'member', 'status' => 'active']);
    $this->teams['a1']->people()->attach('r', ['status' => 'active', 'is_reserve' => true]);
    $this->teams['a1']->people()->attach('b1', ['status' => 'active', 'is_reserve' => true]);
    $cup = ($this->make)(['qualifier' => ['freeze_minutes' => 0]]);
    ($this->enter)($cup, ['a1', 'b1']);
    ($this->solve)($cup, 'a1', 0, 10);
    ($this->at)(130);
    app(ChampionshipSeats::class)->settleAll();

    $enter = fn (array $players) => ($this->as)('a1')->put("/contests/{$cup->final->id}/entry", ['team_id' => $this->teams['a1']->id, 'players' => $players]);
    $enter(['a1', 'b1'])->assertSessionHasErrors('players');
    $enter(['r'])->assertSessionHasNoErrors();
    $entry = $cup->final->entries()->sole();
    expect($entry->players->modelKeys())->toBe(['r'])->and($entry->seat)->toBe('community')->and($entry->source_id)->not->toBeNull();

    // The team goes, and its place and community stay
    $this->teams['a1']->delete();
    $this->get("/championships/{$cup->id}")->assertInertia(fn ($page) => $page->where('finalists.0.community', 'Ants'));
});

test('the final takes only new problems that two people approved', function () {
    $final = fn (string ...$handles) => ($this->as)('staff')->post('/championships', ($this->form)(['final' => ['problems' => $handles]]));
    ($this->secret)('ready');
    ($this->secret)('one-yes', 1);
    $final('problem-1')->assertSessionHasErrors(['final.problems' => 'The final takes only new problems: from the workshop, and never used before.']);
    $final('one-yes')->assertSessionHasErrors(['final.problems' => 'The final takes only ready problems: the check passed, and two reviewers approved.']);
    $this->post('/championships', ($this->form)(['qualifier' => ['problems' => ['ready']], 'final' => ['problems' => ['ready']]]))->assertSessionHasErrors('final.problems');
    expect(Championship::count())->toBe(0);
    $final('ready')->assertSessionHasNoErrors();
    $final('ready')->assertSessionHasErrors(['final.problems' => 'One of these problems is in another contest too.']);

    $cup = Championship::sole();
    $missing = fn () => $this->get("/championships/{$cup->id}")->inertiaPage()['props']['missing'];
    expect($missing())->toBe([]);
    // Somebody who approved it plays in the final
    $cup->final->entries()->create(['name' => 'C1', 'group_id' => $this->groups['Cats']->id])->setPlayers(['c1']);
    expect($missing())->toBe(['final_insiders']);
    $cup->final->entries()->delete();
    // Changed after it was chosen
    Problem::withoutGlobalScope(Problem::VISIBLE)->where('problem_handle', 'ready')->first()->update(['statement' => 'Add two numbers.']);
    expect($missing())->toBe(['final_review']);
    // And not secret any more
    Problem::withoutGlobalScope(Problem::VISIBLE)->where('problem_handle', 'ready')->update(['is_secret' => false]);
    expect($missing())->toContain('final_known');
    // Players see neither the list nor the problems
    ($this->as)('a1')->get("/contests/{$cup->final->id}")->assertInertia(fn ($page) => $page->where('contest.problems', []));
    $this->get("/championships/{$cup->id}")->assertInertia(fn ($page) => $page->where('missing', []));
});

test('the winners are on the page when the final is over, and home names the round', function () {
    $cup = ($this->make)(['qualifier' => ['freeze_minutes' => 0], 'final' => ['freeze_minutes' => 10]]);
    ($this->enter)($cup, ['a1', 'b1']);
    ($this->as)('a1')->get('/dashboard')->assertInertia(fn ($page) => $page->where('events.0.round', 'qualifier'));
    ($this->solve)($cup, 'a1', 0, 10);
    ($this->solve)($cup, 'b1', 0, 20);
    ($this->at)(130);
    app(ChampionshipSeats::class)->settleAll();
    $final = $cup->final;
    $final->problems()->sync([$this->problems[1]->id => ['position' => 0]]);
    $this->travelTo($final->starts_at->copy()->addMinutes(5));
    ($this->as)('b1')->post('/problems/problem-1/submissions/create', ['code' => 'x', 'language' => 'python', 'contest' => $final->id])->assertSessionHasNoErrors();
    Submission::latest('id')->first()->finish(true, 'Passed all the tests', []);
    expect(array_column(app(ContestBoard::class)->rows($final), 'community'))->toBe(['Bees', 'Ants']);

    $this->travelTo($final->ends_at->copy()->addMinute());
    $this->get("/championships/{$cup->id}")->assertInertia(fn ($page) => $page->where('championship.stage', 'ended')->has('winners', 0));
    ($this->as)('staff')->post("/contests/{$final->id}/reveal")->assertSessionHasNoErrors();
    $this->get("/championships/{$cup->id}")->assertInertia(fn ($page) => $page->has('winners', 1)->where('winners.0.name', 'B1')->where('winners.0.community', 'Bees'));
    foreach (['scoreboard', 'screen', 'submissions', 'questions'] as $tab) {
        $this->get("/contests/{$final->id}/{$tab}")->assertOk();
    }
});

test('who tries the final in secret does not play in the qualifier', function () {
    $cup = ($this->make)();
    ($this->as)('staff')->post("/contest-trials/{$cup->final->id}", ['user' => 'a1'])->assertSessionHasNoErrors();
    ($this->as)('a1')->put("/contests/{$cup->qualifier->id}/entry", ['team_id' => $this->teams['a1']->id])->assertSessionHasErrors('players');
    expect($cup->qualifier->entries()->count())->toBe(0);
});

test('a team of the final gets nobody from another team, also when no players are named', function () {
    $cup = ($this->make)(['wildcards' => 0]);
    ($this->enter)($cup, ['a1', 'b1']);
    ($this->solve)($cup, 'a1', 0, 5);
    ($this->at)(121);
    ($this->as)('staff')->post("{$cup->qualifier->url()}/reveal");
    expect(($this->inFinal)($cup))->toBe(['A1' => 'community']);

    // "b1" played for another community, and joins this team afterwards
    $this->groups['Ants']->people()->attach('b1', ['role' => 'member', 'status' => 'active']);
    $this->teams['a1']->people()->attach('b1', ['status' => 'active']);
    $url = "{$cup->final->url()}/entry";
    ($this->as)('a1')->put($url, ['team_id' => $this->teams['a1']->id])->assertSessionHasErrors('players');
    $this->put($url, ['team_id' => $this->teams['a1']->id, 'players' => ['a1']])->assertSessionHasNoErrors();
    expect($cup->final->entries()->sole()->players()->pluck('users.user_handle')->all())->toBe(['a1']);
});
