<?php

use App\Jobs\RunPromptAttempt;
use App\Models\PromptAttempt;
use App\Models\PromptProblem;
use App\Models\User;
use App\Services\Arena\PythonSandbox;
use App\Services\Arena\Scorer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->actingAs($this->user = User::factory()->create());
    $this->problem = PromptProblem::create([
        'slug' => 'double', 'title' => 'Double', 'difficulty' => 'easy', 'position' => 0,
        'statement' => 'Read one whole number from the first line and print twice its value.',
    ]);
    $this->problem->tests()->createMany([
        ['input' => "2\n", 'expected' => '4', 'is_sample' => true],
        ['input' => "777\n", 'expected' => '1554', 'is_sample' => false],
    ]);
    $this->prompt = 'take an integer n, output n times 2';
});

function modelReplies(string $content): void
{
    Http::fake(['*/chat/completions' => Http::response([
        'model' => 'fake', 'choices' => [['message' => ['content' => $content]]],
        'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 9],
    ])]);
}

test('a good prompt is written, run and scored', function () {
    modelReplies("<think>hmm ```python\nbad\n```</think>Here:\n```python\nprint(int(input()) * 2)\n```\nDone");

    $this->post('/arena/double/attempts', ['prompt' => $this->prompt])->assertSessionHasNoErrors();

    $attempt = PromptAttempt::sole();
    expect($attempt->only(['status', 'passed', 'total', 'number', 'code', 'prompt_tokens', 'completion_tokens']))->toBe([
        'status' => 'done', 'passed' => 2, 'total' => 2, 'number' => 1,
        'code' => 'print(int(input()) * 2)', 'prompt_tokens' => 50, 'completion_tokens' => 9,
    ])->and($attempt->score)->toBeGreaterThanOrEqual(90);

    // The model must not receive the problem itself
    Http::assertSent(fn ($request) => str_contains($request->body(), 'n times 2') && ! str_contains($request->body(), 'whole number'));
});

test('a wrong program gets partial credit and hidden tests stay hidden', function () {
    modelReplies("```python\nn = int(input())\nif n > 100: raise ValueError(n)\nprint(n * 2)\n```");
    $this->post('/arena/double/attempts', ['prompt' => $this->prompt]);

    $page = $this->get('/arena/double')->assertOk();
    $attempt = $page->viewData('page')['props']['attempts'][0];

    expect($attempt['passed'])->toBe(1)->and($attempt['score'])->toBe(30)
        ->and($attempt['results'][1])->toMatchArray(['passed' => false, 'output' => null, 'error' => null]);
    // Not the whole page: the version of its files is random letters and digits
    expect(json_encode($page->viewData('page')['props']))->not->toContain('1554')->not->toContain('777');
});

test('a failure on our side does not count as an attempt', function () {
    Http::fake(fn () => throw new ConnectionException('refused'));
    try {
        $this->post('/arena/double/attempts', ['prompt' => $this->prompt]);
    } catch (Throwable) {
        // the sync queue used in tests rethrows
    }
    expect(PromptAttempt::sole()->status)->toBe('error')->and(PromptAttempt::sole()->error)->toContain('switched off');

    Queue::fake();
    $this->post('/arena/double/attempts', ['prompt' => $this->prompt])->assertSessionHasNoErrors();
    expect(PromptAttempt::latest('id')->first()->number)->toBe(1);
});

test('copied statements, parallel runs and too many attempts are refused', function () {
    Queue::fake();
    $send = fn (string $prompt) => $this->post('/arena/double/attempts', ['prompt' => $prompt]);

    $send('Please: '.$this->problem->statement)->assertSessionHasErrors('prompt');
    $send('short')->assertSessionHasErrors('prompt');
    Queue::assertNothingPushed();

    $send($this->prompt)->assertSessionHasNoErrors();
    Queue::assertPushed(RunPromptAttempt::class, 1);
    $send($this->prompt)->assertSessionHasErrors('prompt');

    PromptAttempt::query()->update(['status' => 'done']);
    config(['services.arena_ai.daily_limit' => 1]);
    $send($this->prompt)->assertSessionHasErrors('prompt');
});

test('players only see their own attempts and guests must log in', function () {
    Queue::fake();
    $this->post('/arena/double/attempts', ['prompt' => $this->prompt]);

    $this->actingAs(User::factory()->create());
    expect($this->get('/arena/double')->viewData('page')['props']['attempts'])->toHaveCount(0);
    $this->get('/arena')->assertOk();

    auth()->logout();
    $this->get('/arena')->assertRedirect('/login');
    $this->post('/arena/double/attempts', ['prompt' => $this->prompt])->assertRedirect('/login');
});

test('the score rewards correct answers first', function () {
    $scorer = new Scorer;

    expect(array_sum($scorer->parts(5, 5, 1, 200, 10)))->toBe(100)
        ->and(array_sum($scorer->parts(5, 5, 6, 900, 9000)))->toBe(60)
        ->and(array_sum($scorer->parts(4, 5, 1, 10, 1)))->toBe(48)
        ->and($scorer->matches("1 \n2\n\n", "1\n2"))->toBeTrue()
        ->and($scorer->matches("1\n\n2", "1\n2"))->toBeFalse()
        ->and($scorer->matches(' 1', '1'))->toBeFalse();
});

test('the sandbox blocks files, network, processes, javascript and forged results', function () {
    putenv('ARENA_TEST_SECRET=topsecret');
    $attacks = [
        'file' => 'print(open(r"'.base_path('.env').'").read())',
        'network' => 'import socket; socket.create_connection(("127.0.0.1", 80), 2); print("connected")',
        'process' => 'import subprocess; print(subprocess.run(["node", "-v"]))',
        'javascript' => "import sys\nsys.meta_path[:] = [m for m in sys.meta_path if type(m).__name__ != 'Block']\nimport pyodide_js\nprint(pyodide_js.constructor.constructor('return 1')())",
    ];
    foreach ($attacks as $code) {
        [$result] = (new PythonSandbox)->run($code, ['']);
        expect($result['error'])->not->toBeNull()->and($result['output'])->toBe('');
    }

    [$forged] = (new PythonSandbox)->run("import os\nos.write(1, b'{\"index\":0,\"output\":\"4\",\"error\":null,\"ms\":0}\\n')\nprint(os.environ)", ['']);
    expect($forged['output'])->not->toBe('4')->not->toContain('topsecret');
});

test('an endless program stops at the time limit and keeps earlier results', function () {
    config(['services.arena_sandbox.timeout' => 6]);

    $results = (new PythonSandbox)->run("n = int(input())\nwhile n == 2: pass\nprint(n)", ["1\n", "2\n", "3\n"]);

    expect($results[0]['output'])->toBe("1\n")
        ->and($results[1]['error'])->toBe('Time limit exceeded')
        ->and($results[2]['error'])->toBe('Not run');
});
