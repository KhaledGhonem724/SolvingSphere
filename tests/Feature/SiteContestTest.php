<?php

use App\Jobs\JudgeSubmission;
use App\Models\Authority;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\LinkedAccount;
use App\Models\Problem;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Services\ContestBoard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/*
| A contest of the whole site: two hours on two problems, with a freeze for the last half hour. People register alone, with
| a team of a community, or with a team that is made for this contest. The tests travel through it.
*/

beforeEach(function () {
    Queue::fake([JudgeSubmission::class]);
    $this->start = now()->startOfMinute()->addDay();
    $names = ['staff', 'coach', 'a1', 'a2', 'a3', 'x', 'y', 'z', 'w'];
    $this->people = collect($names)->mapWithKeys(fn ($handle) => [$handle => User::factory()->create(['user_handle' => $handle, 'name' => strtoupper($handle)])]);
    $role = Role::create(['name' => 'Contests', 'description' => '']);
    $role->authorities()->attach(Authority::firstOrCreate(['name' => 'manage_contests'], ['description' => '']));
    $this->people['staff']->update(['role_id' => $role->id]);
    $this->group = Group::create(['name' => 'Club', 'membership' => 'apply', 'owner_id' => 'coach']);
    foreach (['coach', 'a1', 'a2', 'a3'] as $handle) {
        $this->group->people()->attach($handle, ['role' => $handle === 'coach' ? 'admin' : 'member', 'status' => 'active']);
    }
    $this->ants = $this->group->teams()->create(['name' => 'Ants', 'captain_id' => 'a1']);
    foreach (['a1', 'a2', 'a3'] as $handle) {
        $this->ants->people()->attach($handle, ['status' => 'active']);
    }
    $this->problems = Problem::factory()->count(2)->sequence(fn ($sequence) => ['problem_handle' => "problem-{$sequence->index}"])
        ->create(['testcases' => json_encode([['input' => '1', 'output' => '1']])]);

    $this->contest = function (bool $forTeams = false, ?Group $group = null) {
        $event = GroupEvent::create([
            'group_id' => $group?->id, 'type' => 'contest', 'title' => 'Open Cup', 'user_id' => 'staff', 'for_teams' => $forTeams, 'freeze_minutes' => 30,
            'starts_at' => $this->start, 'ends_at' => $this->start->copy()->addHours(2),
        ]);
        $event->problems()->sync($this->problems->mapWithKeys(fn ($problem, $place) => [$problem->id => ['position' => $place]]));

        return $event;
    };
    $this->as = fn (string $handle) => $this->actingAs($this->people[$handle]->refresh());
    $this->at = fn (int $minute) => $this->travelTo($this->start->copy()->addMinutes($minute));
    // Through the page of the contest, or that of the problem without one. Then the judge is done with it
    $this->send = function (string $handle, int $problem, bool $right, ?GroupEvent $from) {
        ($this->as)($handle)->post("/problems/problem-{$problem}/submissions/create", ['code' => 'x', 'language' => 'python'] + ($from ? ['contest' => $from->id] : []))
            ->assertSessionHasNoErrors()->assertRedirect(($from ? $from->url() : '')."/problems/problem-{$problem}");
        $submission = Submission::latest('id')->first();
        $submission->finish($right, $right ? 'Passed all the tests' : 'Wrong answer', []);

        return $submission->refresh();
    };
    $this->board = function (GroupEvent $event, bool $real = true) {
        ContestBoard::forget($event->id);

        return array_map(fn ($row) => [$row['rank'], $row['name'], $row['solved'], $row['penalty']], app(ContestBoard::class)->rows($event->refresh(), $real));
    };
});

test('visitors see the contests and their pages, but no names and no problems before the start', function () {
    $event = ($this->contest)();
    $event->entries()->create(['name' => 'X', 'captain_id' => 'x'])->setPlayers(['x']);
    $hidden = ($this->contest)(group: tap($this->group)->update(['membership' => 'invite']));

    $this->get('/contests')->assertOk()->assertInertia(fn ($page) => $page->component('contests/Index')
        ->has('ahead', 1)->where('ahead.0.title', 'Open Cup')->where('ahead.0.entries_count', 1)->where('ahead.0.plays', false)->has('communities', 0));
    $this->get("/contests/{$event->id}")->assertOk()->assertInertia(fn ($page) => $page->component('contests/Open')
        ->where('count', 1)->has('entries', 0)->where('entry', null)->where('contest.problems', [])->where('contest.community', null)->where('contest.isCoach', false));
    // The contest of a community has no page here
    $this->get("/contests/{$hidden->id}")->assertNotFound();
    foreach (['register', 'scoreboard', 'questions', 'submissions', 'screen', 'problems/problem-0'] as $page) {
        $this->get("/contests/{$event->id}/{$page}")->assertRedirect('/login');
    }

    ($this->at)(1);
    $this->get("/contests/{$event->id}")->assertInertia(fn ($page) => $page->has('contest.problems', 2)->where('contest.state', 'running'));
    ($this->at)(130);
    $this->get('/contests')->assertInertia(fn ($page) => $page->has('ahead', 0)->has('ended.data', 1));
});

test('who signs in to register comes back with the code', function () {
    $event = ($this->contest)(true);
    $this->get("/contests/{$event->id}/register?code=AB%26C")->assertRedirect('/login');
    ($this->as)('x')->get("/contests/{$event->id}/register?code=AB%26C")->assertRedirect("/contests/{$event->id}?code=AB%26C");
    $this->get("/contests/{$event->id}/register")->assertRedirect("/contests/{$event->id}");
});

test('only the staff makes, changes and deletes contests of the site', function () {
    $form = ['title' => 'Winter Cup', 'starts_at' => $this->start->toIso8601String(), 'ends_at' => $this->start->copy()->addHours(3)->toIso8601String(),
        'for_teams' => true, 'freeze_minutes' => 60, 'problems' => ['problem-1', 'problem-0']];
    foreach (['coach', 'x'] as $handle) {
        ($this->as)($handle)->get('/contests/create')->assertForbidden();
        $this->post('/contests', $form)->assertForbidden();
    }

    ($this->as)('staff')->get('/contests/create')->assertOk()->assertInertia(fn ($page) => $page->component('groups/EventForm')->where('group', null));
    $this->post('/contests', $form)->assertSessionHasNoErrors();
    $event = GroupEvent::sole();
    expect($event->only(['group_id', 'type', 'title', 'for_teams', 'freeze_minutes']))->toBe(['group_id' => null, 'type' => 'contest', 'title' => 'Winter Cup', 'for_teams' => true, 'freeze_minutes' => 60])
        ->and($event->problems->pluck('problem_handle')->all())->toBe(['problem-1', 'problem-0'])
        ->and($event->url())->toBe("/contests/{$event->id}");

    // Its result would come from another site and belong to no contest
    $there = Problem::factory()->create(['problem_handle' => 'there', 'website' => array_key_first(LinkedAccount::HANDLES)]);
    $this->put($event->url(), ['problems' => [$there->problem_handle]] + $form)->assertSessionHasErrors('problems');
    $offered = fn (string $query) => collect($this->getJson("/problem-picker?{$query}")->assertOk()->json('problems'))->pluck('problem_handle')->sort()->values()->all();
    expect($offered('judged=1'))->toBe(['problem-0', 'problem-1', 'there'])->and($offered('judged=1&here=1'))->toBe(['problem-0', 'problem-1']);

    // Who plays hears about a new time, and only about that
    ($this->as)('a1')->put("{$event->url()}/entry", ['team_id' => $this->ants->id, 'players' => ['a1']])->assertSessionHasNoErrors();
    ($this->as)('staff')->get("{$event->url()}/edit")->assertInertia(fn ($page) => $page->where('event.hasTeams', true));
    $this->put($event->url(), ['title' => 'Cup'] + $form)->assertSessionHasNoErrors();
    expect($this->people['a1']->notifications()->count())->toBe(0);
    $this->put($event->url(), ['starts_at' => $this->start->copy()->addHour()->toIso8601String(), 'for_teams' => false] + $form)->assertSessionHasNoErrors();
    expect($this->people['a1']->notifications()->sole()->type)->toBe('contest_moved')->and($event->refresh()->for_teams)->toBeTrue();

    // The contests of communities are not theirs
    $other = ($this->contest)(group: $this->group);
    $this->get("/contests/{$other->id}/edit")->assertNotFound();
    $this->put("/contests/{$other->id}", $form)->assertNotFound();
    $this->delete("/contests/{$other->id}")->assertNotFound();
    $this->post("/contests/{$other->id}/reveal")->assertNotFound();
    $this->get("{$other->url()}/edit")->assertForbidden();

    ($this->as)('a1')->delete($event->url())->assertForbidden();
    ($this->as)('staff')->delete($event->url())->assertRedirect('/contests');
    expect(GroupEvent::pluck('id')->all())->toBe([$other->id]);
});

test('people register alone until it ends, and leave only before the start', function () {
    $event = ($this->contest)();
    ($this->as)('x')->post("{$event->url()}/entry")->assertRedirect($event->url());
    $this->post("{$event->url()}/entry")->assertSessionHasErrors('entry');
    $this->get($event->url())->assertInertia(fn ($page) => $page->where('contest.plays', true)->where('entry.name', 'X')->where('entry.code', null)->where('entry.canChange', true)
        ->where('entries.0.name', 'X'));
    $entry = $event->entries()->sole();
    ($this->as)('y')->delete("{$event->url()}/entry/{$entry->id}")->assertForbidden();
    ($this->as)('x')->delete("{$event->url()}/entry/{$entry->id}")->assertSessionHasNoErrors();
    expect($event->entries()->count())->toBe(0);
    $this->post("{$event->url()}/entry")->assertSessionHasNoErrors();

    ($this->at)(20);
    ($this->as)('y')->post("{$event->url()}/entry")->assertSessionHasNoErrors();
    $mine = $event->entryOf($this->people['y']);
    $this->delete("{$event->url()}/entry/{$mine->id}")->assertStatus(422);
    $this->delete("{$event->url()}/entry/{$mine->id}/players/y")->assertStatus(422);
    // The staff can, when somebody cheats
    ($this->as)('staff')->delete("{$event->url()}/entry/{$mine->id}")->assertSessionHasNoErrors();
    expect($event->entries()->count())->toBe(1);

    ($this->at)(121);
    ($this->as)('z')->post("{$event->url()}/entry")->assertSessionHasErrors('entry');
});

test('a team for one contest is made with a code, for three people', function () {
    $event = ($this->contest)(true);
    ($this->as)('x')->post("{$event->url()}/entry", ['name' => ''])->assertSessionHasErrors('name');
    $this->post("{$event->url()}/entry", ['name' => 'Friends'])->assertSessionHasNoErrors();
    ($this->as)('w')->post("{$event->url()}/entry", ['name' => 'Friends'])->assertSessionHasErrors('name');
    $entry = $event->entries()->sole();
    expect($entry->code)->toMatch('/^[A-Z2-9]{8}$/')->and($entry->team_id)->toBeNull();

    $join = fn (string $handle, string $code) => ($this->as)($handle)->post("{$event->url()}/entry/join", ['code' => $code]);
    $join('y', 'WRONG')->assertSessionHasErrors('code');
    $join('y', ' '.strtolower($entry->code))->assertSessionHasNoErrors();
    $join('y', $entry->code)->assertSessionHasErrors('entry');
    $join('z', $entry->code)->assertSessionHasNoErrors();
    $join('w', $entry->code)->assertSessionHasErrors('code');
    expect($entry->players()->pluck('users.user_handle')->all())->toBe(['x', 'y', 'z'])
        ->and($this->people['x']->notifications()->pluck('type')->all())->toBe(['contest_joined', 'contest_joined']);

    // Others see the names, and never the code
    $page = ($this->as)('w')->get($event->url())->assertInertia(fn ($page) => $page->where('entries.0.players', ['X', 'Y', 'Z'])->where('entry', null));
    expect($page->getContent())->not->toContain($entry->code);

    // The captain takes somebody out, the others only themselves
    ($this->as)('y')->delete("{$event->url()}/entry/{$entry->id}/players/z")->assertForbidden();
    $this->delete("{$event->url()}/entry/{$entry->id}")->assertForbidden();
    ($this->as)('x')->delete("{$event->url()}/entry/{$entry->id}/players/z")->assertSessionHasNoErrors();
    $this->get($event->url())->assertInertia(fn ($page) => $page->where('entry.code', $entry->code)->where('entry.isMine', true));
    $this->delete("{$event->url()}/entry/{$entry->id}/players/x")->assertSessionHasNoErrors();
    expect($entry->refresh()->captain_id)->toBe('y');
    ($this->as)('y')->delete("{$event->url()}/entry/{$entry->id}/players/y")->assertSessionHasNoErrors();
    expect($event->entries()->count())->toBe(0);

    // The code of another contest opens nothing here
    $other = ($this->contest)(true);
    $foreign = $other->entries()->create(['name' => 'Far', 'captain_id' => 'z', 'code' => 'ABCDEFGH']);
    $join('w', 'ABCDEFGH')->assertSessionHasErrors('code');
    ($this->as)('staff')->delete("{$event->url()}/entry/{$foreign->id}")->assertNotFound();
});

test('a captain brings the team of a community, and the players hear about it', function () {
    $event = ($this->contest)(true);
    ($this->as)('a1')->get($event->url())->assertInertia(fn ($page) => $page->has('choices', 1)->where('choices.0.name', 'Ants')->has('choices.0.people', 3));
    ($this->as)('a2')->get($event->url())->assertInertia(fn ($page) => $page->has('choices', 0));
    $this->put("{$event->url()}/entry", ['team_id' => $this->ants->id])->assertForbidden();
    ($this->as)('a1')->put("{$event->url()}/entry", ['team_id' => $this->ants->id, 'players' => ['a1', 'x']])->assertSessionHasErrors('players');
    $this->put("{$event->url()}/entry", ['team_id' => $this->ants->id, 'players' => ['a1', 'a2']])->assertSessionHasNoErrors();
    $this->put("{$event->url()}/entry", ['team_id' => $this->ants->id])->assertSessionHasNoErrors();
    expect($event->entries()->count())->toBe(1)
        ->and($this->people['a2']->notifications()->sole()->type)->toBe('contest_entered')
        ->and($this->people['a3']->notifications()->count())->toBe(1)->and($this->people['a1']->notifications()->count())->toBe(0);
    ($this->as)('x')->get($event->url())->assertInertia(fn ($page) => $page->where('entries.0.community', 'Club'));

    // One person plays for one side, whatever way they come
    ($this->as)('a3')->post("{$event->url()}/entry", ['name' => 'Alone'])->assertSessionHasErrors('entry');
    ($this->as)('a3')->delete("{$event->url()}/entry/{$event->entries()->sole()->id}/players/a3")->assertSessionHasNoErrors();
    $this->post("{$event->url()}/entry", ['name' => 'Alone'])->assertSessionHasNoErrors();
    ($this->as)('a1')->put("{$event->url()}/entry", ['team_id' => $this->ants->id])->assertSessionHasErrors('players');

    // A community that is only for the invited is not named to others
    $this->group->update(['membership' => 'invite']);
    ($this->as)('x')->get($event->url())->assertInertia(fn ($page) => $page->where('entries', fn ($entries) => collect($entries)->pluck('community')->filter()->isEmpty()));
    ($this->at)(5);
    ($this->as)('a1')->put("{$event->url()}/entry", ['team_id' => $this->ants->id, 'players' => ['a1']])->assertSessionHasErrors('team_id');
});

test('each solution belongs to the contest it was sent in', function () {
    $site = ($this->contest)();
    $club = ($this->contest)(group: $this->group);
    foreach (['a1', 'x'] as $handle) {
        ($this->as)($handle)->post("{$site->url()}/entry")->assertSessionHasNoErrors();
    }

    ($this->at)(10);
    expect(($this->send)('a1', 0, true, $site)->group_event_id)->toBe($site->id);
    ($this->at)(20);
    expect(($this->send)('a1', 1, true, $club)->group_event_id)->toBe($club->id)
        // From the page of the problem: a player of the site contest loses nothing
        ->and(($this->send)('x', 0, false, null)->group_event_id)->toBe($site->id)
        // Members of a community count there without a mark, as before
        ->and(($this->send)('a2', 0, true, null)->group_event_id)->toBeNull();
    // Who did not register can try, and it counts nowhere. Later it does not help either
    ($this->at)(25);
    expect(($this->send)('y', 0, true, $site)->group_event_id)->toBeNull();
    ($this->as)('y')->get("{$site->url()}/problems/problem-0")->assertInertia(fn ($page) => $page->where('contest.plays', false)->has('tries', 1)->where('last.result', 'succeeded'));
    $this->post("{$site->url()}/entry")->assertSessionHasNoErrors();
    ($this->at)(30);
    ($this->send)('x', 0, true, $site);

    expect(($this->board)($site))->toBe([[1, 'A1', 1, 10], [2, 'X', 1, 50]])
        ->and(($this->board)($club))->toBe([[1, 'A1', 1, 20], [1, 'A2', 1, 20]]);
    ($this->as)('staff')->get("{$site->url()}/submissions")->assertInertia(fn ($page) => $page->has('submissions.data', 3));
    ($this->as)('x')->get("{$site->url()}/submissions")->assertInertia(fn ($page) => $page->has('submissions.data', 2));
});

test('during a contest of the site nobody reads the code of others, and there are no hints', function () {
    $old = Submission::factory()->create(['owner_id' => 'z', 'problem_id' => $this->problems[0]->id, 'code' => 'old secret', 'status' => 'done', 'result' => 'succeeded']);
    $event = ($this->contest)(true);
    ($this->as)('x')->post("{$event->url()}/entry", ['name' => 'Friends']);
    ($this->as)('y')->post("{$event->url()}/entry/join", ['code' => $event->entries()->sole()->code])->assertSessionHasNoErrors();
    ($this->as)('w')->get("/submissions/{$old->id}")->assertInertia(fn ($page) => $page->where('locked', false));

    ($this->at)(10);
    $sent = ($this->send)('x', 0, false, $event);
    $locked = fn (string $handle, Submission $submission) => ($this->as)($handle)->get("/submissions/{$submission->id}")->assertOk()->inertiaPage()['props']['locked'];
    expect($locked('y', $sent))->toBeFalse()->and($locked('staff', $sent))->toBeFalse()->and($locked('w', $sent))->toBeTrue()
        // Not even with an account that did not register
        ->and($locked('w', $old))->toBeTrue()->and($locked('z', $old))->toBeFalse();
    ($this->as)('x')->post("/submissions/{$sent->id}/ai-hint")->assertSessionHasErrors('hint');
    ($this->at)(125);
    expect($locked('w', $sent))->toBeFalse();
});

test('results after the freeze are hidden from everybody else, until the staff shows them', function () {
    $event = ($this->contest)();
    foreach (['x', 'y'] as $handle) {
        ($this->as)($handle)->post("{$event->url()}/entry");
    }
    ($this->at)(40);
    ($this->send)('x', 0, true, $event);
    ($this->at)(100);
    $late = ($this->send)('y', 0, true, $event);
    $loose = ($this->send)('w', 0, true, $event);

    expect(($this->board)($event, false))->toBe([[1, 'X', 1, 40], [2, 'Y', 0, 0]])->and(($this->board)($event))->toBe([[1, 'X', 1, 40], [2, 'Y', 1, 100]]);
    ($this->as)('x')->get("/submissions/{$late->id}")->assertNotFound();
    $this->get("/submissions/{$loose->id}")->assertOk();
    $this->get("{$event->url()}/scoreboard?real=1")->assertInertia(fn ($page) => $page->where('real', false)->where('rows.1.solved', 0));
    ($this->as)('y')->get("/submissions/{$late->id}")->assertOk();
    $this->get($event->url())->assertInertia(fn ($page) => $page->where('contest.me.solved', 1)->where('contest.me.rank', 2));
    ($this->as)('staff')->get("{$event->url()}/scoreboard?real=1")->assertInertia(fn ($page) => $page->where('real', true)->where('rows.1.solved', 1));

    ($this->at)(125);
    ($this->as)('x')->post("{$event->url()}/reveal")->assertForbidden();
    ($this->as)('staff')->get("{$event->url()}/screen")->assertInertia(fn ($page) => $page->has('steps', 1));
    $this->post("{$event->url()}/reveal")->assertRedirect("{$event->url()}/scoreboard");
    ($this->as)('x')->get("/submissions/{$late->id}")->assertOk();
});

test('questions of players go to the staff', function () {
    $event = ($this->contest)();
    ($this->as)('x')->post("{$event->url()}/entry");
    ($this->at)(5);
    ($this->as)('y')->post("{$event->url()}/questions", ['question' => 'May I?'])->assertForbidden();
    ($this->as)('x')->post("{$event->url()}/questions", ['question' => 'Is n positive?', 'problem' => 0])->assertSessionHasNoErrors();
    $question = $event->questions()->sole();
    ($this->as)('coach')->patch("{$event->url()}/questions/{$question->id}", ['answer' => 'Yes', 'is_public' => false])->assertForbidden();
    ($this->as)('staff')->patch("{$event->url()}/questions/{$question->id}", ['answer' => 'Yes', 'is_public' => false])->assertSessionHasNoErrors();
    expect($this->people['x']->notifications()->sole()->data['url'])->toBe("{$event->url()}/questions");
    ($this->as)('y')->get("{$event->url()}/questions")->assertInertia(fn ($page) => $page->has('questions', 0));
    ($this->as)('staff')->post("{$event->url()}/announcements", ['answer' => 'Good luck'])->assertSessionHasNoErrors();
    ($this->as)('y')->get("{$event->url()}/questions")->assertInertia(fn ($page) => $page->has('questions', 1));
});

test('home shows a contest of the site to everybody, and communities do not', function () {
    $event = ($this->contest)();
    ($this->as)('x')->post("{$event->url()}/entry");
    $this->get('/dashboard')->assertOk()->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.url', $event->url())->where('events.0.group', null)->where('events.0.plays', true));
    // Not even how many of its problems somebody solved before
    Submission::factory()->create(['owner_id' => 'a1', 'problem_id' => $this->problems[0]->id, 'status' => 'done', 'result' => 'succeeded']);
    ($this->as)('a1')->get('/dashboard')->assertInertia(fn ($page) => $page->where('events.0.plays', false)->where('events.0.solved_count', null));
    $this->get('/communities')->assertOk()->assertInertia(fn ($page) => $page->has('contests', 0));
    $this->get("/groups/{$this->group->id}?tab=events")->assertOk()->assertDontSee('Open Cup');
});

test('a contest stays when the accounts of who made it and of its players go', function () {
    $event = ($this->contest)();
    ($this->as)('x')->post("{$event->url()}/entry");
    ($this->at)(10);
    ($this->send)('x', 0, true, $event);
    $this->people['staff']->delete();
    $this->people['x']->delete();

    expect(($this->board)($event))->toBe([]);
    ($this->as)('y')->get($event->url())->assertOk()->assertInertia(fn ($page) => $page->where('count', 0)->has('entries', 0));
});

test('open pages that ask for news do not load the tests of the problems', function () {
    $event = ($this->contest)();
    $event->entries()->create(['name' => 'X', 'captain_id' => 'x'])->setPlayers(['x']);
    ($this->at)(5);
    $version = ($this->as)('x')->get("{$event->url()}/scoreboard")->inertiaPage()['version'];
    DB::enableQueryLog();
    $this->get("{$event->url()}/scoreboard", ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Partial-Component' => 'contests/Scoreboard', 'X-Inertia-Partial-Data' => 'contest,rows'])
        ->assertOk()->assertJsonPath('props.contest.problems.1.title', $this->problems[1]->title);
    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn ($query) => str_contains($query, '"problems".*')))->toBeEmpty();
});
