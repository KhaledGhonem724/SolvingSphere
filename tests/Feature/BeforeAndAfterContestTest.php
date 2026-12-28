<?php

use App\Jobs\JudgeSubmission;
use App\Jobs\JudgeTrialTry;
use App\Models\Authority;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\Role;
use App\Models\Submission;
use App\Models\TrialTry;
use App\Models\User;
use App\Services\CodeSimilarity;
use App\Services\ContestBoard;
use Illuminate\Support\Facades\Queue;

/*
| What happens around a contest of the site: two hours, a secret problem by "author" and a public one. "tester" tries it
| before, "x", "y" and "z" play it, and "staff" runs it.
*/

beforeEach(function () {
    Queue::fake([JudgeSubmission::class, JudgeTrialTry::class]);
    $this->start = now()->startOfMinute()->addDay();
    $this->people = collect(['staff', 'author', 'tester', 'x', 'y', 'z'])->mapWithKeys(fn ($handle) => [$handle => User::factory()->create(['user_handle' => $handle, 'name' => strtoupper($handle)])]);
    $role = Role::create(['name' => 'Contests', 'description' => '']);
    $role->authorities()->attach(Authority::firstOrCreate(['name' => 'manage_contests'], ['description' => '']));
    $this->people['staff']->update(['role_id' => $role->id]);

    $tests = json_encode([['input' => '1', 'output' => '1']]);
    $this->secret = Problem::factory()->create(['problem_handle' => 'secret', 'title' => 'Zebra pairs', 'is_secret' => true, 'testcases' => $tests, 'judge' => ['explanation' => 'Sort the **zebras**.']]);
    $this->draft = (new ProblemDraft(['solutions' => [['name' => 'a', 'kind' => 'main', 'language' => 'python', 'code' => 'print("the main one")']]]))->forceFill(['problem_id' => $this->secret->id, 'author_id' => 'author']);
    $this->draft->save();
    $this->public = Problem::factory()->create(['problem_handle' => 'public', 'title' => 'Known', 'testcases' => $tests]);

    $this->contest = function (array $changes = []) {
        $event = GroupEvent::create($changes + ['type' => 'contest', 'title' => 'Open Cup', 'user_id' => 'staff', 'freeze_minutes' => 30, 'starts_at' => $this->start, 'ends_at' => $this->start->copy()->addHours(2)]);
        $event->problems()->sync([$this->secret->id => ['position' => 0], $this->public->id => ['position' => 1]]);

        return $event;
    };
    $this->event = ($this->contest)();
    $this->as = fn (string $handle) => $this->actingAs($this->people[$handle]->refresh());
    $this->at = fn (int $minute) => $this->travelTo($this->start->copy()->addMinutes($minute));
    $this->invite = function (string $handle, ?GroupEvent $event = null) {
        $event ??= $this->event;
        ($this->as)('staff')->post("/contest-trials/{$event->id}", ['user' => $handle])->assertSessionHasNoErrors();

        return $event->trials()->where('user_id', $handle)->first();
    };
    $this->enter = fn (string ...$handles) => array_map(fn ($handle) => ($this->as)($handle)->post("{$this->event->url()}/entry")->assertSessionHasNoErrors(), $handles);
    $this->send = function (string $handle, string $problem, string $code = 'x', bool $right = true) {
        ($this->as)($handle)->post("/problems/{$problem}/submissions/create", ['code' => $code, 'language' => 'python', 'contest' => $this->event->id])->assertSessionHasNoErrors();
        $submission = Submission::latest('id')->first();
        $submission->finish($right, '', []);

        return $submission->refresh();
    };
    $this->board = function () {
        ContestBoard::forget($this->event->id);

        return array_column(app(ContestBoard::class)->rows($this->event->refresh(), real: true), 'solved', 'name');
    };
});

test('a tester plays the contest before it starts, and nobody else learns anything', function () {
    $trial = ($this->invite)('tester');
    expect($this->people['tester']->notifications()->sole()->data['url'])->toBe("/trials/{$trial->id}")
        // The author hears who can read the problem
        ->and($this->people['author']->notifications()->sole()->type)->toBe('trial_opened')->and($this->people['author']->notifications()->sole()->data['actor'])->toBe('TESTER');

    $url = "/trials/{$trial->id}";
    foreach (['x', 'staff', 'author'] as $handle) {
        ($this->as)($handle)->get($url)->assertNotFound();
        $this->post("{$url}/start")->assertNotFound();
    }
    ($this->as)('tester')->get('/contests')->assertInertia(fn ($page) => $page->has('trials', 1));
    // Nothing is shown before the clock runs
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('trials/Show')->where('trial.state', 'waiting')->has('trial.problems', 0))->assertDontSee('Zebra');
    $this->get("{$url}/problems/secret")->assertNotFound();
    $this->post("{$url}/start")->assertRedirect($url);
    $this->get($url)->assertInertia(fn ($page) => $page->where('trial.state', 'running')->has('trial.problems', 2)->where('trial.problems.0.title', 'Zebra pairs'));
    $this->get("{$url}/problems/secret")->assertOk()->assertInertia(fn ($page) => $page->component('trials/Problem')->where('problem.title', 'Zebra pairs')->where('last', null));

    $try = function (bool $right) use ($url) {
        $this->post("{$url}/problems/secret", ['code' => 'print(1)', 'language' => 'python'])->assertSessionHasNoErrors()->assertRedirect("{$url}/problems/secret");
        $one = TrialTry::latest('id')->first();
        Queue::assertPushed(JudgeTrialTry::class, fn ($job) => $job->try->is($one));
        $one->update(['status' => 'done', 'result' => $right ? 'succeeded' : 'failed', 'oj_response' => 'said']);
    };
    $this->travel(5)->minutes();
    $try(false);
    $this->travel(5)->minutes();
    $try(true);
    $this->get($url)->assertInertia(fn ($page) => $page->where('trial.problems.0.cell', ['state' => 'solved', 'wrong' => 1, 'minutes' => 10])->where('trial.problems.1.cell.state', 'none'));

    // The problem is as secret as before
    expect(Submission::count())->toBe(0)->and(Problem::where('problem_handle', 'secret')->exists())->toBeFalse();
    ($this->as)('x')->get('/problems/secret')->assertNotFound();
    ($this->as)('tester')->get('/problems/secret')->assertNotFound();

    // The time of a trial is that of the contest. Afterwards the problems can be read
    $this->travel(111)->minutes();
    $this->post("{$url}/problems/secret", ['code' => 'x', 'language' => 'python'])->assertSessionHasErrors('code');
    $this->get("{$url}/problems/secret")->assertOk();
    $this->put("{$url}/problems/secret/note", ['level' => 'hard', 'text' => 'Zebras are unclear'])->assertSessionHasNoErrors();
    $this->put("{$url}/problems/secret/note", ['level' => 'wild'])->assertSessionHasErrors('level');
    ($this->at)(1);
    $this->get($url)->assertInertia(fn ($page) => $page->where('trial.state', 'closed')->has('trial.problems', 0));
    $this->get("{$url}/problems/secret")->assertNotFound();
});

test('the contest ends a trial that is still running', function () {
    $trial = ($this->invite)('tester');
    $this->travelTo($this->start->copy()->subMinutes(30));
    ($this->as)('tester')->post("/trials/{$trial->id}/start");
    expect($trial->refresh()->endsAt()->eq($this->start))->toBeTrue()->and($trial->state())->toBe('running');
    ($this->at)(0);
    expect($trial->refresh()->state())->toBe('closed');
});

test('who tries a contest does not play in it, and who plays does not try it', function () {
    ($this->enter)('x');
    $trial = ($this->invite)('tester');
    $post = fn (string $user) => ($this->as)('staff')->post("/contest-trials/{$this->event->id}", ['user' => $user]);
    $post('x')->assertSessionHasErrors(['user' => 'This person plays in the contest, so they cannot try it before.']);
    $post('tester')->assertSessionHasErrors('user');
    // It would open the secret problems of others
    $post('staff')->assertSessionHasErrors('user');
    $post('nobody')->assertSessionHasErrors('user');
    ($this->as)('tester')->post("{$this->event->url()}/entry")->assertSessionHasErrors('entry');

    // Before the start of the trial it can be taken back
    ($this->as)('staff')->delete("/contest-trials/{$this->event->id}/{$trial->id}")->assertSessionHasNoErrors();
    ($this->as)('tester')->post("{$this->event->url()}/entry")->assertSessionHasNoErrors();
    ($this->as)('tester')->delete("{$this->event->url()}/entry/{$this->event->entries()->where('captain_id', 'tester')->value('id')}")->assertSessionHasNoErrors();
    $trial = ($this->invite)('tester');
    ($this->as)('tester')->post("/trials/{$trial->id}/start");
    ($this->as)('staff')->delete("/contest-trials/{$this->event->id}/{$trial->id}")->assertSessionHasErrors('trial');
    ($this->at)(1);
    $post('y')->assertSessionHasErrors('user');
});

test('in a contest of a community what a tester solves does not count', function () {
    $group = Group::create(['name' => 'Club', 'membership' => 'open', 'owner_id' => 'staff']);
    foreach (['staff' => 'admin', 'tester' => 'member', 'x' => 'member'] as $handle => $role) {
        $group->people()->attach($handle, ['role' => $role, 'status' => 'active']);
    }
    $this->event = ($this->contest)(['group_id' => $group->id]);
    ($this->as)('x')->get("/contest-trials/{$this->event->id}")->assertNotFound();
    $trial = ($this->invite)('tester');
    ($this->as)('tester')->post("/trials/{$trial->id}/start");
    // The public problem was tried in another contest too, which says nothing: everybody knew it
    ($this->at)(1);
    foreach (['tester', 'x'] as $handle) {
        ($this->send)($handle, 'public');
        ($this->send)($handle, 'secret');
    }
    expect(($this->board)())->toBe(['X' => 2]);
    ($this->as)('tester')->get("{$this->event->url()}/problems/secret")->assertInertia(fn ($page) => $page->where('insider', true));

    $other = ($this->contest)(['title' => 'Later', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()]);
    expect(ProblemDraft::insiders([$this->secret->id, $this->public->id], $other->id))->toBe([$this->secret->id => ['author', 'tester']]);
});

test('the staff sees how the trial went, and the author reads the notes', function () {
    $trial = ($this->invite)('tester');
    ($this->as)('tester')->post("/trials/{$trial->id}/start");
    $this->put("/trials/{$trial->id}/problems/secret/note", ['level' => 'easy', 'text' => 'Zebras again']);
    $this->put("/trials/{$trial->id}/problems/public/note", ['level' => null, 'text' => 'Fine']);

    // Who runs the contest does not know the secret problem, so the text of the note stays with those who prepare it
    ($this->as)('staff')->get("/contest-trials/{$this->event->id}")->assertOk()->assertDontSee('Zebra')->assertInertia(fn ($page) => $page->component('trials/Manage')
        ->where('problems.0.title', null)->where('problems.1.title', 'Known')->where('trials.0.notes.0', ['level' => 'easy', 'text' => ''])->where('trials.0.notes.1.text', 'Fine'));
    ($this->as)('author')->get("/workshop/{$this->draft->id}")->assertOk()->assertInertia(fn ($page) => $page->has('testers', 1)->where('testers.0.note.text', 'Zebras again')->where('testers.0.cell.state', 'none'));
    $this->get("/contest-trials/{$this->event->id}")->assertNotFound();
});

test('a trial is judged like the contest', function () {
    $trial = ($this->invite)('tester');
    ($this->as)('tester')->post("/trials/{$trial->id}/start");
    $this->post("/trials/{$trial->id}/problems/secret", ['code' => 'print(1)', 'language' => 'python']);
    app()->call([new JudgeTrialTry($try = TrialTry::sole()), 'handle']);
    expect($try->refresh()->only(['status', 'result', 'oj_response']))->toBe(['status' => 'done', 'result' => 'succeeded', 'oj_response' => 'Passed the sample tests'])
        ->and(Submission::count())->toBe(0);
});

test('after the end everybody reads the explanations, and practises what is left', function () {
    $url = "{$this->event->url()}/explanations";
    ($this->enter)('x', 'y');
    ($this->as)('x')->get($url)->assertRedirect($this->event->url());
    // The staff writes for the public problem now. The other one is a secret for them too
    ($this->as)('staff')->get($url)->assertOk()->assertDontSee('Zebra')->assertInertia(fn ($page) => $page->where('problems.0.title', null)->where('problems.1.text', ''));
    $this->put("{$url}/secret", ['text' => 'x'])->assertNotFound();
    $this->put("{$url}/public", ['text' => 'Count **them**.'])->assertSessionHasNoErrors();
    // To save the form of the contest keeps it
    $this->put($this->event->url(), ['title' => 'Open Cup', 'starts_at' => $this->start->toIso8601String(), 'ends_at' => $this->start->copy()->addHours(2)->toIso8601String(), 'freeze_minutes' => 30, 'problems' => ['public', 'secret']])->assertSessionHasNoErrors();
    $this->put($this->event->url(), ['title' => 'Open Cup', 'starts_at' => $this->start->toIso8601String(), 'ends_at' => $this->start->copy()->addHours(2)->toIso8601String(), 'freeze_minutes' => 30, 'problems' => ['secret', 'public']])->assertSessionHasNoErrors();
    ($this->as)('x')->put("{$url}/public", ['text' => 'Mine'])->assertForbidden();

    ($this->at)(10);
    ($this->send)('x', 'secret');
    ($this->send)('y', 'secret', right: false);
    // Not even who solved it, while others still try
    ($this->as)('x')->get('/problems/secret')->assertInertia(fn ($page) => $page->where('explanation', null));
    $this->get($url)->assertRedirect($this->event->url());

    ($this->at)(121);
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('contests/Explanations')->where('problems.0.main.code', 'print("the main one")')
        ->where('problems.0.html', fn ($html) => str_contains($html, '<strong>zebras</strong>'))->where('problems.1.html', fn ($html) => str_contains($html, '<strong>them</strong>'))
        ->where('problems.0.mine', 'contest')->where('problems.1.mine', null)->where('problems.1.text', null)->where('problems.1.main', null)
        // The results are still hidden
        ->where('problems.0.solvers', null));
    ($this->as)('staff')->post("{$this->event->url()}/reveal");
    ($this->send)('y', 'secret');
    ($this->as)('y')->get($url)->assertInertia(fn ($page) => $page->where('problems.0.mine', 'practice')->where('problems.0.solvers', 1)->where('problems.0.tried', 2));
    // Practice changes nothing
    expect(($this->board)())->toBe(['X' => 1, 'Y' => 0]);
    $this->get('/problems/secret')->assertInertia(fn ($page) => $page->where('explanation', fn ($html) => str_contains($html, 'zebras')));

    // In another contest it is a riddle again
    ($this->contest)(['title' => 'Again', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()]);
    $this->get($url)->assertInertia(fn ($page) => $page->where('problems.0.isLocked', true)->where('problems.0.html', '')->where('problems.0.main', null));
});

const COUNT_PAIRS = <<<'PY'
import sys
def solve(n, k, a):
    # how often each number came
    seen = {}
    total = 0
    for x in a:
        total += seen.get(k - x, 0)
        seen[x] = seen.get(x, 0) + 1
    return total
n, k = map(int, input().split())
a = list(map(int, input().split()))
print(solve(n, k, a))
PY;

const COUNT_PAIRS_RENAMED = <<<'PY'
def answer(size, goal, items):
    counter = {}

    result = 0
    for item in items:   # changed
        result += counter.get(goal - item, 0)
        counter[item] = counter.get(item, 0) + 1
    return result

size, goal = map(int, input().split())
items = list(map(int, input().split()))
print(answer(size, goal, items))
PY;

const COUNT_PAIRS_SORTED = <<<'PY'
from bisect import bisect_left, bisect_right
n, k = [int(v) for v in input().split()]
numbers = sorted(int(v) for v in input().split())
answer, i = 0, 0
while i < n:
    other = k - numbers[i]
    low = max(i + 1, bisect_left(numbers, other))
    high = bisect_right(numbers, other)
    if high > low:
        answer += high - low
    i += 1
print(answer)
PY;

test('names, spaces and comments do not hide a copy, and another way is not one', function () {
    $service = app(CodeSimilarity::class);
    expect($service->compare([1 => COUNT_PAIRS, 2 => COUNT_PAIRS_RENAMED, 3 => COUNT_PAIRS_SORTED], '', 'python'))->toBe([[1, 2, 1.0]])
        // Short code is written the same way by everybody
        ->and($service->compare([1 => "n = int(input())\nprint(n * 2)", 2 => "x = int(input())\nprint(x * 2)"], '', 'python'))->toBe([])
        // What everybody was given is no copy
        ->and($service->compare([1 => COUNT_PAIRS, 2 => COUNT_PAIRS_RENAMED], COUNT_PAIRS, 'python'))->toBe([])
        ->and($service->compare([1 => "\xff\xfe", 2 => ''], '', 'cpp'))->toBe([]);
    [$first, $second] = CodeSimilarity::sharedLines(COUNT_PAIRS, COUNT_PAIRS_RENAMED, 'python');
    expect($first)->not->toContain(1)->toContain(2, 7, 12)->and($second)->toContain(1, 6, 12);

    $c = "#include <cstdio>\nint main(){int n;scanf(\"%d\",&n);int s=0;for(int i=0;i<n;i++){int x;scanf(\"%d\",&x);if(x%2==0)s+=x;else s-=1;}printf(\"%d\",s);}";
    $cpp = "// mine\n#include <bits/stdc++.h>\nusing namespace std;\nint main()\n{\n  int count;\n  scanf(\"%d\", &count);\n  int sum = 0;\n  for (int j = 0; j < count; j++)\n  {\n    int y;\n    scanf(\"%d\", &y);\n    if (y % 2 == 0) sum += y;\n    else sum -= 1;\n  }\n  printf(\"%d\", sum);\n}";
    expect($service->compare([1 => $c, 2 => $cpp], '', 'cpp'))->toBe([[1, 2, 1.0]]);
});

test('only the staff sees similar solutions, and can stop one from counting', function () {
    $url = $this->event->url();
    ($this->enter)('x', 'y', 'z');
    ($this->at)(10);
    $first = ($this->send)('x', 'secret', COUNT_PAIRS);
    ($this->at)(20);
    $copy = ($this->send)('y', 'secret', COUNT_PAIRS_RENAMED);
    $other = ($this->send)('z', 'secret', COUNT_PAIRS_SORTED);
    ($this->send)('z', 'public', COUNT_PAIRS);

    ($this->as)('staff')->get("{$url}/similar")->assertOk()->assertInertia(fn ($page) => $page->component('contests/Similar')->has('pairs', 1)
        ->where('pairs.0.score', 100)->where('pairs.0.same', false)->where('pairs.0.problem', 0)->where('pairs.0.solutions.0.name', 'X')->where('pairs.0.solutions.1.minutes', 20));
    $this->get("{$url}/similar/{$first->id}/{$copy->id}")->assertOk()->assertInertia(fn ($page) => $page->component('contests/Pair')->where('place', 0)->where('solutions.1.name', 'Y')->has('solutions.1.shared'));
    $this->get("{$url}/similar/{$first->id}/{$first->id}")->assertNotFound();
    foreach (["{$url}/similar", "{$url}/similar/{$first->id}/{$copy->id}"] as $page) {
        ($this->as)('x')->get($page)->assertForbidden();
    }
    $this->patch("{$url}/submissions/{$copy->id}", ['voided' => true])->assertForbidden();

    expect(($this->board)())->toBe(['Z' => 2, 'X' => 1, 'Y' => 1]);
    ($this->as)('staff')->patch("{$url}/submissions/{$copy->id}", ['voided' => true])->assertSessionHasNoErrors();
    expect(($this->board)())->toBe(['Z' => 2, 'X' => 1])->and($this->people['y']->notifications()->sole()->type)->toBe('contest_void');
    ($this->as)('y')->get("{$url}/submissions")->assertInertia(fn ($page) => $page->where('submissions.data.0.voided', true));
    ($this->as)('staff')->get("{$url}/similar")->assertInertia(fn ($page) => $page->where('pairs.0.solutions.1.voided', true)->where('pairs.0.solutions.0.voided', false));
    $this->patch("{$url}/submissions/{$copy->id}", ['voided' => false]);
    expect(($this->board)()['Y'])->toBe(1)->and($this->people['y']->notifications()->count())->toBe(1);

    // What was not sent in this contest is not its business
    $practice = Submission::factory()->create(['owner_id' => 'x', 'problem_id' => $this->public->id]);
    $this->patch("{$url}/submissions/{$practice->id}", ['voided' => true])->assertNotFound();
});

test('a coach has no say about solutions of people who are not in the contest', function () {
    $group = Group::create(['name' => 'Club', 'membership' => 'open', 'owner_id' => 'z']);
    foreach (['z' => 'admin', 'x' => 'member'] as $handle => $role) {
        $group->people()->attach($handle, ['role' => $role, 'status' => 'active']);
    }
    $this->event = ($this->contest)(['group_id' => $group->id, 'user_id' => 'z']);
    ($this->at)(5);
    // "y" solves it from the page of the problem, and knows nothing of this community
    [$mine, $other] = [($this->send)('x', 'public'), ($this->send)('y', 'public')];
    $url = $this->event->url();
    ($this->as)('z')->patch("{$url}/submissions/{$other->id}", ['voided' => true])->assertNotFound();
    $this->get("{$url}/similar/{$mine->id}/{$other->id}")->assertNotFound();
    expect($other->refresh()->voided_at)->toBeNull()->and($this->people['y']->notifications()->count())->toBe(0);
    $this->patch("{$url}/submissions/{$mine->id}", ['voided' => true])->assertSessionHasNoErrors();
    expect($mine->refresh()->voided_at)->not->toBeNull();
});

test('to delete a contest changes nothing in another one', function () {
    $group = Group::create(['name' => 'Club', 'membership' => 'open', 'owner_id' => 'staff']);
    foreach (['staff' => 'admin', 'x' => 'member', 'y' => 'member'] as $handle => $role) {
        $group->people()->attach($handle, ['role' => $role, 'status' => 'active']);
    }
    $theirs = ($this->contest)(['title' => 'Club contest', 'group_id' => $group->id]);
    ($this->enter)('x');
    ($this->at)(5);
    ($this->send)('x', 'public');
    ($this->as)('staff')->delete($this->event->url())->assertSessionHasNoErrors();
    ContestBoard::forget($theirs->id);
    expect(app(ContestBoard::class)->rows($theirs))->toBe([]);
});
