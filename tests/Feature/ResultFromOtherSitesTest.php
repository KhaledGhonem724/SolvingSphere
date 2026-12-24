<?php

use App\Jobs\FetchVerdict;
use App\Jobs\JudgeSubmission;
use App\Jobs\SyncLinkedAccount;
use App\Models\ExternalProblem;
use App\Models\ExternalSolve;
use App\Models\LinkedAccount;
use App\Models\Problem;
use App\Models\ProblemReview;
use App\Models\Submission;
use App\Models\User;
use App\Services\Sources\ProblemCatalog;
use App\Services\Sources\VerdictReader;
use App\Services\UserStats;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    Sleep::fake();
    Queue::fake();
    $this->freezeSecond();
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

/** A problem of another site with samples here, so only the rule about its site keeps it from being judged. */
function theirs(string $website = 'Codeforces', string $code = '1872B2'): Problem
{
    $problem = Problem::factory()->create(['website' => $website, 'problem_handle' => strtolower($code), 'testcases' => json_encode([['input' => '1', 'output' => '1']])]);
    ExternalProblem::create(['website' => $website, 'code' => $code, 'title' => $problem->title, 'link' => "https://codeforces.com/problemset/problem/1872/{$code}", 'problem_id' => $problem->id]);

    return $problem;
}

function linked(string $website = 'Codeforces', ?array $profile = []): LinkedAccount
{
    return LinkedAccount::create(['user_id' => test()->user->user_handle, 'website' => $website, 'handle' => 'some_one', 'status' => 'done', 'profile' => $profile]);
}

function sent(Problem $problem, array $data = []): Submission
{
    test()->post("/problems/{$problem->problem_handle}/submissions/create", $data + ['code' => 'print(1)', 'language' => 'python'])->assertSessionHasNoErrors();

    return Submission::latest('id')->first();
}

/** One look at the other site. The next one waits in the queue. */
function look(Submission $submission, int $look = 0, ?array $before = null): ?FetchVerdict
{
    $known = Queue::pushed(FetchVerdict::class)->count();
    app()->call([new FetchVerdict($submission->fresh(), $look, $before), 'handle']);

    return Queue::pushed(FetchVerdict::class)->slice($known)->first();
}

function codeforcesTry(string $verdict, int $after, array $extra = []): array
{
    return $extra + ['id' => 77, 'creationTimeSeconds' => now()->getTimestamp() + $after, 'verdict' => $verdict, 'programmingLanguage' => 'C++20 (GCC 13-64)',
        'passedTestCount' => 4, 'timeConsumedMillis' => 46, 'memoryConsumedBytes' => 3 * 1048576, 'problem' => ['contestId' => 1872, 'index' => 'B2']];
}

function codeforcesSays(array ...$tries): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['codeforces.com/api/contest.status*' => Http::response(['status' => 'OK', 'result' => $tries])]);
}

test('a problem of another site never runs here', function () {
    $problem = theirs();
    expect($problem->canBeJudged())->toBeFalse()->and(Problem::judgeable()->count())->toBe(0)->and(Problem::withResult()->count())->toBe(1);

    // Without an account there is nowhere to read the result from
    $url = "/problems/{$problem->problem_handle}/submissions/create";
    $this->post($url, ['code' => 'x', 'language' => 'python'])->assertSessionHasErrors('problem_handle');
    linked(profile: null);
    $this->post($url, ['code' => 'x', 'language' => 'python'])->assertSessionHasErrors('problem_handle');

    LinkedAccount::sole()->update(['profile' => []]);
    expect(sent($problem))->status->toBe('sent')->result->not->toBe('succeeded');
    $this->post('/submissions/create', ['problem_handle' => $problem->problem_handle, 'code' => 'x', 'language' => 'python'])->assertSessionHasErrors('problem_handle');
    expect(Submission::count())->toBe(1);
    Queue::assertNotPushed(JudgeSubmission::class);
    Queue::assertPushed(FetchVerdict::class, fn ($job) => $job->delay > 0);
});

test('our own problems still run here', function () {
    $problem = Problem::factory()->create(['website' => 'SolvingSphere', 'problem_handle' => 'ours', 'testcases' => json_encode([['input' => '1', 'output' => '1']])]);
    expect(sent($problem)->status)->toBe('queued');
    Queue::assertPushed(JudgeSubmission::class);
    Queue::assertNotPushed(FetchVerdict::class);
});

test('an accepted solution on Codeforces counts here', function () {
    $problem = theirs();
    linked();
    $submission = sent($problem);

    codeforcesSays(codeforcesTry('OK', 40), codeforcesTry('WRONG_ANSWER', 20, ['id' => 76]), codeforcesTry('OK', 50, ['id' => 90, 'problem' => ['index' => 'A']]));
    expect(look($submission))->toBeNull();

    Http::assertSent(fn ($request) => $request['contestId'] === '1872' && $request['handle'] === 'some_one');
    expect($submission->fresh())->status->toBe('done')->result->toBe('succeeded')->oj_response->toBe('Accepted')->language->toBe('cpp')
        ->original_link->toBe('https://codeforces.com/contest/1872/submission/77')
        ->created_at->getTimestamp()->toBe(now()->getTimestamp() + 40)
        ->judge_results->toEqual([['passed' => true, 'remote' => true, 'test' => null, 'output' => '', 'error' => null, 'ms' => 46, 'mb' => 3]])
        ->and(app(UserStats::class)->for($this->user)['solved_problems'])->toBe(1)
        ->and(ProblemReview::count())->toBe(1)
        ->and(ExternalSolve::sole())->verified->toBeTrue()->solved_at->getTimestamp()->toBe(now()->getTimestamp() + 40);
    $this->get("/problems/{$problem->problem_handle}")->assertInertia(fn (Page $page) => $page->where('external.verified', true)->where('judgeable', false)->where('limits', null));
});

test('a refused solution says at which test it stopped', function (string $verdict, string $message, ?int $test) {
    linked();
    $submission = sent(theirs());
    codeforcesSays(codeforcesTry($verdict, 5));
    look($submission);

    expect($submission->fresh())->status->toBe('done')->result->toBe('failed')->oj_response->toBe($message)
        ->and($submission->fresh()->judge_results[0]['test'])->toBe($test)->and(ExternalSolve::count())->toBe(0);
    $this->get("/submissions/{$submission->id}")->assertOk();
})->with([['WRONG_ANSWER', 'Wrong answer', 5], ['TIME_LIMIT_EXCEEDED', 'Time limit exceeded', 5], ['COMPILATION_ERROR', 'The code does not compile', null], ['IDLENESS_LIMIT_EXCEEDED', 'Not accepted', 5]]);

test('it waits while there is nothing new, and stops after a while', function (array $tries) {
    linked();
    $submission = sent(theirs());
    Submission::factory()->create(['owner_id' => $this->user->user_handle, 'problem_id' => $submission->problem_id, 'original_link' => 'https://codeforces.com/contest/1872/submission/50']);
    codeforcesSays(...$tries);

    $next = look($submission);
    expect($next)->look->toBe(1)->and($next->delay)->toBeGreaterThan(5)->and($submission->fresh()->status)->toBe('sent');

    expect(look($submission, 25))->toBeNull()->and($submission->fresh())->status->toBe('error')->oj_response->toBe('We saw no new solution in your account there.');
    // A late job changes nothing
    codeforcesSays(codeforcesTry('OK', 5));
    look($submission);
    expect($submission->fresh()->status)->toBe('error');
})->with([
    'nothing' => [[]],
    'older than this one' => [fn () => [codeforcesTry('OK', -3600)]],
    'still judged' => [fn () => [codeforcesTry('TESTING', 5)]],
    'known already' => [fn () => [codeforcesTry('OK', 5, ['id' => 50])]],
]);

test('a silent site is asked again', function () {
    linked();
    $submission = sent(theirs());
    Http::fake(['*' => Http::response('busy', 503)]);
    expect(look($submission))->look->toBe(1)->and($submission->fresh()->status)->toBe('sent');
});

test('the result of AtCoder comes from AtCoder Problems', function (string $result, string $status, string $message) {
    linked('AtCoder');
    $submission = sent(theirs('AtCoder', 'abc138_a'));
    Http::fake(['kenkoooo.com/atcoder/atcoder-api/v3/user/submissions*' => Http::response([
        ['id' => 5, 'epoch_second' => now()->getTimestamp() + 9, 'problem_id' => 'abc138_a', 'contest_id' => 'abc138', 'language' => 'Python (CPython 3.11.4)', 'result' => $result, 'execution_time' => 12],
        ['id' => 6, 'epoch_second' => now()->getTimestamp() + 10, 'problem_id' => 'abc138_b', 'contest_id' => 'abc138', 'language' => 'Rust', 'result' => 'AC', 'execution_time' => 1],
    ])]);
    look($submission);

    expect($submission->fresh())->status->toBe($status)->oj_response->toBe($message);
    if ($status === 'done') {
        expect($submission->fresh())->original_link->toBe('https://atcoder.jp/contests/abc138/submissions/5')->language->toBe('python');
    }
})->with([['AC', 'done', 'Accepted'], ['WA', 'done', 'Wrong answer'], ['OLE', 'done', 'Not accepted'], ['WJ', 'sent', ''], ['3/12', 'sent', '']]);

test('HackerEarth tells only how many problems are solved', function () {
    linked('HackerEarth');
    $submission = sent(theirs('HackerEarth', 'mex-1'));
    $numbers = [3, 12];
    Http::fake(['*/profile/some_one/metrics/' => function () use (&$numbers) {
        return Http::response(['problem_solved' => $numbers[0], 'solutions_submitted' => $numbers[1], 'points' => 1, 'contest_rating' => 0]);
    }]);

    // What it was before the user went there
    $next = look($submission);
    expect($next->before)->toBe(['solved' => 3, 'submissions' => 12]);
    $numbers = [4, 13];
    expect(look($submission, 1, $next->before))->toBeNull()->and($submission->fresh())->status->toBe('done')->result->toBe('succeeded')->original_link->toBeNull();

    // One that was not accepted. The other number may be late, so it looks some more times first.
    $this->travel(10)->minutes();
    $second = sent(theirs('HackerEarth', 'mex-2'));
    $next = look($second);
    $numbers = [4, 14];
    foreach ([1, 2] as $look) {
        $next = look($second, $look, $next->before);
        expect($next)->not->toBeNull();
    }
    expect(look($second, 3, $next->before))->toBeNull()->and($second->fresh())->status->toBe('done')->result->toBe('failed');
});

test('sending again while the result is awaited keeps one submission', function () {
    linked();
    $problem = theirs();
    $first = sent($problem);
    expect(sent($problem, ['code' => 'print(2)'])->id)->toBe($first->id)->and($first->fresh()->code)->toBe('print(2)');
    Queue::assertPushed(FetchVerdict::class, 1);

    $this->travel(6)->minutes();
    expect(sent($problem)->id)->not->toBe($first->id)->and($first->fresh()->status)->toBe('error');
});

test('no hint before the result, and none without the code', function () {
    linked();
    $submission = sent(theirs());
    $this->post("/submissions/{$submission->id}/ai-hint")->assertSessionHasErrors('hint');
    $submission->update(['status' => 'done', 'code' => '']);
    $this->post("/submissions/{$submission->id}/ai-hint")->assertSessionHasErrors('hint');
});

test('what was solved there before counts here once, at the time it was solved', function () {
    $problem = theirs();
    $unknown = ExternalProblem::create(['website' => 'Codeforces', 'code' => '1A', 'title' => 'No page here', 'link' => 'https://codeforces.com/problemset/problem/1/A']);
    $account = linked();
    Http::fake([
        '*/user.status*' => Http::response(['status' => 'OK', 'result' => [
            ['id' => 2, 'creationTimeSeconds' => 1_700_000_000, 'verdict' => 'OK', 'problem' => ['contestId' => 1872, 'index' => 'B2', 'name' => $problem->title]],
            ['id' => 1, 'creationTimeSeconds' => 1_600_000_000, 'verdict' => 'OK', 'problem' => ['contestId' => 1, 'index' => 'A', 'name' => 'No page here']],
        ]]),
        '*' => Http::response(['status' => 'OK', 'result' => [['handle' => 'some_one']]]),
    ]);
    foreach ([1, 2] as $ignored) {
        app()->call([new SyncLinkedAccount($account->fresh(), 'some_one'), 'handle']);
    }

    expect(ExternalSolve::count())->toBe(2)->and(Submission::sole())->problem_id->toBe($problem->id)->code->toBe('')->result->toBe('succeeded')
        ->created_at->getTimestamp()->toBe(1_700_000_000)
        ->and(app(UserStats::class)->for($this->user)['solved_problems'])->toBe(1);
    $this->get('/submissions/'.Submission::sole()->id)->assertOk();
    $this->get('/submissions')->assertOk();

    // The other one counts when it gets a page here
    Http::fake(['*' => Http::response('gone', 500)]);
    $this->post("/sources/{$unknown->id}/add");
    expect(Submission::count())->toBe(2);
});

test('a mark made by hand gives no points', function () {
    $problem = theirs('LeetCode', 'two-sum');
    $this->put("/sources/{$problem->external->id}/solve");
    app(ProblemCatalog::class)->add($problem->external->fresh());
    expect(ExternalSolve::count())->toBe(1)->and(Submission::count())->toBe(0)->and($problem->isJudgedThere())->toBeFalse();
});

test('languages of other sites get our names', function (string $theirs, string $ours) {
    expect(VerdictReader::language($theirs))->toBe($ours);
})->with([
    ['GNU C11', 'c'], ['C++17 (GCC 7-32)', 'cpp'], ['C++ 20 (gcc 12.2)', 'cpp'], ['C# 10', 'csharp'], ['PyPy 3-64', 'python'], ['Java 21', 'java'], ['Java (OpenJDK 17)', 'java'],
    ['JavaScript', 'javascript'], ['Node.js', 'javascript'], ['Go', 'go'], ['Go (go 1.20.6)', 'go'], ['C (gcc 12.2.0)', 'c'], ['Rust 2021', 'other'], ['Kotlin 1.9', 'other'],
]);
