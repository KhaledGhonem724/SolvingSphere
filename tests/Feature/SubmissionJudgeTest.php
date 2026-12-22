<?php

use App\Jobs\JudgeSubmission;
use App\Jobs\WriteSubmissionHint;
use App\Models\Badge;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use App\Services\Arena\PythonSandbox;
use Database\Seeders\BadgeSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs($this->user = User::factory()->create());
    $this->problem = Problem::factory()->create([
        'problem_handle' => 'add-two',
        'testcases' => json_encode([['input' => "1 2\r\n", 'output' => "3\r\n"], ['input' => "5 5\r\n", 'output' => "10\r\n"]]),
    ]);
    $this->submit = fn (string $code, array $extra = []) => $this->post('/submissions/create', $extra + [
        'problem_handle' => 'add-two', 'code' => $code, 'language' => 'python',
    ]);
});

function aiSays(string $text): void
{
    Http::fake(['*/chat/completions' => Http::response(['choices' => [['message' => ['content' => $text]]]])]);
}

test('a submission is judged on the sample tests', function (string $code, string $result, string $response, array $passed) {
    ($this->submit)($code)->assertRedirect('/submissions/1');

    $submission = Submission::sole();
    expect($submission->only(['status', 'result', 'oj_response', 'owner_id']))->toBe([
        'status' => 'done', 'result' => $result, 'oj_response' => $response, 'owner_id' => $this->user->user_handle,
    ])->and(array_column($submission->judge_results, 'passed'))->toBe($passed);
    $this->get('/submissions/1')->assertOk();
    $this->get('/problems/add-two')->assertOk()->assertInertia(fn ($page) => $page->where('userSubmission.result', $result));
})->with([
    'correct' => ['print(sum(map(int, input().split())))', 'succeeded', 'Passed the sample tests', [true, true]],
    'wrong on one' => ['print(3)', 'failed', 'Wrong answer', [true, false]],
    'crash' => ['print(1/0)', 'failed', 'ZeroDivisionError: division by zero', [false, false]],
]);

test('a solved problem gives its badge right after judging', function () {
    $this->seed(BadgeSeeder::class);
    $this->user->update(['max_streak' => 0]);

    ($this->submit)('print(3)');
    expect(Badge::whereHas('users')->count())->toBe(0);

    ($this->submit)('print(sum(map(int, input().split())))');
    expect(Badge::whereHas('users')->pluck('title')->all())->toBe(['First Solve']);
});

test('submissions that cannot be judged are refused', function () {
    Queue::fake();
    Problem::factory()->create(['problem_handle' => 'old-text']);

    ($this->submit)('x', ['language' => 'cpp'])->assertSessionHasErrors('language');
    ($this->submit)('x', ['problem_handle' => 'nope'])->assertSessionHasErrors('problem_handle');
    ($this->submit)('x', ['problem_handle' => 'old-text'])->assertSessionHasErrors('problem_handle');
    ($this->submit)(str_repeat('x', 65001))->assertSessionHasErrors('code');

    expect(Submission::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('the page answers at once and the judge runs in the queue', function () {
    Queue::fake();
    ($this->submit)('print(3)')->assertRedirect('/submissions/1');

    Queue::assertPushed(JudgeSubmission::class, 1);
    $this->get('/submissions/1')->assertInertia(fn ($page) => $page->where('submission.status', 'queued'));
    $this->get('/submissions?result=failed')->assertInertia(fn ($page) => $page->has('submissions.data', 0));
    $this->post('/submissions/1/ai-hint')->assertSessionHasErrors('hint');
    Queue::assertNotPushed(WriteSubmissionHint::class);
});

test('a broken sandbox marks the submission as an error', function () {
    $this->mock(PythonSandbox::class)->shouldReceive('run')->andThrow(new RuntimeException('no node'));
    try {
        ($this->submit)('print(3)');
    } catch (RuntimeException) {
        // the sync queue used in tests rethrows
    }

    expect(Submission::sole()->status)->toBe('error')->and(Submission::sole()->oj_response)->not->toContain('no node');
});

test('the submit page opens from a problem', function () {
    $this->get('/problems/add-two/submissions/create')->assertInertia(fn ($page) => $page->where('problemHandle', 'add-two'));
});

test('a hint uses the code and the failed sample, and is written once', function () {
    aiSays('<think>secret</think>Check the sum.');
    ($this->submit)('print(3)');

    $this->post('/submissions/1/ai-hint')->assertSessionHasNoErrors();
    $this->post('/submissions/1/ai-hint')->assertSessionHasNoErrors();

    expect(Submission::sole()->only(['ai_response', 'hint_status']))->toBe(['ai_response' => 'Check the sum.', 'hint_status' => 'done']);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => str_contains($message = $request['messages'][1]['content'], 'print(3)') && str_contains($message, '5 5'));

    // Other users can open the submission but not its hint
    $this->actingAs(User::factory()->create())->get('/submissions/1')->assertOk()
        ->assertInertia(fn ($page) => $page->where('submission.hint', null)->where('isOwner', false));
});

test('hints have a daily limit and failures do not use it', function () {
    config(['services.arena_ai.hint_daily_limit' => 1]);
    ($this->submit)('print(3)');
    ($this->submit)('print(4)');

    Http::fake(['*' => Http::sequence()->push('down', 500)->push(['choices' => [['message' => ['content' => 'ok']]]])]);
    try {
        $this->post('/submissions/1/ai-hint');
    } catch (Throwable) {
        // the sync queue used in tests rethrows
    }
    expect(Submission::find(1)->hint_status)->toBe('error');

    $this->post('/submissions/1/ai-hint')->assertSessionHasNoErrors();
    expect(Submission::find(1)->ai_response)->toBe('ok');
    $this->post('/submissions/2/ai-hint')->assertSessionHasErrors('hint');
});
