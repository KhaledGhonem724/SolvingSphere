<?php

use App\Jobs\SyncLinkedAccount;
use App\Models\ExternalProblem;
use App\Models\ExternalSolve;
use App\Models\LinkedAccount;
use App\Models\Problem;
use App\Models\User;
use App\Services\Sources\ProblemCatalog;
use App\Services\UserStats;
use Database\Seeders\ExercismSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function external(string $code = '4A', array $values = []): ExternalProblem
{
    return ExternalProblem::create($values + [
        'website' => 'Codeforces', 'code' => $code, 'title' => "Problem {$code}", 'link' => "https://codeforces.com/problemset/problem/4/{$code}",
        'rating' => 800, 'difficulty' => 'easy', 'tags' => ['math', 'brute force'],
    ]);
}

function accepted(int $id, int $contest, string $index, string $name, string $verdict = 'OK', int $at = 1_700_000_000): array
{
    return ['id' => $id, 'creationTimeSeconds' => $at, 'verdict' => $verdict, 'problem' => ['contestId' => $contest, 'index' => $index, 'name' => $name]];
}

test('guests are sent to log in', function () {
    auth()->logout();
    $this->get('/sources')->assertRedirect('/login');
    $this->post('/sources/accounts')->assertRedirect('/login');
});

test('the lists of the sites are read, and reading them again changes no ids', function () {
    Http::fake([
        'codeforces.com/*' => Http::response(['status' => 'OK', 'result' => ['problems' => [
            ['contestId' => 2000, 'index' => 'B1', 'name' => 'Newer', 'tags' => ['*special', 'dp']],
            ['contestId' => 4, 'index' => 'A', 'name' => 'Watermelon', 'rating' => 800, 'tags' => ['math']],
        ]]]),
        'kenkoooo.com/*/problems.json' => Http::response([
            ['id' => 'abc138_a', 'contest_id' => 'abc138', 'name' => 'Red or Not'], ['id' => 'old_1', 'contest_id' => 'old', 'name' => 'No model'],
        ]),
        'kenkoooo.com/*/problem-models.json' => Http::response(['abc138_a' => ['difficulty' => -848]]),
        'www.hackerearth.com/*/tracks/algorithms/' => Http::response(['topics' => [['slug' => 'searching', 'title' => 'Searching', 'sub_topics' => [
            ['slug' => 'linear', 'title' => 'Linear Search', 'has_problems' => true], ['slug' => 'binary', 'title' => 'Binary Search', 'has_problems' => true], ['slug' => 'none', 'title' => 'None', 'has_problems' => false],
        ]]]]),
        'www.hackerearth.com/*/problems/*' => Http::response(['num_pages' => 1, 'data' => [
            ['title' => 'Mex', 'slug' => 'mex-1', 'p_type_v' => 'algorithm', 'difficulty' => 'easy'], ['title' => 'A game', 'slug' => 'game', 'p_type_v' => 'multiplayer', 'difficulty' => 'easy'],
        ]]),
        'www.hackerearth.com/*' => Http::response(['topics' => []]),
    ]);
    $here = Problem::factory()->create(['problem_handle' => 'mex-1', 'website' => 'HackerEarth']);

    $this->artisan('app:refresh-sources')->assertSuccessful();
    $ids = ExternalProblem::pluck('id', 'code');
    $this->artisan('app:refresh-sources')->assertSuccessful();

    expect(ExternalProblem::pluck('id', 'code')->all())->toBe($ids->all())
        ->and(ExternalProblem::firstWhere('code', '4A'))->difficulty->toBe('easy')->link->toBe('https://codeforces.com/problemset/problem/4/A')
        ->and(ExternalProblem::firstWhere('code', '2000B1'))->difficulty->toBeNull()->tags->toBe(['dp'])
        ->and(ExternalProblem::firstWhere('code', 'abc138_a'))->rating->toBe(18)->difficulty->toBe('easy')
        ->and(ExternalProblem::firstWhere('code', 'old_1')->rating)->toBeNull()
        ->and(ExternalProblem::where('website', 'HackerEarth')->sole())->difficulty->toBe('easy')->problem_id->toBe($here->id)
        ->tags->toBe(['Searching', 'Linear Search', 'Binary Search'])
        ->link->toBe('https://www.hackerearth.com/practice/algorithms/searching/linear/practice-problems/algorithm/mex-1/');
});

test('a site that does not answer keeps its old list', function () {
    external();
    Http::fake(['codeforces.com/*' => Http::response('busy', 503), 'kenkoooo.com/*' => Http::response([]), 'www.hackerearth.com/*' => Http::response('busy', 503)]);

    $this->artisan('app:refresh-sources')->assertFailed();
    expect(ExternalProblem::count())->toBe(1);
});

test('the search uses its filters', function () {
    external('1A', ['title' => 'Trees', 'tags' => ['binary trees'], 'rating' => 1500, 'difficulty' => 'medium']);
    $tree = external('2B', ['title' => 'A tree', 'tags' => ['trees']]);
    external('x_1', ['website' => 'AtCoder', 'title' => 'Other site', 'tags' => null]);
    $this->put("/sources/{$tree->id}/solve");

    $codes = fn (string $query) => collect($this->get("/sources?{$query}")->assertOk()->viewData('page')['props']['problems']['data'])->pluck('code')->all();
    expect($codes(''))->toBe(['2B', '1A'])
        ->and($codes('website=AtCoder'))->toBe(['x_1'])
        ->and($codes('website=Nowhere'))->toBe(['2B', '1A'])
        ->and($codes('tag=trees'))->toBe(['2B'])
        ->and($codes('difficulty=medium'))->toBe(['1A'])
        ->and($codes('title=a+tree'))->toBe(['2B'])
        ->and($codes('title=%25'))->toBe([])
        ->and($codes('state=solved'))->toBe(['2B'])
        ->and($codes('state=todo'))->toBe(['1A'])
        ->and($codes('title[]=x&tag[]=y'))->toBe(['2B', '1A']);
    $this->get('/sources')->assertInertia(fn (Page $page) => $page->where('tags', ['binary trees', 'trees'])->has('accounts', 2));
});

test('adding a found problem gives it one page here', function () {
    $external = external();

    $this->post("/sources/{$external->id}/add")->assertRedirect('/problems/codeforces-4a');
    $this->post("/sources/{$external->id}/add")->assertRedirect('/problems/codeforces-4a');

    $problem = Problem::sole();
    expect($problem)->website->toBe('Codeforces')->statement->toBe('')->canBeJudged()->toBeFalse()
        ->and($problem->tags->pluck('name')->sort()->values()->all())->toBe(['brute force', 'math']);
    $this->get('/problems/codeforces-4a')->assertInertia(fn (Page $page) => $page
        ->where('external.solved', false)->where('external.canSync', true)->where('judgeable', false));
});

test('a link is understood without asking its site', function (string $url, ?array $expected) {
    expect(ProblemCatalog::parse($url))->toBe($expected);
})->with([
    ['https://codeforces.com/problemset/problem/4/A', ['Codeforces', '4A']],
    ['https://codeforces.com/contest/1872/problem/b2?locale=en', ['Codeforces', '1872B2']],
    ['https://atcoder.jp/contests/abc138/tasks/abc138_a', ['AtCoder', 'abc138_a']],
    ['https://leetcode.com/problems/two-sum/', ['LeetCode', 'two-sum']],
    ['https://leetcode.com/problems/two-sum/description/?envType=x', ['LeetCode', 'two-sum']],
    ['https://www.hackerrank.com/challenges/solve-me-first/problem', ['HackerRank', 'solve-me-first']],
    ['https://leetcode.com.evil.test/problems/two-sum/', null],
    ['https://leetcode.com@evil.test/problems/two-sum/', null],
    ['http://leetcode.com/problems/two-sum/', null],
    ['https://leetcode.com/problems/', null],
    ['https://codeforces.com/blog/entry/1', null],
]);

test('a LeetCode link is saved without reading anything', function () {
    Http::fake();

    foreach (['https://leetcode.com/problems/two-sum/', 'https://leetcode.com/problems/two-sum/description/'] as $url) {
        $this->post('/problems/create', ['problem-url' => $url])->assertRedirect('/problems/leetcode-two-sum');
    }

    Http::assertNothingSent();
    expect(Problem::sole())->title->toBe('Two Sum')->link->toBe('https://leetcode.com/problems/two-sum/')->difficulty->toBeNull();
});

test('a Codeforces link outside the list is refused', function () {
    $this->post('/problems/create', ['problem-url' => 'https://codeforces.com/problemset/problem/9999/A'])->assertSessionHasErrors('problem-url');
    expect(Problem::count())->toBe(0);
});

test('a problem can be marked as solved by hand, for one user and without a score', function () {
    $external = external();
    app(ProblemCatalog::class)->add($external);

    $this->put("/sources/{$external->id}/solve");
    $this->put("/sources/{$external->id}/solve");
    expect(ExternalSolve::count())->toBe(1)
        ->and(app(UserStats::class)->for($this->user)['solved_problems'])->toBe(0);
    $this->get('/problems?state=solved')->assertInertia(fn (Page $page) => $page
        ->has('problems.data', 1)->where('userSubmissions.codeforces-4a.result', 'solved'));
    $this->get('/problems?state=todo')->assertInertia(fn (Page $page) => $page->has('problems.data', 0));

    $this->actingAs(User::factory()->create())->get('/problems?state=solved')->assertInertia(fn (Page $page) => $page->has('problems.data', 0));
    $this->delete("/sources/{$external->id}/solve");
    expect(ExternalSolve::count())->toBe(1);

    $this->actingAs($this->user)->delete("/sources/{$external->id}/solve");
    expect(ExternalSolve::count())->toBe(0);
});

test('solved problems are read from Codeforces', function () {
    [$first, $twin, $failed] = [external('4A'), external('1001C', ['title' => 'Shared']), external('5B')];
    $far = external('500C', ['title' => 'Same name']);
    $this->put("/sources/{$first->id}/solve");
    Http::fake(['codeforces.com/api/user.status*' => Http::response(['status' => 'OK', 'result' => [
        accepted(9, 4, 'A', 'Problem 4A', at: 1_700_000_500), accepted(8, 5, 'B', 'Problem 5B', 'WRONG_ANSWER'), accepted(7, 4, 'A', 'Problem 4A'),
        accepted(6, 1002, 'A', 'Shared'), accepted(5, 900, 'A', 'Same name'), ['id' => 4, 'verdict' => 'OK', 'creationTimeSeconds' => 1, 'problem' => ['index' => 'A', 'name' => 'x']],
    ]])]);

    $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => 'some.one'])->assertSessionHasNoErrors();

    $solved = ExternalSolve::where('user_id', $this->user->user_handle)->get()->keyBy('external_problem_id');
    expect($solved->keys()->sort()->values()->all())->toBe([$first->id, $twin->id])
        ->and($solved[$first->id])->verified->toBeTrue()->solved_at->getTimestamp()->toBe(1_700_000_000)
        ->and(LinkedAccount::sole())->status->toBe('done')->cursor->toBe(9);

    // A verified one is not removed by hand, but goes with its account
    $this->delete("/sources/{$first->id}/solve");
    expect(ExternalSolve::count())->toBe(2);
    $this->put("/sources/{$failed->id}/solve");
    $this->delete('/sources/accounts/Codeforces');
    expect(ExternalSolve::sole()->external_problem_id)->toBe($failed->id)->and(LinkedAccount::count())->toBe(0);
});

test('AtCoder is read page by page from where the last sync ended', function () {
    [$a, $b] = [external('abc_a', ['website' => 'AtCoder']), external('abc_b', ['website' => 'AtCoder'])];
    $try = fn (string $problem, int $at, string $result = 'AC') => ['problem_id' => $problem, 'epoch_second' => $at, 'result' => $result];
    Http::fake(fn (Request $request) => Http::response(match ((int) $request['from_second']) {
        0 => array_map(fn ($i) => $try('abc_a', $i, $i === 500 ? 'AC' : 'WA'), range(1, 500)),
        500 => [$try('abc_a', 500), $try('abc_b', 900)],
        900 => [$try('abc_b', 900)],
    }));

    $link = fn () => $this->post('/sources/accounts', ['website' => 'AtCoder', 'handle' => 'some_one']);
    $link();
    expect(ExternalSolve::pluck('external_problem_id')->sort()->values()->all())->toBe([$a->id, $b->id])->and(LinkedAccount::sole()->cursor)->toBe(900);

    $link();
    Http::assertSentCount(3);
    expect(LinkedAccount::sole()->status)->toBe('done');
});

test('a wrong name and a silent site are explained', function (Closure $answer, string $error) {
    Http::fake(['*' => $answer]);
    rescue(fn () => $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => 'nobody']), report: false);

    expect(LinkedAccount::sole())->status->toBe('failed')->error->toBe($error);
})->with([
    [fn () => Http::response(['status' => 'FAILED', 'comment' => 'handle: User with handle nobody not found'], 400), 'There is no user with this name there.'],
    [fn () => Http::response('busy', 503), 'The other site did not answer. Try again later.'],
    [fn () => throw new ConnectionException('refused'), 'The other site did not answer. Try again later.'],
]);

test('names are checked before anything is asked', function (string $website, string $handle) {
    Queue::fake();
    $this->post('/sources/accounts', compact('website', 'handle'))->assertSessionHasErrors();
    Queue::assertNothingPushed();
})->with([['Codeforces', 'a b'], ['Codeforces', 'x&count=1'], ['AtCoder', 'no.dots'], ['LeetCode', 'someone']]);

test('another name replaces the old one and a waiting sync is not queued twice', function () {
    Queue::fake();
    $external = external();
    $link = fn (string $handle) => $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => $handle]);

    $link('first_one');
    $link('first_one');
    Queue::assertPushed(SyncLinkedAccount::class, 1);

    ExternalSolve::create(['user_id' => $this->user->user_handle, 'external_problem_id' => $external->id, 'verified' => true, 'solved_at' => now()]);
    $link('second_one');
    expect(ExternalSolve::count())->toBe(0)->and(LinkedAccount::sole()->handle)->toBe('second_one');
    Queue::assertPushed(SyncLinkedAccount::class, 2);

    // The job of the old name does nothing
    Http::fake();
    app()->call([new SyncLinkedAccount(LinkedAccount::sole(), 'first_one'), 'handle']);
    Http::assertNothingSent();
});

test('Exercism problems are complete, and are judged and edited here', function () {
    $problems = ExercismSeeder::problems();
    expect(array_unique(array_column($problems, 'slug')))->toHaveCount(count($problems))
        ->and(collect($problems)->every(fn ($problem) => count($problem['samples']) === 2 && count($problem['hidden']) >= 3
            && in_array($problem['difficulty'], Problem::DIFFICULTIES, true) && $problem['tags'] && $problem['explanation']))->toBeTrue();

    foreach ([1, 2] as $ignored) {
        app()->call([new ExercismSeeder, 'run'], ['limit' => 1]);
    }
    $problem = Problem::sole();
    expect($problem)->website->toBe('Exercism')->isOwn()->toBeTrue()->canBeJudged()->toBeTrue()
        ->and($problem->hiddenTests())->toHaveCount(count($problems[0]['hidden']));
    $this->get("/problems/{$problem->problem_handle}")->assertOk()->assertSee('exercises\/leap', false);
});

test('a solution can be taken to the page where its site accepts it', function (string $website, string $link, string $submit) {
    $external = external('x', ['website' => $website, 'link' => $link]);
    expect($external->submitUrl())->toBe($submit);
})->with([
    ['Codeforces', 'https://codeforces.com/problemset/problem/1872/B2', 'https://codeforces.com/contest/1872/submit/B2'],
    ['AtCoder', 'https://atcoder.jp/contests/abc138/tasks/abc138_a', 'https://atcoder.jp/contests/abc138/submit?taskScreenName=abc138_a'],
    ['LeetCode', 'https://leetcode.com/problems/two-sum/', 'https://leetcode.com/problems/two-sum/'],
]);

test('a HackerEarth problem that cannot be read is not added', function () {
    Http::fake(['*' => Http::response('gone', 500)]);
    $external = external('mex-1', ['website' => 'HackerEarth', 'link' => 'https://www.hackerearth.com/practice/algorithms/searching/linear/practice-problems/algorithm/mex-1/']);

    $this->from('/sources')->post("/sources/{$external->id}/add")->assertRedirect('/sources')->assertSessionHas('error');
    expect(Problem::count())->toBe(0);
});
