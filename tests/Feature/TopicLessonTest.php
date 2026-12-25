<?php

use App\Models\Problem;
use App\Models\Submission;
use App\Models\Tag;
use App\Models\Topic;
use App\Models\User;

beforeEach(function () {
    [$this->owner, $this->other] = User::factory()->count(2)->create();
    $this->actingAs($this->owner);
    $this->problems = Problem::factory()->count(5)->sequence(fn ($s) => [
        'problem_handle' => "p-{$s->index}", 'title' => "Problem {$s->index}", 'difficulty' => ['easy', 'easy', 'medium', 'hard', null][$s->index],
    ])->create();
    $this->topic = Topic::create(['title' => 'Loops', 'description' => 'Do it again', 'visibility' => 'public', 'owner_id' => $this->owner->user_handle]);
    $this->topic->addProblems($this->problems->take(4)->pluck('id'));
    $this->url = "/topics/{$this->topic->id}";
    /** What is saved: the handles in order, with the level that was chosen */
    $this->shown = fn () => $this->topic->problems()->get()->map(fn ($problem) => $problem->problem_handle.':'.($problem->pivot->level ?? '-'))->all();
});

test('the owner writes an explanation, and visitors read it as safe HTML', function () {
    $this->put("{$this->url}/lesson", ['lesson' => str_repeat('a', 50001)])->assertSessionHasErrors('lesson');
    $this->put("{$this->url}/lesson", ['lesson' => "# Loops\n<script>alert(1)</script>\n[x](javascript:alert(1))"])->assertRedirect($this->url)->assertSessionHasNoErrors();
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('topic.lesson', fn ($text) => str_starts_with($text, '# Loops')));

    // Only the finished page goes to others
    $this->actingAs($this->other)->get($this->url)->assertInertia(fn ($page) => $page->missing('topic.lesson')
        ->where('html', fn ($html) => str_contains($html, '<h1>Loops</h1>') && ! str_contains($html, '<script') && ! str_contains($html, 'javascript:')));

    $this->actingAs($this->owner)->put("{$this->url}/lesson", ['lesson' => ''])->assertSessionHasNoErrors();
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('html', null));
});

test('the owner saves videos and articles in order', function () {
    $video = ['type' => 'video', 'title' => 'Loops in 5 minutes', 'url' => 'https://youtu.be/dQw4w9WgXcQ'];
    $article = ['type' => 'article', 'title' => 'For and while', 'url' => 'https://example.com/loops'];
    $save = fn (array $resources) => $this->putJson("{$this->url}/resources", compact('resources'));

    $save([$video + ['more' => 'x'], $article])->assertOk();
    expect($this->topic->fresh()->resources)->toEqual([$video, $article]);
    $this->actingAs($this->other)->get($this->url)->assertInertia(fn ($page) => $page->where('topic.resources.1.title', 'For and while'));

    $this->actingAs($this->owner);
    $save([['url' => 'javascript:alert(1)'] + $video])->assertJsonValidationErrors('resources.0.url');
    $save([['url' => 'example.com'] + $video])->assertJsonPath('message', 'Write the full link, starting with https://');
    $save([['title' => ''] + $video])->assertJsonPath('message', 'Write a name for the link.');
    $save([['type' => 'film'] + $video])->assertJsonValidationErrors('resources.0.type');
    $save(array_fill(0, 51, $video))->assertJsonValidationErrors('resources');
    expect($this->topic->fresh()->resources)->toEqual([$video, $article]);
    $save([])->assertOk();
    expect($this->topic->fresh()->resources)->toBe([]);
});

test('a problem keeps its own difficulty until the owner gives it another level', function () {
    $this->topic->addProblems(collect([$this->problems[4]->id]));
    $arrange = fn (array $levels) => $this->putJson("{$this->url}/order", compact('levels'));

    $arrange(['easy' => ['p-1', 'p-4'], 'medium' => ['p-0', 'p-2'], 'hard' => [], 'none' => ['p-3']])->assertOk();
    expect(($this->shown)())->toBe(['p-1:-', 'p-4:easy', 'p-0:medium', 'p-2:-', 'p-3:-']);

    // Back to its own difficulty
    $arrange(['easy' => ['p-0', 'p-1'], 'medium' => ['p-2'], 'hard' => ['p-3'], 'none' => ['p-4']])->assertOk();
    expect(($this->shown)())->toBe(['p-0:-', 'p-1:-', 'p-2:-', 'p-3:-', 'p-4:-']);

    // One is missing, one is not in it, one is there twice, and a level we do not have
    $arrange(['easy' => ['p-0']])->assertUnprocessable();
    $arrange(['easy' => ['p-0', 'p-1', 'p-2', 'p-3', 'p-9']])->assertUnprocessable();
    $arrange(['easy' => ['p-0', 'p-1', 'p-2', 'p-3', 'p-3']])->assertUnprocessable();
    $arrange(['expert' => ['p-0', 'p-1', 'p-2', 'p-3', 'p-4']])->assertUnprocessable();
    expect(($this->shown)())->toBe(['p-0:-', 'p-1:-', 'p-2:-', 'p-3:-', 'p-4:-']);
});

test('a problem that is taken out comes back at its level', function () {
    $list = "/my-lists/topic/{$this->topic->id}";
    $this->deleteJson($list, ['problems' => ['p-1']])->assertOk();
    $this->postJson("{$list}/restore", ['problems' => ['p-1'], 'position' => 2, 'level' => 'expert'])->assertUnprocessable();
    $this->postJson("{$list}/restore", ['problems' => ['p-1'], 'position' => 2, 'level' => 'hard'])->assertOk();
    expect(($this->shown)())->toBe(['p-0:-', 'p-1:hard', 'p-2:-', 'p-3:-']);
});

test('the owner gets suggestions about the same thing', function () {
    [$loops, $strings] = [Tag::create(['name' => 'Loops']), Tag::create(['name' => 'Strings'])];
    $names = fn ($user) => collect($this->actingAs($user)->get($this->url)->assertOk()->inertiaPage()['props']['suggestions'])->pluck('problem_handle')->all();
    expect($names($this->owner))->toBe([]);

    // Most of its problems are about loops
    $loops->problems()->attach([$this->problems[0]->id, $this->problems[1]->id]);
    $strings->problems()->attach($this->problems[2]->id);
    $more = Problem::factory()->count(5)->sequence(fn ($s) => ['problem_handle' => "more-{$s->index}", 'difficulty' => $s->index === 0 ? 'hard' : 'easy'])->create();
    $loops->problems()->attach($more->pluck('id'));
    $text = Problem::factory()->create(['problem_handle' => 'text', 'difficulty' => 'medium']);
    $strings->problems()->attach($text->id);
    expect($names($this->owner))->toBe(['more-4', 'more-3', 'more-2', 'more-0'])->and($names($this->other))->toBe([]);

    // The owner knows better
    $this->actingAs($this->owner)->put($this->url, ['title' => 'Loops', 'visibility' => 'public', 'tag_id' => 999])->assertSessionHasErrors('tag_id');
    $this->put($this->url, ['title' => 'Loops', 'visibility' => 'public', 'tag_id' => $strings->id])->assertSessionHasNoErrors();
    expect($names($this->owner))->toBe(['text']);
    $strings->delete();
    expect($names($this->owner))->toHaveCount(4);
});

test('everybody sees what they solved', function () {
    Submission::factory()->create(['problem_id' => $this->problems[0]->id, 'owner_id' => $this->other->user_handle, 'result' => 'succeeded']);
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('states', []));
    $this->actingAs($this->other)->get($this->url)->assertInertia(fn ($page) => $page->where('states', ['p-0' => 'solved']));
});

test('only the owner changes a topic, and a private one opens with its link only', function () {
    $this->put($this->url, ['title' => 'Mine', 'visibility' => 'private', 'description' => 'New'])->assertRedirect($this->url);
    $token = $this->topic->fresh()->share_token;
    expect($this->topic->fresh()->only(['title', 'description']))->toBe(['title' => 'Mine', 'description' => 'New'])->and($token)->not->toBeNull();

    $this->actingAs($this->other);
    $this->put($this->url, ['title' => 'Taken', 'visibility' => 'public'])->assertForbidden();
    $this->put("{$this->url}/lesson", ['lesson' => 'x'])->assertForbidden();
    $this->putJson("{$this->url}/resources", ['resources' => []])->assertForbidden();
    $this->putJson("{$this->url}/order", ['levels' => ['easy' => []]])->assertForbidden();
    $this->delete($this->url)->assertForbidden();
    $this->get($this->url)->assertForbidden();
    $this->get("/topics/shared/{$token}")->assertOk();
    auth()->logout();
    $this->get("/topics/shared/{$token}")->assertOk()->assertInertia(fn ($page) => $page->missing('topic.lesson')->where('states', [])->where('tags', []));
    $this->put("{$this->url}/lesson", ['lesson' => 'x'])->assertRedirect('/login');
});
