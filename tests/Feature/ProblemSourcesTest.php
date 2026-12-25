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

/** An account that the user has already shown to be theirs. */
function proven(string $website, string $handle, array $profile = []): LinkedAccount
{
    return LinkedAccount::create(['user_id' => test()->user->user_handle, 'website' => $website, 'handle' => $handle, 'status' => 'done', 'profile' => $profile]);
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
    $this->get('/sources')->assertInertia(fn (Page $page) => $page->where('tags', ['binary trees', 'trees'])->has('accounts', 3));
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
    Http::fake(['codeforces.com/api/user.info*' => Http::response('busy', 503), 'codeforces.com/api/user.status*' => Http::response(['status' => 'OK', 'result' => [
        accepted(9, 4, 'A', 'Problem 4A', at: 1_700_000_500), accepted(8, 5, 'B', 'Problem 5B', 'WRONG_ANSWER'), accepted(7, 4, 'A', 'Problem 4A'),
        accepted(6, 1002, 'A', 'Shared'), accepted(5, 900, 'A', 'Same name'), ['id' => 4, 'verdict' => 'OK', 'creationTimeSeconds' => 1, 'problem' => ['index' => 'A', 'name' => 'x']],
    ]])]);

    proven('Codeforces', 'some.one');
    $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => 'some.one'])->assertSessionHasNoErrors();

    $solved = ExternalSolve::where('user_id', $this->user->user_handle)->get()->keyBy('external_problem_id');
    expect($solved->keys()->sort()->values()->all())->toBe([$first->id, $twin->id])
        ->and($solved[$first->id])->verified->toBeTrue()->solved_at->getTimestamp()->toBe(1_700_000_000)
        ->and(LinkedAccount::sole())->status->toBe('done')->cursor->toBe(9)->profile->toBe([]);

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
    Http::fake(fn (Request $request) => ! isset($request['from_second']) ? Http::response(['count' => 2]) : Http::response(match ((int) $request['from_second']) {
        0 => array_map(fn ($i) => $try('abc_a', $i, $i === 500 ? 'AC' : 'WA'), range(1, 500)),
        500 => [$try('abc_a', 500), $try('abc_b', 900)],
        900 => [$try('abc_b', 900)],
    }));

    proven('AtCoder', 'some_one');
    $link = fn () => $this->post('/sources/accounts', ['website' => 'AtCoder', 'handle' => 'some_one']);
    $link();
    expect(ExternalSolve::pluck('external_problem_id')->sort()->values()->all())->toBe([$a->id, $b->id])->and(LinkedAccount::sole()->cursor)->toBe(900);

    $link();
    // Two pages, one page, and two requests for the numbers each time
    Http::assertSentCount(7);
    expect(LinkedAccount::sole()->status)->toBe('done');
});

test('a wrong name and a silent site are explained', function (Closure $answer, string $error) {
    Http::fake(['*' => $answer]);
    $link = fn () => $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => 'nobody']);
    $link();
    rescue($link, report: false);

    expect(LinkedAccount::sole())->status->toBe('failed')->error->toBe($error);
})->with([
    [fn () => Http::response(['status' => 'FAILED', 'comment' => 'handle: User with handle nobody not found'], 400), 'There is no user with this name there.'],
    [fn () => Http::response('busy', 503), 'The other site did not answer. Try again later.'],
    [fn () => throw new ConnectionException('refused'), 'The other site did not answer. Try again later.'],
]);

test('the numbers of an account are read and shown to its user', function (string $website, array $answers, array $profile, string $url) {
    Http::fake($answers);
    proven($website, 'some_one');
    $this->post('/sources/accounts', ['website' => $website, 'handle' => 'some_one'])->assertSessionHasNoErrors();
    expect(LinkedAccount::sole())->status->toBe('done')->profile->toBe($profile);

    $mine = fn (Page $page) => $page->has('accounts', 3)->where('accounts', fn ($accounts) => $accounts->firstWhere('website', $website)['url'] === $url
        && $accounts->firstWhere('website', $website)['profile'] === $profile && $accounts->whereNull('handle')->count() === 2);
    $this->get('/profile')->assertInertia($mine);
    $this->get('/sources')->assertInertia($mine);

    $this->actingAs(User::factory()->create())->get('/profile')->assertInertia(fn (Page $page) => $page->where('accounts', fn ($accounts) => $accounts->whereNotNull('handle')->isEmpty()));
})->with([
    'Codeforces' => ['Codeforces', [
        'codeforces.com/api/user.info*' => fn () => Http::response(['status' => 'OK', 'result' => [['handle' => 'some_one', 'firstName' => 'Some', 'rating' => 1500, 'maxRating' => 1700, 'rank' => 'specialist']]]),
        'codeforces.com/api/user.status*' => fn () => Http::response(['status' => 'OK', 'result' => []]),
    ], ['rating' => 1500, 'best_rating' => 1700, 'title' => 'specialist'], 'https://codeforces.com/profile/some_one'],
    'Codeforces without a contest' => ['Codeforces', [
        'codeforces.com/api/user.info*' => fn () => Http::response(['status' => 'OK', 'result' => [['handle' => 'some_one']]]),
        'codeforces.com/api/user.status*' => fn () => Http::response(['status' => 'OK', 'result' => []]),
    ], [], 'https://codeforces.com/profile/some_one'],
    'AtCoder' => ['AtCoder', [
        'atcoder.jp/users/some_one?*' => fn () => Http::response('<table class="dl-table mt-2"><tr><th class="no-break">Rank</th><td>4th</td></tr><tr><th class="no-break">Rating</th><td><img src="//img/crown.png"> <span class=\'user-red\'>1605</span></td></tr>
            <tr><th class="no-break">Highest Rating</th><td><span class=\'user-red\'>1729</span><span class="gray">(&#43;171 to promote)</span></td></tr>
            <tr><th class="no-break">Rated Matches <span title="Counts only rated contests"></span></th><td>74</td></tr></table>'),
        '*/v3/user/ac_rank*' => fn () => Http::response(['count' => 1060, 'rank' => 4540]),
        '*/v3/user/submissions*' => fn () => Http::response([]),
    ], ['rating' => 1605, 'best_rating' => 1729, 'contests' => 74, 'solved' => 1060, 'place' => 4541], 'https://atcoder.jp/users/some_one'],
    'AtCoder without a solved problem' => ['AtCoder', [
        'atcoder.jp/users/some_one?*' => fn () => Http::response('<html></html>'),
        '*/v3/user/ac_rank*' => fn () => Http::response(['error' => 'not found'], 404),
        '*/v3/user/submissions*' => fn () => Http::response([]),
    ], ['solved' => 0], 'https://atcoder.jp/users/some_one'],
    'HackerEarth' => ['HackerEarth', [
        'www.hackerearth.com/api/community/user/profile/some_one/metrics/' => fn () => Http::response(['solutions_submitted' => 12, 'problem_solved' => 3, 'points' => 60, 'contest_rating' => 0]),
    ], ['solved' => 3, 'submissions' => 12, 'points' => 60], 'https://www.hackerearth.com/@some_one'],
]);

test('a wrong name is explained on the sites that answer with a missing page', function (string $website) {
    Http::fake(['*/v3/user/submissions*' => Http::response([]), '*' => Http::response('', 404)]);
    foreach ([1, 2] as $ignored) {
        $this->post('/sources/accounts', ['website' => $website, 'handle' => 'nobody']);
    }

    expect(LinkedAccount::sole())->status->toBe('failed')->error->toBe('There is no user with this name there.');
})->with(['AtCoder', 'HackerEarth']);

test('a silent site keeps the numbers of the last time, and another name removes them', function () {
    $account = proven('Codeforces', 'first_one', ['rating' => 1500]);
    Http::fake(['*/user.info*' => Http::response('busy', 503), '*/user.status*' => Http::response(['status' => 'OK', 'result' => []])]);

    $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => 'first_one']);
    expect($account->fresh())->status->toBe('done')->profile->toBe(['rating' => 1500]);

    $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => 'second_one']);
    expect($account->fresh())->status->toBe('unproven')->profile->toBeNull();
});

test('a HackerEarth account cannot say which problems were solved before, but its next result can be read', function () {
    proven('HackerEarth', 'some_one');
    $problem = Problem::factory()->create(['website' => 'HackerEarth']);
    external('x', ['website' => 'HackerEarth'])->update(['problem_id' => $problem->id]);

    $this->get("/problems/{$problem->problem_handle}")->assertInertia(fn (Page $page) => $page->where('external.canSync', false)->where('external.givesResult', true)->where('external.account.handle', 'some_one'));
});

test('an account is read only after a code shows that it is theirs', function (string $website, string $page, string $other) {
    $text = 'my school';
    Http::fake([
        $page => function () use (&$text, $website) {
            return $website === 'Codeforces' ? Http::response(['status' => 'OK', 'result' => [['organization' => $text, 'rating' => 1500]]]) : Http::response(['miniresume' => $text]);
        },
        $other => fn () => Http::response(['status' => 'OK', 'result' => [], 'contest_rating' => 1, 'problem_solved' => 1, 'solutions_submitted' => 1, 'points' => 1, 'count' => 1]),
        '*/v3/user/submissions*' => Http::response([]),
    ]);
    $link = fn () => $this->post('/sources/accounts', ['website' => $website, 'handle' => 'famous']);

    // The first time only keeps the name and shows the code
    $link();
    Http::assertNothingSent();
    $account = LinkedAccount::sole();
    $proofs = collect($this->get('/profile')->viewData('page')['props']['accounts'])->whereNotNull('proof');
    $mine = $proofs->sole()['proof']['code'];
    expect($mine)->toBe($account->code())->toStartWith('SOLVING-');

    // Not there, or the code of somebody else
    $theirs = new LinkedAccount(['user_id' => 'someone_else'] + $account->only(['website', 'handle']));
    foreach (['my school', $theirs->code()] as $text) {
        $link();
        expect($account->fresh())->status->toBe('unproven')->profile->toBeNull()->error->toContain('The code is not in your profile');
    }

    $text = "my school {$mine}";
    $link();
    expect($account->fresh())->status->toBe('done')->profile->not->toBeNull()->error->toBeNull();

    // Taking the code away afterwards changes nothing, but another name starts again
    $text = 'my school';
    $link();
    expect($account->fresh()->status)->toBe('done');
    $this->get('/profile')->assertInertia(fn (Page $view) => $view->where('accounts', fn ($accounts) => $accounts->whereNotNull('proof')->isEmpty()));
    $this->post('/sources/accounts', ['website' => $website, 'handle' => 'another']);
    expect($account->fresh())->status->toBe('unproven')->and($account->fresh()->code())->not->toBe($mine);
})->with([
    ['Codeforces', '*/user.info*', '*/user.status*'],
    ['AtCoder', 'atcoder.jp/users/*', '*/v3/user/ac_rank*'],
    ['HackerEarth', '*/user/profile/famous/', '*/metrics/'],
]);

test('an account that is not proven cannot check a problem', function () {
    $problem = Problem::factory()->create(['website' => 'Codeforces']);
    external()->update(['problem_id' => $problem->id]);
    $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => 'famous']);

    $this->get("/problems/{$problem->problem_handle}")->assertInertia(fn (Page $page) => $page->where('external.canSync', true)->where('external.account', null));
});

test('problems with their text here come first in the list', function () {
    Problem::factory()->create(['title' => 'Here', 'statement' => 'Print it.', 'created_at' => now()->subDay()]);
    Problem::factory()->create(['title' => 'There', 'statement' => '']);

    $this->get('/problems')->assertInertia(fn (Page $page) => $page
        ->where('problems.data.0.title', 'Here')->where('problems.data.0.read_elsewhere', false)
        ->where('problems.data.1.title', 'There')->where('problems.data.1.read_elsewhere', true));
});

test('names are checked before anything is asked', function (string $website, string $handle) {
    Queue::fake();
    $this->post('/sources/accounts', compact('website', 'handle'))->assertSessionHasErrors();
    Queue::assertNothingPushed();
})->with([['Codeforces', 'a b'], ['Codeforces', 'x&count=1'], ['AtCoder', 'no.dots'], ['HackerEarth', '..'], ['HackerEarth', 'a/b'], ['LeetCode', 'someone']]);

test('another name replaces the old one and a waiting sync is not queued twice', function () {
    Queue::fake();
    $external = external();
    $link = fn (string $handle) => $this->post('/sources/accounts', ['website' => 'Codeforces', 'handle' => $handle]);

    $link('first_one');
    Queue::assertNothingPushed();
    $link('first_one');
    $link('first_one');
    Queue::assertPushed(SyncLinkedAccount::class, 1);

    ExternalSolve::create(['user_id' => $this->user->user_handle, 'external_problem_id' => $external->id, 'verified' => true, 'solved_at' => now()]);
    $link('second_one');
    expect(ExternalSolve::count())->toBe(0)->and(LinkedAccount::sole()->handle)->toBe('second_one');
    $link('second_one');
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

test('a HackerEarth problem that cannot be read is added without its text', function () {
    Http::fake(['*' => Http::response('gone', 500)]);
    $external = external('mex-1', ['website' => 'HackerEarth', 'link' => 'https://www.hackerearth.com/practice/algorithms/searching/linear/practice-problems/algorithm/mex-1/']);

    $this->from('/sources')->post("/sources/{$external->id}/add")->assertRedirect('/problems/mex-1')->assertSessionHas('error');
    expect(Problem::sole())->statement->toBe('')->canBeJudged()->toBeFalse();
});
