<?php

use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;

function problemsPageProps($response): array
{
    return $response->assertOk()->viewData('page')['props'];
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->solved = Problem::factory()->create(['problem_handle' => 'p-solved']);
    $this->attempted = Problem::factory()->create(['problem_handle' => 'p-attempted']);
    $this->todo = Problem::factory()->create(['problem_handle' => 'p-todo']);

    $submit = fn (Problem $problem, string $result, User $owner) => Submission::factory()->create([
        'problem_id' => $problem->id,
        'result' => $result,
        'owner_id' => $owner->user_handle,
    ]);

    // A later failure must not hide an earlier success.
    $submit($this->solved, 'succeeded', $this->user);
    $submit($this->solved, 'failed', $this->user);
    $submit($this->attempted, 'failed', $this->user);
    // Someone else's success must not count for this user.
    $submit($this->todo, 'succeeded', User::factory()->create());
});

test('the problems list reports the best status per problem for the current user', function () {
    $props = problemsPageProps($this->actingAs($this->user)->get('/problems'));

    expect($props['userSubmissions'])->toEqual([
        'p-solved' => ['result' => 'solved'],
        'p-attempted' => ['result' => 'attempted'],
    ]);
});

test('the state filter returns only matching problems', function (string $state, string $handle) {
    $props = problemsPageProps($this->actingAs($this->user)->get("/problems?state=$state"));

    expect(array_column($props['problems']['data'], 'problem_handle'))->toBe([$handle]);
})->with([['solved', 'p-solved'], ['attempted', 'p-attempted'], ['todo', 'p-todo']]);

test('the state filter applies before pagination', function () {
    Problem::factory()->count(15)->create(['created_at' => now()->addMinute()]);

    $props = problemsPageProps($this->actingAs($this->user)->get('/problems?state=solved'));

    expect($props['problems']['total'])->toBe(1)
        ->and(array_column($props['problems']['data'], 'problem_handle'))->toBe(['p-solved']);
});

test('guests can still list problems', function () {
    expect(problemsPageProps($this->get('/problems'))['problems']['total'])->toBe(3);
});
