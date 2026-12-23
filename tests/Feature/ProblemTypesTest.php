<?php

use App\Models\Authority;
use App\Models\Problem;
use App\Models\Role;
use App\Models\Submission;
use App\Models\User;
use App\Services\Arena\Judge;
use Database\Seeders\ProblemTypesSeeder;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->staff = User::factory()->create();
    $role = Role::create(['name' => 'Coach', 'description' => '']);
    $role->authorities()->attach(Authority::create(['name' => 'manage_problems', 'description' => '']));
    $this->staff->forceFill(['role_id' => $role->id])->save();
    $this->write = fn (array $data) => $this->actingAs($this->staff)->post('/staff/problems', $data + ['title' => 'Mine', 'statement' => 'Do **it**', 'tags' => ['Math'], 'difficulty' => 'easy']);
    $this->answer = fn (array $data, string $handle = 'mine') => $this->actingAs($this->user)->post("/problems/{$handle}/submissions/create", $data);
    $this->double = ['type' => 'code', 'language' => 'python', 'solution' => 'print(int(input()) * 2)', 'samples' => [['input' => '2', 'output' => '']], 'hidden' => [['input' => '424242', 'output' => '']]];
});

test('only staff who manage problems can write them', function () {
    $this->actingAs($this->user)->get('/staff/problems/create')->assertForbidden();
    $this->post('/staff/problems', $this->double + ['title' => 'x'])->assertForbidden();
    $this->actingAs($this->staff)->get('/staff/problems/create')->assertOk();
});

test('the solution fills the outputs, and the hidden tests stay hidden', function () {
    ($this->write)($this->double + ['explanation' => 'Because *two*'])->assertSessionHasNoErrors()->assertRedirect('/problems/mine');
    $problem = Problem::sole();
    expect($problem->sampleTests())->toBe([['input' => '2', 'output' => "4\n"]])
        ->and($problem->hiddenTests())->toBe([['input' => '424242', 'output' => "848484\n"]])
        ->and($problem->tags->pluck('name')->all())->toBe(['Math']);

    // A program that knows the sample, and tries to show the hidden input
    ($this->answer)(['language' => 'python', 'code' => "n = input()\nprint(4)\nif n != '2': raise Exception(n)"])->assertSessionHasNoErrors();
    ($this->answer)(['language' => 'python', 'code' => "print(4)"]);
    expect(Submission::orderBy('id')->pluck('oj_response')->all())->toBe(['The program stops with an error on a hidden test', 'Wrong answer on a hidden test']);

    foreach (['/problems/mine', '/submissions/1', '/submissions/2', '/problems', '/submissions'] as $page) {
        expect($this->get($page)->assertOk()->getContent())->not->toContain('424242')->not->toContain('848484')->not->toContain('* 2)')->not->toContain('two');
    }
    $this->get('/problems/mine')->assertInertia(fn ($page) => $page->where('hiddenTests', 1)->where('explanation', null)
        ->where('problem.statement', "<p>Do <strong>it</strong></p>\n")->missing('problem.judge')->where('userSubmission.judge_results.1.passed', false));

    // JavaScript works on the same tests, and solving shows the explanation
    ($this->answer)(['language' => 'javascript', 'code' => 'console.log(readline() * 2)']);
    expect(Submission::latest('id')->first()->only(['result', 'oj_response']))->toBe(['result' => 'succeeded', 'oj_response' => 'Passed all the tests']);
    $this->get('/problems/mine')->assertInertia(fn ($page) => $page->where('explanation', "<p>Because <em>two</em></p>\n"));
    ($this->answer)(['language' => 'sql', 'code' => 'select 1'])->assertSessionHasErrors('language');
});

test('a problem that cannot be solved is not saved', function (array $change, string $field) {
    ($this->write)($change + $this->double)->assertSessionHasErrors($field);
    expect(Problem::count())->toBe(0);
})->with([
    'solution stops' => [['solution' => 'print(1/0)'], 'samples.0'],
    'other output' => [['hidden' => [['input' => '1', 'output' => '3']]], 'hidden.0'],
    'no samples' => [['samples' => []], 'samples'],
    'no solution' => [['solution' => ''], 'solution'],
    'nothing to fix' => [['type' => 'fix', 'starter' => 'print(int(input()) + int(2))', 'samples' => [['input' => '2']], 'hidden' => []], 'starter'],
    'prints nothing' => [['type' => 'output', 'code' => 'x = 1'], 'code'],
    'no right option' => [['type' => 'choice', 'options' => [['text' => 'a', 'correct' => false], ['text' => 'b', 'correct' => false]]], 'options'],
    'same options' => [['type' => 'choice', 'options' => [['text' => 'a', 'correct' => true], ['text' => 'a', 'correct' => false]]], 'options.0.text'],
    'unknown type' => [['type' => 'essay'], 'type'],
]);

test('broken code is given and must be fixed', function () {
    ($this->write)(['type' => 'fix', 'starter' => 'print(int(input()) + 2)', 'hidden' => [['input' => '5']]] + $this->double)->assertSessionHasNoErrors();

    $this->actingAs($this->user)->get('/problems/mine')->assertInertia(fn ($page) => $page->where('problem.details.starter', 'print(int(input()) + 2)')->where('languages', ['python']));
    ($this->answer)(['language' => 'python', 'code' => 'print(int(input()) + 2)']);
    ($this->answer)(['language' => 'python', 'code' => 'print(int(input()) * 2)']);
    ($this->answer)(['language' => 'javascript', 'code' => 'print(readline() * 2)'])->assertSessionHasErrors('language');
    expect(Submission::orderBy('id')->pluck('result')->all())->toBe(['failed', 'succeeded']);
});

test('quizzes are checked at once and do not give the answer away', function () {
    Queue::fake();
    ($this->write)(['type' => 'output', 'language' => 'python', 'code' => "print('  a')\nprint('b')"])->assertSessionHasNoErrors();
    ($this->write)(['type' => 'choice', 'title' => 'Pick', 'options' => [['text' => 'one', 'correct' => true], ['text' => 'two', 'correct' => false], ['text' => 'three', 'correct' => true]]])->assertSessionHasNoErrors();

    ($this->answer)(['language' => 'text', 'code' => "a\nb"]);
    // Spaces at the start count, a new line at the end does not
    ($this->answer)(['language' => 'text', 'code' => "  a\nb\n\n"]);
    ($this->answer)(['answers' => [0]], 'pick');
    ($this->answer)(['answers' => [0, 1, 2]], 'pick');
    ($this->answer)(['answers' => [2, 0]], 'pick');
    ($this->answer)(['answers' => []], 'pick')->assertSessionHasErrors('answers');
    ($this->answer)(['answers' => [7]], 'pick')->assertSessionHasErrors('answers.0');
    expect(Submission::orderBy('id')->pluck('result')->all())->toBe(['failed', 'succeeded', 'failed', 'failed', 'succeeded'])
        ->and(Submission::latest('id')->first()->code)->toBe("one\nthree");

    $this->post('/submissions/1/ai-hint')->assertSessionHasErrors('hint');
    $this->post('/submissions/create', ['problem_handle' => 'pick', 'code' => 'one', 'language' => 'text'])->assertSessionHasErrors('problem_handle');

    // Others see an answer only after they solve the problem
    $this->actingAs($other = User::factory()->create())->get('/submissions/5')->assertInertia(fn ($page) => $page->where('locked', true)->where('submission.code', ''));
    $this->actingAs($other)->post('/problems/pick/submissions/create', ['answers' => [0, 2]]);
    $this->get('/submissions/5')->assertInertia(fn ($page) => $page->where('locked', false)->where('submission.code', "one\nthree"));
});

test('a query is compared by its rows', function () {
    $sql = ['type' => 'sql', 'schema' => 'CREATE TABLE t (id INTEGER, name TEXT);', 'solution' => 'SELECT name FROM t WHERE id > 1',
        'samples' => [['input' => "INSERT INTO t VALUES (1, 'a'), (2, 'b'), (3, 'c');"]], 'hidden' => [['input' => "INSERT INTO t VALUES (5, NULL), (6, 'x');"]]];
    ($this->write)($sql)->assertSessionHasNoErrors();
    ($this->write)(['title' => 'Sorted', 'ordered' => true, 'solution' => 'SELECT name FROM t WHERE id > 1 ORDER BY id'] + $sql)->assertSessionHasNoErrors();
    expect(Problem::first()->sampleTests()[0]['output'])->toBe("name\nb\nc\n");

    $answers = ['SELECT name AS n FROM t WHERE id > 1 ORDER BY id DESC', 'SELECT name FROM t', 'DELETE FROM t', "SELECT name FROM t WHERE id > 1 AND name <> 'x' ORDER BY id"];
    foreach ($answers as $code) {
        ($this->answer)(['language' => 'sql', 'code' => $code]);
    }
    ($this->answer)(['language' => 'sql', 'code' => $answers[0]], 'sorted');
    expect(Submission::orderBy('id')->pluck('result')->all())->toBe(['succeeded', 'failed', 'failed', 'failed', 'failed']);
});

test('an imported problem keeps its text and gets hidden tests', function () {
    $problem = Problem::factory()->create(['problem_handle' => 'far', 'title' => 'Far', 'statement' => '<p>Old</p>', 'testcases' => json_encode([['input' => "3\r\n", 'output' => "6\r\n"]])]);
    $edit = $this->actingAs($this->staff)->get('/staff/problems/far/edit')->assertOk()->viewData('page')['props']['problem'];

    $this->put('/staff/problems/far', ['title' => 'Changed', 'type' => 'choice', 'solution' => 'print(int(input()) * 2)', 'hidden' => [['input' => '9']]] + $edit)->assertSessionHasNoErrors();
    $problem->refresh();
    expect($problem->only(['title', 'statement', 'type']))->toBe(['title' => 'Far', 'statement' => '<p>Old</p>', 'type' => 'code'])
        ->and($problem->hiddenTests())->toBe([['input' => '9', 'output' => "18\n"]]);
    $this->delete('/staff/problems/far')->assertSessionHas('error');
});

test('a problem is deleted only while nobody uses it', function () {
    ($this->write)($this->double);
    ($this->answer)(['language' => 'python', 'code' => 'print(1)']);
    $this->actingAs($this->staff)->delete('/staff/problems/mine')->assertSessionHas('error');
    Submission::query()->delete();
    $this->delete('/staff/problems/mine')->assertRedirect('/problems');
    expect(Problem::count())->toBe(0);
});

test('the JavaScript sandbox gives nothing of the server', function () {
    $runs = app(Judge::class)->run('javascript', <<<'JS'
    const kind = input.trim();
    if (kind === 'deep') { const f = () => f() + 1; f(); }
    if (kind === 'module') require('child_process');
    print(typeof fetch, typeof process.binding, typeof process.mainModule, Object.keys(process.env).length);
    JS, ['look', 'deep', 'module', 'look']);

    expect($runs[0]['output'])->toBe("undefined undefined undefined 0\n")
        ->and($runs[1]['error'])->toContain('stack overflow')
        ->and($runs[2]['error'])->toContain('module not available')
        ->and($runs[3])->toMatchArray(['output' => $runs[0]['output'], 'error' => null]);
});

test('the first problems of each kind can be saved, once', function () {
    $this->seed(ProblemTypesSeeder::class);
    $this->seed(ProblemTypesSeeder::class);
    expect(Problem::pluck('type')->countBy()->all())->toEqual(['fix' => 2, 'output' => 2, 'choice' => 2, 'sql' => 2])
        ->and(Problem::judgeable()->count())->toBe(8);
    foreach (Problem::pluck('problem_handle') as $handle) {
        $this->actingAs($this->staff)->get("/staff/problems/{$handle}/edit")->assertOk();
    }
    $this->get('/problems?type=sql')->assertInertia(fn ($page) => $page->has('problems.data', 2));
});
