<?php

use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

dataset('failures', [
    'service error' => [fn () => Http::response('down', 503)],
    'unexpected body' => [fn () => Http::response(['nope' => true])],
    'unreachable' => [fn () => throw new ConnectionException('refused')],
]);

test('a failed import returns a form error', function (Closure $failure) {
    Http::fake(['*' => $failure]);

    $this->from('/problems/create')->post('/problems/create', ['problem-url' => 'https://example.com/p'])
        ->assertRedirect('/problems/create')->assertSessionHasErrors('problem-url');
    expect(Problem::count())->toBe(0);
})->with('failures');

test('importing an existing link returns a form error', function () {
    Problem::factory()->create(['link' => 'https://example.com/p']);

    $this->post('/problems/create', ['problem-url' => 'https://example.com/p'])->assertSessionHasErrors('problem-url');
});

test('a failed submit returns a form error and stores nothing', function (Closure $failure) {
    Http::fake(['*' => $failure]);
    Problem::factory()->create(['problem_handle' => 'p-1']);

    $this->from('/submissions/create')
        ->post('/submissions/create', ['problem_handle' => 'p-1', 'code' => 'x', 'language' => 'cpp'])
        ->assertRedirect('/submissions/create')->assertSessionHasErrors('error');
    expect(Submission::count())->toBe(0);
})->with('failures');

test('submitting to an unknown problem returns a form error', function () {
    $this->post('/submissions/create', ['problem_handle' => 'nope', 'code' => 'x', 'language' => 'cpp'])
        ->assertSessionHasErrors('problem_handle');
});
