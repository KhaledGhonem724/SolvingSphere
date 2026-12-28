<?php

use App\Jobs\CheckDraft;
use App\Models\Authority;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Services\Arena\Judge;
use App\Services\Arena\Languages;
use App\Services\ContestBoard;
use App\Services\Workshop\DraftCheck;
use Illuminate\Support\Facades\Queue;

/*
| The problem of these tests: count the pairs of numbers whose sum is k. Its programs are in JavaScript, which starts fastest.
*/

beforeEach(function () {
    $this->people = collect(['author', 'other', 'reader', 'second', 'player', 'stranger'])
        ->mapWithKeys(fn ($handle) => [$handle => User::factory()->create(['user_handle' => $handle, 'name' => ucfirst($handle)])]);
    $this->group = Group::create(['name' => 'Club', 'membership' => 'apply', 'owner_id' => 'author']);
    foreach (['author' => 'admin', 'other' => 'coach', 'player' => 'member'] as $handle => $role) {
        $this->group->people()->attach($handle, ['role' => $role, 'status' => 'active']);
    }
    $this->as = fn (string $handle) => $this->actingAs($this->people[$handle]);

    $read = "const [n, k] = readline().split(' ').map(Number); const a = readline().split(' ').map(Number);\n";
    $code = fn (string $name, string $kind, string $code) => ['name' => $name, 'kind' => $kind, 'language' => 'javascript', 'code' => $read.$code];
    $this->fields = [
        'title' => 'Zebra pairs', 'statement' => 'Count the pairs with the sum k.', 'difficulty' => 'easy', 'tags' => ['Hashing'], 'explanation' => 'Use a map.',
        'time_limit' => '0.5', 'memory_limit' => '256', 'compare' => 'lines',
        'samples' => [['input' => "4 5\n1 4 2 3"], ['input' => "1 2\n1"]],
        'manual' => [['input' => "2 0\r\n0 0  "]],
        'script' => "# seed, size\nsmall [1..8] 5\nbig 9 20000",
        'stress' => 'small [100..130] 6',
        'programs' => [
            'generator' => ['language' => 'javascript', 'code' => <<<'JS'
                const [kind, seed, size] = readline().split(' '); let x = Number(seed) + 7;
                const next = () => (x = (x * 48271) % 2147483647);
                const a = Array.from({ length: Number(size) }, () => (kind === 'big' ? next() % 1000000 : next() % 4));
                console.log(a.length + ' ' + (kind === 'big' ? 1000000 : 3)); console.log(a.join(' '));
                JS],
            'validator' => ['language' => 'javascript', 'code' => <<<'JS'
                const lines = []; for (let l = readline(); l !== null; l = readline()) lines.push(l);
                const whole = (s, low, high) => /^-?\d{1,10}$/.test(s) && Number(s) >= low && Number(s) <= high;
                const [first, second] = [(lines[0] ?? '').split(' '), (lines[1] ?? '').split(' ')];
                if (lines.length !== 2) console.log('There must be 2 lines');
                else if (first.length !== 2 || !whole(first[0], 1, 200000) || !whole(first[1], 0, 1000000000)) console.log('The first line is wrong');
                else if (second.length !== Number(first[0]) || !second.every((s) => whole(s, 0, 1000000000))) console.log('The numbers are wrong');
                else console.log('OK');
                JS],
            'checker' => null,
        ],
        'solutions' => [
            $code('Without equal numbers', 'wrong', 'const s = new Set(a); let c = 0; for (const x of s) if (s.has(k - x) && x < k - x) c++; print(c);'),
            $code('With a map', 'main', 'const m = new Map(); let c = 0; for (const x of a) { c += m.get(k - x) ?? 0; m.set(x, (m.get(x) ?? 0) + 1); } print(c);'),
            $code('Two loops', 'slow', 'let c = 0; for (let i = 0; i < n; i++) for (let j = 0; j < i; j++) if (a[i] + a[j] === k) c++; print(c);'),
        ],
    ];
    $this->make = function (array $change = []) {
        ($this->as)('author')->post('/workshop', ['title' => 'Zebra pairs'])->assertRedirect();
        $draft = ProblemDraft::latest('id')->first();
        $this->put("/workshop/{$draft->id}", array_replace_recursive($this->fields, $change))->assertSessionHasNoErrors();

        return $draft->fresh();
    };
    /** As if a check passed. */
    $this->pass = function (ProblemDraft $draft) {
        $draft->problem->update(['testcases' => json_encode([['input' => "4 5\n1 4 2 3\n", 'output' => "2\n"]])]);
        $draft->forceFill(['passed_hash' => $draft->contentHash()])->save();

        return $draft->fresh();
    };
    $this->contest = fn (Problem $problem, array $change = []) => tap($this->group->events()->create($change + [
        'type' => 'contest', 'title' => 'Cup', 'user_id' => 'author', 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(3),
    ]), fn ($event) => $event->problems()->attach($problem->id, ['position' => 0]));
});

test('a problem goes through the whole check', function () {
    $draft = ($this->make)();
    expect($draft->state())->toBe('draft')->and($draft->missing())->toBe([])->and($draft->solutions[0]['kind'])->toBe('main')
        ->and($draft->manual)->toBe([['input' => "2 0\n0 0\n"]]);
    $this->post("/workshop/{$draft->id}/check")->assertSessionHasNoErrors();

    $draft = $draft->fresh();
    $report = $draft->report;
    expect($report['error'])->toBeNull()->and($report['passed'])->toBeTrue()->and($draft->state())->toBe('checked')
        ->and(array_column($report['tests'], 'from'))->toBe(['sample', 'sample', 'manual', ...array_fill(0, 9, 'script')])
        ->and(array_map(fn ($row) => [$row['name'], $row['good']], $report['solutions']))
        ->toBe([['With a map', true], ['Without equal numbers', true], ['Two loops', true]])
        ->and(array_column($report['solutions'][2]['cells'], 'is'))->toBe([...array_fill(0, 11, 'ok'), 'time'])
        ->and(array_column($report['solutions'][1]['cells'], 'is'))->toContain('ok')->toContain('wrong')->not->toContain('skipped')
        ->and($report['stress']['count'])->toBeGreaterThan(20);

    $problem = $draft->problem;
    expect($problem->sampleTests())->toBe([['input' => "4 5\n1 4 2 3\n", 'output' => "2\n"], ['input' => "1 2\n1\n", 'output' => "0\n"]])
        ->and($problem->countHiddenTests())->toBe(10)->and($problem->hiddenTests()[0])->toBe(['input' => "2 0\n0 0\n", 'output' => "1\n"]);
    $this->get("/workshop/{$draft->id}/tests/1")->assertJsonPath('output.text', "2\n");
    $this->get("/workshop/{$draft->id}/tests/12")->assertJsonPath('input.cut', true);
    $this->get("/workshop/{$draft->id}/tests/13")->assertNotFound();

    // Everybody solves it once it is published, on these tests, and the judge stops where an answer fails
    $this->post("/workshop/{$draft->id}/publish")->assertRedirect('/problems/zebra-pairs');
    ($this->as)('stranger')->post('/problems/zebra-pairs/submissions/create', ['language' => 'javascript', 'code' => $draft->solutions[0]['code']])->assertSessionHasNoErrors();
    ($this->as)('player')->post('/problems/zebra-pairs/submissions/create', ['language' => 'javascript', 'code' => $draft->solutions[1]['code']]);
    [$right, $wrong] = Submission::orderBy('id')->get();
    expect($right->oj_response)->toBe('Passed all the tests')->and($wrong->oj_response)->toBe('Wrong answer on a hidden test')
        ->and(array_column($wrong->judge_results, 'skipped'))->toHaveCount(9);
    $this->get('/problems/zebra-pairs')->assertInertia(fn ($page) => $page->where('hiddenTests', 10)->where('explanation', null));

    // What matters changed, so it has to be checked again
    ($this->as)('author')->put("/workshop/{$draft->id}", ['time_limit' => '2'] + $this->fields);
    expect($draft->fresh()->state())->toBe('draft');
});

test('the check says what is wrong', function (array $change, string $message, string $detail = '') {
    $language = $change['programs']['generator']['language'] ?? 'javascript';
    if (! in_array($language, Languages::available(), true)) {
        $this->markTestSkipped("The tools of {$language} are not on this computer.");
    }
    $draft = ($this->make)($change);
    $this->post("/workshop/{$draft->id}/check")->assertSessionHasNoErrors();
    $draft = $draft->fresh();
    expect($draft->report['error']['message'] ?? null)->toBe($message)->and($draft->report['error']['detail'])->toContain($detail)
        ->and($draft->state())->toBe('draft')->and($draft->problem->sampleTests())->toBe([]);
})->with([
    'two equal tests' => [['manual' => [['input' => "1 2\n1"]]], 'Test {n} is the same as test {m}.'],
    'random every time' => [['programs' => ['generator' => ['code' => "readline(); print('1 2'); print(Math.floor(Math.random() * 1e9))"]]],
        'The generator gives another test each time for the line "{line}". Take the seed of the random numbers from the line.'],
    'the seed is not used' => [['programs' => ['generator' => ['code' => "readline(); print('1 2'); print(5)"]]], 'Test {n} is the same as test {m}.', 'small 2 5'],
    'against the statement' => [['samples' => [['input' => "3 5\n1 4"]]], 'The validator refuses test {n}.', 'The numbers are wrong'],
    'a lazy validator' => [['programs' => ['validator' => ['code' => "print('OK')"]]],
        'The validator says OK to an input that is broken on purpose. It must refuse what the statement does not allow.', 'An empty input'],
    'the main one stops' => [['solutions' => [1 => ['code' => 'nothing()']]], 'The main solution does not finish test {n}.', 'nothing'],
    'the wrong one is right' => [['solutions' => [0 => ['code' => "const [n, k] = readline().split(' ').map(Number); const a = readline().split(' ').map(Number); let c = 0; for (let i = 0; i < n; i++) for (let j = 0; j < i; j++) if (a[i] + a[j] === k) c++; print(c);"]], 'script' => 'small [1..8] 5'],
        'Not every solution does what you say about it. Look at the table.'],
    'the slow one is not slow' => [['script' => 'small [1..8] 5'], 'Not every solution does what you say about it. Look at the table.'],
    'does not compile' => [['programs' => ['generator' => ['language' => 'cpp', 'code' => 'int main() { return x; }']]], 'The generator does not compile.', 'x'],
]);

test('two right solutions must agree on small tests', function () {
    // It forgets the numbers that are next to each other, and every test of the script has one number
    $code = "const [n, k] = readline().split(' ').map(Number); const a = readline().split(' ').map(Number); let c = 0; for (let i = 0; i < n; i++) for (let j = 0; j < i - 1; j++) if (a[i] + a[j] === k) c++; print(c);";
    $draft = ($this->make)(['script' => 'small 1 1', 'samples' => [['input' => "1 1\n1"], ['input' => "1 2\n2"]], 'manual' => [['input' => "1 3\n1"]],
        'solutions' => [2 => ['name' => 'Off by one', 'kind' => 'right', 'code' => $code]]]);
    $this->post("/workshop/{$draft->id}/check");
    $report = $draft->fresh()->report;
    expect($report['error']['message'])->toBe('"{a}" and "{b}" give different answers for a small test, so one of them is wrong.')
        ->and($report['error']['values'])->toBe(['a' => 'With a map', 'b' => 'Off by one'])->and($report['stress']['input'])->toStartWith('6 3');
});

test('a checker decides when there are many right answers', function () {
    // Print any number of the list that is bigger than k, or -1
    $checker = <<<'JS'
        const [a, b, c] = readline().split(' ').map(Number); const lines = (n) => Array.from({ length: n }, () => readline());
        const [input, right, given] = [lines(a), lines(b), lines(c)];
        const k = Number(input[0].split(' ')[1]); const all = input[1].split(' ');
        if (given.length !== 1) print('One line, please');
        else if (right[0] === '-1') print(given[0] === '-1' ? 'OK' : 'There is none');
        else print(all.includes(given[0]) && Number(given[0]) > k ? 'OK' : 'Not such a number');
        JS;
    $read = "const [n, k] = readline().split(' ').map(Number); const a = readline().split(' ').map(Number);\n";
    $draft = ($this->make)(['compare' => 'checker', 'programs' => ['checker' => ['language' => 'javascript', 'code' => $checker]], 'script' => 'small [1..9] 5', 'stress' => 'small [50..60] 4',
        'solutions' => [
            ['name' => 'The first', 'kind' => 'main', 'code' => $read.'print(a.find((x) => x > k) ?? -1)'],
            ['name' => 'The last', 'kind' => 'right', 'code' => $read.'print(a.reverse().find((x) => x > k) ?? -1)'],
            ['name' => 'Forgets -1', 'kind' => 'wrong', 'code' => $read.'print(Math.max(...a))'],
        ]]);
    expect($draft->cannotStart())->toBe([]);
    $this->post("/workshop/{$draft->id}/check");
    $draft = $draft->fresh();
    expect($draft->report['error'])->toBeNull()->and($draft->isChecked())->toBeTrue();
    $this->post("/workshop/{$draft->id}/publish");
    ($this->as)('stranger')->post('/problems/zebra-pairs/submissions/create', ['language' => 'javascript', 'code' => $draft->solutions[1]['code']]);
    ($this->as)('stranger')->post('/problems/zebra-pairs/submissions/create', ['language' => 'javascript', 'code' => $draft->solutions[2]['code']]);
    expect(Submission::orderBy('id')->pluck('result')->all())->toBe(['succeeded', 'failed'])
        ->and(json_encode($this->get('/problems/zebra-pairs')->assertOk()->viewData('page')))->not->toContain('Not such a number');

    // One that falls over nonsense would leave answers without a result
    $draft = ($this->make)(['compare' => 'checker', 'programs' => ['checker' => ['language' => 'javascript', 'code' => "print('OK')"]]]);
    $this->post("/workshop/{$draft->id}/check");
    expect($draft->fresh()->report['error']['message'])->toBe('The checker says OK to an answer that is nonsense.');
});

test('nobody finds a secret problem before its contest starts', function () {
    Queue::fake();
    $staff = Role::create(['name' => 'Staff', 'description' => '']);
    $staff->authorities()->attach([Authority::create(['name' => 'manage_problems', 'description' => ''])->id, Authority::create(['name' => 'basic_admin', 'description' => ''])->id]);
    $this->people['stranger']->forceFill(['role_id' => $staff->id])->save();
    $draft = ($this->pass)(($this->make)());
    $handle = $draft->problem->problem_handle;
    expect($handle)->not->toContain('zebra');
    $event = ($this->contest)($draft->problem);

    $sees = function (string $who, string $url) {
        $response = ($this->as)($who)->get($url);

        return $response->isOk() && str_contains($response->getContent(), 'Zebra');
    };
    $pages = ['/problems', '/problems?title=zebra', "/problems/{$handle}", '/problem-search?q=zebra', "/problem-picker?handles[]={$handle}", '/problem-picker?q=zebra', '/search?q=zebra',
        "/staff/problems/{$handle}/edit", "/workshop/{$draft->id}", "/workshop/{$draft->id}/tests/1", '/workshop', '/dashboard', $event->url(), "{$event->url()}/problems/{$handle}", "{$event->url()}/scoreboard",
        "{$event->url()}/edit", "/groups/{$this->group->id}?tab=events", "/problems/{$handle}/submissions/create"];
    foreach (['other', 'player', 'stranger'] as $who) {
        foreach ($pages as $page) {
            expect($sees($who, $page))->toBeFalse("{$who} sees it on {$page}");
        }
    }
    ($this->as)('stranger')->get('/problem-tags')->assertDontSee('Hashing');
    ($this->as)('stranger')->post("/problems/{$handle}/submissions/create", ['language' => 'javascript', 'code' => 'print(1)'])->assertNotFound();
    ($this->as)('stranger')->put("/workshop/{$draft->id}", $this->fields)->assertNotFound();
    $this->post("/workshop/{$draft->id}/reviewers", ['user' => 'stranger'])->assertNotFound();

    // Who prepares it reads it there, and another coach only knows that there is something
    ($this->as)('author')->get($event->url())->assertInertia(fn ($page) => $page->where('contest.problems.0.title', 'Zebra pairs')->where('contest.problems.0.workshop', $draft->id));
    ($this->as)('other')->get($event->url())->assertInertia(fn ($page) => $page->where('contest.problems.0.title', null)->where('contest.problems.0.workshop', null));
    ($this->as)('player')->get($event->url())->assertInertia(fn ($page) => $page->where('contest.problems', []));

    $this->travel(61)->minutes();
    foreach (['/problems', '/search?q=zebra', "/problems/{$handle}", $event->url(), "{$event->url()}/problems/{$handle}"] as $page) {
        expect($sees('player', $page))->toBeTrue("the player does not see it on {$page}");
    }
    expect($sees('stranger', "/workshop/{$draft->id}"))->toBeFalse();

    // What somebody answered stays, also without the contest
    ($this->as)('player')->post("/problems/{$handle}/submissions/create", ['language' => 'javascript', 'code' => 'print(1)'])->assertSessionHasNoErrors();
    $event->delete();
    expect($sees('player', "/problems/{$handle}"))->toBeTrue();
});

test('only those who prepare a secret problem put it in a contest', function () {
    $draft = ($this->make)();
    $handle = $draft->problem->problem_handle;
    $form = fn (array $change = []) => $change + ['type' => 'contest', 'title' => 'Cup', 'starts_at' => now()->addHour()->toIso8601String(), 'ends_at' => now()->addHours(3)->toIso8601String(), 'problems' => [$handle]];
    $url = "/groups/{$this->group->id}/events";

    ($this->as)('author')->post($url, $form())->assertSessionHasErrors(['problems' => 'One of the secret problems did not pass its check yet. Run the check in the workshop first.']);
    ($this->pass)($draft);
    // The same answer as for something that does not exist
    ($this->as)('other')->post($url, $form())->assertSessionHasErrors(['problems' => 'Problem does not exist in the database.']);
    ($this->as)('author')->post($url, $form(['type' => 'assignment']))->assertSessionHasErrors(['problems' => 'Problem does not exist in the database.']);
    expect(GroupEvent::count())->toBe(0);

    ($this->as)('author')->get("{$url}/create?type=contest")->assertInertia(fn ($page) => $page->where('secret.0.title', 'Zebra pairs')->where('secret.0.state', 'checked'));
    ($this->as)('author')->post($url, $form())->assertSessionHasNoErrors();
    $event = GroupEvent::sole();
    // Another coach can change the contest without losing it
    ($this->as)('other')->get("{$event->url()}/edit")->assertInertia(fn ($page) => $page->where('event.problems', [$handle])->where('secret.0.title', null));
    ($this->as)('other')->put($event->url(), $form(['title' => 'Big cup']))->assertSessionHasNoErrors();
    expect($event->fresh()->title)->toBe('Big cup')->and($event->allProblems()->count())->toBe(1);
    ($this->as)('author')->post("/workshop/{$draft->id}/publish")->assertSessionHasErrors('publish');
    ($this->as)('author')->delete("/workshop/{$draft->id}")->assertSessionHas('error');
});

test('two people approve a problem before it is ready', function () {
    $draft = ($this->make)();
    $invite = fn (string $who) => ($this->as)('author')->post("/workshop/{$draft->id}/reviewers", ['user' => $who]);
    $invite('nobody')->assertSessionHasErrors('user');
    $invite('author')->assertSessionHasErrors('user');
    $invite('reader')->assertSessionHasNoErrors();
    $invite('second');
    $notice = $this->people['reader']->notifications()->sole();
    expect($notice->type)->toBe('review_request')->and(json_encode($notice->data))->not->toContain('Zebra');

    $review = fn (string $who, array $data) => ($this->as)($who)->put("/workshop/{$draft->id}/review", $data);
    $review('reader', ['approve' => true, 'note' => ''])->assertSessionHasErrors('approve');
    ($this->pass)($draft);
    $review('reader', ['approve' => true, 'note' => 'Good'])->assertSessionHasNoErrors();
    ($this->as)('reader')->get("/workshop/{$draft->id}")->assertInertia(fn ($page) => $page->where('isAuthor', false)->where('reviewers.0.approved', true)->where('state', 'checked'));
    $this->put("/workshop/{$draft->id}", $this->fields)->assertForbidden();
    $this->post("/workshop/{$draft->id}/publish")->assertForbidden();
    ($this->as)('author')->put("/workshop/{$draft->id}/review", ['approve' => true])->assertForbidden();
    $review('second', ['approve' => true]);
    expect($draft->fresh()->state())->toBe('ready');

    // They approved another text
    ($this->as)('author')->put("/workshop/{$draft->id}", ['statement' => 'Count them.'] + $this->fields);
    expect($draft->fresh()->state())->toBe('checked')->and($draft->fresh()->approvals())->toBe(0);
});

test('who knew a problem before gets no points for it', function () {
    $draft = ($this->pass)(($this->make)());
    $draft->reviewers()->attach('player');
    ($this->as)('player')->get("/workshop/{$draft->id}")->assertOk();
    ($this->as)('author')->delete("/workshop/{$draft->id}/reviewers/player")->assertSessionHasNoErrors();
    ($this->as)('player')->get("/workshop/{$draft->id}")->assertNotFound();

    $event = ($this->contest)($draft->problem);
    $this->travel(90)->minutes();
    foreach (['player', 'other'] as $who) {
        Submission::factory()->create(['owner_id' => $who, 'problem_id' => $draft->problem_id, 'status' => 'done', 'result' => 'succeeded', 'oj_response' => 'x', 'created_at' => now()]);
    }
    expect(array_column(app(ContestBoard::class)->rows($event), 'name'))->toBe(['Other']);
    ($this->as)('player')->get("{$event->url()}/problems/{$draft->problem->problem_handle}")->assertInertia(fn ($page) => $page->where('insider', true));

    // With one of a team, nobody in it gets them
    $team = $this->group->teams()->create(['name' => 'Ants', 'captain_id' => 'other']);
    $event->update(['for_teams' => true]);
    $event->entries()->create(['team_id' => $team->id, 'name' => 'Ants'])->setPlayers(['other', 'player']);
    ContestBoard::forget($event->id);
    expect(app(ContestBoard::class)->rows($event->fresh())[0]['solved'])->toBe(0);
});

test('coaches and staff write in the workshop, and a check can be stopped', function () {
    Queue::fake();
    ($this->as)('player')->post('/workshop', ['title' => 'x'])->assertForbidden();
    ($this->as)('stranger')->get('/workshop')->assertInertia(fn ($page) => $page->where('mayWrite', false)->where('drafts', []));
    ($this->as)('other')->post('/workshop', ['title' => 'Mine'])->assertRedirect();
    $draft = ProblemDraft::sole();
    expect($draft->missing())->toBe(['statement', 'difficulty', 'samples', 'validator', 'main', 'tests', 'second', 'wrong', 'stress']);
    $this->post("/workshop/{$draft->id}/check")->assertSessionHasErrors('check');
    $this->delete("/workshop/{$draft->id}")->assertRedirect('/workshop');
    expect(Problem::withoutGlobalScopes()->count())->toBe(0);

    $draft = ($this->make)();
    $this->post("/workshop/{$draft->id}/check");
    $old = $draft->fresh()->check_id;
    expect($draft->fresh()->state())->toBe('checking');
    Queue::assertPushed(CheckDraft::class, 1);
    $this->delete("/workshop/{$draft->id}/check");
    expect($draft->fresh()->state())->toBe('draft');
    // The job that waits finds that nobody needs it
    (new CheckDraft($draft->id, $old))->handle(app(DraftCheck::class));
    expect($draft->fresh()->report)->toBeNull();
    Queue::assertPushed(CheckDraft::class, 1);
});

test('a line of the script can make many tests', function () {
    expect(DraftCheck::expand("a [1..3]\n\n# no\n b  "))->toBe(['a 1', 'a 2', 'a 3', 'b'])
        ->and(DraftCheck::expand('[1..2] x [7..8]'))->toBe(['1 x 7', '1 x 8', '2 x 7', '2 x 8'])
        ->and(count(DraftCheck::expand('[1..999999] [1..999999]')))->toBeLessThan(200)
        ->and(DraftCheck::clean("1 \r\n2\t\n\n"))->toBe("1\n2\n");
});

test('only reviewers who opened a problem know it, in whatever way they opened it', function () {
    $draft = ($this->pass)(($this->make)());
    $draft->reviewers()->attach(['player', 'reader']);
    $event = ($this->contest)($draft->problem);
    expect(ProblemDraft::insiders([$draft->problem_id], $event->id)[$draft->problem_id])->toBe(['author']);

    ($this->as)('reader')->getJson("/workshop/{$draft->id}/tests/1")->assertOk();
    ($this->as)('author')->delete("/workshop/{$draft->id}/reviewers/reader");
    expect(ProblemDraft::insiders([$draft->problem_id], $event->id)[$draft->problem_id])->toBe(['author', 'reader']);
});

test('people are judged as before until a check of the new way passed', function () {
    $draft = ($this->pass)(($this->make)(['compare' => 'numbers']));
    $near = fn () => app(Judge::class)->matches($draft->problem()->first(), '1.0000000001', '1');
    expect($near())->toBeTrue();

    $checker = ['language' => 'javascript', 'code' => "console.log('OK')"];
    ($this->as)('author')->put("/workshop/{$draft->id}", array_replace_recursive($this->fields, ['compare' => 'checker', 'programs' => ['checker' => $checker]]))->assertSessionHasNoErrors();
    expect($draft->problem()->first()->details['compare'])->toBe('checker')->and($near())->toBeTrue();
    $this->put("/workshop/{$draft->id}", array_replace_recursive($this->fields, ['compare' => 'lines']))->assertSessionHasNoErrors();
    expect($near())->toBeTrue();

    // The check itself uses the new way, and from its end on everybody
    $this->post("/workshop/{$draft->id}/check")->assertSessionHasNoErrors();
    expect($draft->fresh()->report['error'])->toBeNull()->and($draft->fresh()->state())->toBe('checked')->and($near())->toBeFalse();
});

test('staff opens a problem of the workshop when its contests are over, and not before', function () {
    $draft = ($this->pass)(($this->make)());
    $event = ($this->contest)($draft->problem);
    $role = Role::create(['name' => 'Problems', 'description' => '']);
    $role->authorities()->attach(Authority::firstOrCreate(['name' => 'manage_problems'], ['description' => '']));
    $this->people['stranger']->update(['role_id' => $role->id]);
    $open = fn () => ($this->as)('stranger')->get("/workshop/{$draft->id}");

    $open()->assertNotFound();
    $this->travelTo($event->starts_at->copy()->addMinutes(5));
    $open()->assertNotFound();
    $this->travelTo($event->ends_at->copy()->addMinute());
    $this->get("/staff/problems/{$draft->problem->problem_handle}/edit")->assertRedirect("/workshop/{$draft->id}");
    $open()->assertOk();
    // It will be in another one
    ($this->contest)($draft->problem);
    $open()->assertNotFound();
});

test('a new tag says nothing about a secret problem', function () {
    $draft = ($this->make)(['tags' => ['Centroid decomposition']]);
    foreach (['/problems' => 'allTags.*.name', '/blogs' => 'allTags.*.name', '/blogs/create' => 'tags'] as $page => $names) {
        expect(data_get(($this->as)('player')->get($page)->assertOk()->inertiaPage()['props'], $names))->not->toContain('Centroid decomposition');
    }
    $draft->problem->update(['is_secret' => false]);
    expect(data_get($this->get('/problems')->inertiaPage()['props'], 'allTags.*.name'))->toContain('Centroid decomposition');
});
