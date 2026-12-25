<?php

use App\Models\Blog;
use App\Models\Problem;
use App\Models\Sheet;
use App\Models\Submission;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->other = User::factory()->create();
    $this->problem = Problem::factory()->create(['problem_handle' => 'p-1']);
});

dataset('containers', [
    'sheet' => [Sheet::class, 'sheet'],
    'topic' => [Topic::class, 'topics'],
]);

function makeContainer(string $model, User $owner, string $visibility)
{
    return $model::create([
        'title' => 'T', 'description' => 'D', 'visibility' => $visibility, 'owner_id' => $owner->user_handle,
    ]);
}

test('a private container cannot be loaded by another user', function (string $model, string $path) {
    $container = makeContainer($model, $this->owner, 'private');

    $this->actingAs($this->other)->post("/$path/{$container->id}")->assertForbidden();
    $this->actingAs($this->owner)->post("/$path/{$container->id}")->assertOk();
})->with('containers');

test('guests are sent to login for blog writes but can still read', function () {
    $blog = Blog::factory()->create(['owner_id' => $this->owner->user_handle]);

    $this->get('/blogs')->assertOk();
    $this->get("/blogs/{$blog->id}")->assertOk();

    $this->get('/blogs/create')->assertRedirect('/login');
    $this->post('/blogs', [])->assertRedirect('/login');
    $this->post("/blogs/{$blog->id}/comments", ['content' => 'x'])->assertRedirect('/login');
    $this->post("/blogs/{$blog->id}/react", ['value' => 1])->assertRedirect('/login');

    $this->actingAs($this->other)->get('/blogs/create')->assertOk();
});

test('only the submission owner can request an ai hint', function () {
    Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'check the loop']]]])]);
    $submission = Submission::factory()->create([
        'owner_id' => $this->owner->user_handle, 'problem_id' => $this->problem->id, 'ai_response' => null,
    ]);

    $this->actingAs($this->other)->post("/submissions/{$submission->id}/ai-hint")->assertForbidden();
    expect($submission->fresh()->ai_response)->toBeNull();

    $this->actingAs($this->owner)->post("/submissions/{$submission->id}/ai-hint")->assertRedirect();
    expect($submission->fresh()->ai_response)->toBe('check the loop');
});
