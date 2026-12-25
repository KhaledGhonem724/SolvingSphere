<?php

use App\Models\Problem;
use App\Models\Roadmap;
use App\Models\Sheet;
use App\Models\Topic;
use App\Models\User;

beforeEach(function () {
    [$this->owner, $this->other] = User::factory()->count(2)->create();
    $this->actingAs($this->owner);
});

function container(string $model, User $owner, string $visibility = 'public', string $title = 'Mine')
{
    return $model::create([
        'title' => $title, 'description' => '', 'visibility' => $visibility,
        'owner_id' => $owner->user_handle, 'share_token' => $visibility === 'private' ? "token-{$title}" : null,
    ]);
}

dataset('kinds', [
    'sheet' => [Sheet::class, '/sheet', 'sheets', 'sheet'],
    'topic' => [Topic::class, '/topics', 'topics', 'topic'],
    'roadmap' => [Roadmap::class, '/roadmaps', 'roadmaps', 'roadmap'],
]);

test('creating validates and only private ones get a share link', function (string $model, string $url) {
    $this->post($url, ['title' => '', 'visibility' => 'secret'])->assertSessionHasErrors(['title', 'visibility']);
    expect($model::count())->toBe(0);

    foreach (['public', 'private'] as $visibility) {
        $this->post($url, ['title' => $visibility, 'visibility' => $visibility])->assertSessionHasNoErrors()->assertRedirect($url);
    }

    expect($model::where('title', 'public')->sole()->share_token)->toBeNull()
        ->and($model::where('title', 'private')->sole()->share_token)->not->toBeNull()
        ->and($model::pluck('owner_id')->unique()->all())->toBe([$this->owner->user_handle]);
})->with('kinds');

test('the list shows public ones and the private ones of the user', function (string $model, string $url, string $prop) {
    container($model, $this->owner, 'private', 'my-private');
    container($model, $this->other, 'public', 'their-public');
    container($model, $this->other, 'private', 'their-private');

    $titles = collect($this->get($url)->assertOk()->viewData('page')['props'][$prop])->pluck('title');
    expect($titles->sort()->values()->all())->toBe(['my-private', 'their-public']);
})->with('kinds');

test('a private one opens for its owner or by its share link only', function (string $model, string $url, string $prop, string $name) {
    $item = container($model, $this->owner, 'private');

    $this->get("$url/{$item->id}")->assertOk()->assertInertia(fn ($page) => $page->where("$name.id", $item->id));
    $this->actingAs($this->other)->get("$url/{$item->id}")->assertForbidden();

    auth()->logout();
    $this->get("$url/{$item->id}")->assertRedirect('/login');
    $this->get("$url/shared/{$item->share_token}")->assertOk();
    $this->get("$url/shared/wrong")->assertNotFound();
})->with('kinds');

test('only the owner can delete', function (string $model, string $url) {
    $item = container($model, $this->owner);

    $this->actingAs($this->other)->delete("$url/{$item->id}")->assertForbidden();
    expect($model::count())->toBe(1);

    $this->actingAs($this->owner)->delete("$url/{$item->id}")->assertRedirect($url);
    expect($model::count())->toBe(0);
})->with('kinds');

test('problems are added to a sheet once and only the owner removes them', function () {
    $sheet = container(Sheet::class, $this->owner);
    $problems = Problem::factory()->count(2)->create();
    $add = fn (array $handles) => $this->post('/sheet/add-problem', ['sheet_id' => $sheet->id, 'problem_handles' => $handles]);

    $add(['does-not-exist'])->assertSessionHasErrors('problem_handles.0');
    $add([$problems[0]->problem_handle])->assertRedirect("/sheet/{$sheet->id}");
    $add($problems->pluck('problem_handle')->all());
    expect($sheet->problems()->pluck('problems.id')->all())->toBe($problems->pluck('id')->all());

    $url = "/sheet/{$sheet->id}/remove-problem/{$problems[0]->id}";
    $this->actingAs($this->other)->delete($url)->assertForbidden();
    $this->actingAs($this->owner)->delete($url)->assertRedirect();
    expect($sheet->problems()->pluck('problems.id')->all())->toBe([$problems[1]->id]);
});

test('a wrong row is explained, and adding tells what was new', function (string $model, string $url, string $id, Closure $rows, string $row) {
    $item = container($model, $this->owner);
    Problem::factory()->create(['problem_handle' => 'p-1']);
    $add = fn (string ...$handles) => $this->post("$url/add-problem", [$id => $item->id, ...$rows($handles)]);
    $unknown = 'There is no problem with this handle. Type a part of its title and choose it from the list.';

    $add('p-1', 'nope', '')->assertSessionHasErrors([sprintf($row, 1) => $unknown, sprintf($row, 2) => 'Choose a problem.']);
    expect($item->problems()->count())->toBe(0);

    $add('p-1')->assertSessionHas('success', 'Problems added.')->assertSessionMissing('warning');
    $add('p-1')->assertSessionMissing('success')->assertSessionHas('warning', 'Some of these problems were already in the list.');
})->with([
    'sheet' => [Sheet::class, '/sheet', 'sheet_id', fn (array $handles) => ['problem_handles' => $handles], 'problem_handles.%d'],
    'topic' => [Topic::class, '/topics', 'topic_id', fn (array $handles) => ['problems' => array_map(fn ($handle) => ['handle' => $handle], $handles)], 'problems.%d.handle'],
]);

test('a request in the background does not use up the messages of a form', function () {
    $sheet = container(Sheet::class, $this->owner);
    Problem::factory()->create(['problem_handle' => 'p-1']);
    $add = fn (string $handle) => $this->post('/sheet/add-problem', ['sheet_id' => $sheet->id, 'problem_handles' => [$handle]]);
    $background = function () {
        $this->getJson('/problem-search?q=nope')->assertOk();
        $this->getJson('/chat/unread')->assertOk();
    };

    $add('nope');
    $background();
    $this->get("/sheet/{$sheet->id}/add-problem")->assertInertia(fn ($page) => $page->has('errors', 1));

    $add('p-1');
    $background();
    $this->get("/sheet/{$sheet->id}")->assertInertia(fn ($page) => $page->where('flash.success', 'Problems added.'));

    // The page has shown it, so it does not come back
    $background();
    $this->get("/sheet/{$sheet->id}")->assertInertia(fn ($page) => $page->where('flash.success', null)->has('errors', 0));
});

test('a roadmap asks for a topic when every row is empty', function () {
    $roadmap = container(Roadmap::class, $this->owner);

    $this->post('/roadmaps/add-topic', ['roadmap_id' => $roadmap->id, 'topics' => []])->assertSessionHasErrors(['topics' => 'Choose a topic.']);
});

test('a topic keeps the external link of its problems', function () {
    $topic = container(Topic::class, $this->owner);
    $problem = Problem::factory()->create(['problem_handle' => 'p-1']);

    $this->post('/topics/add-problem', ['topic_id' => $topic->id, 'problems' => [['handle' => 'p-1', 'external_link' => 'https://example.com/a']]])
        ->assertRedirect("/topics/{$topic->id}");
    expect($topic->problems()->sole()->pivot->external_link)->toBe('https://example.com/a');

    $this->delete("/topics/{$topic->id}/remove-problem/p-1")->assertRedirect();
    expect($topic->problems()->count())->toBe(0);
});

test('a roadmap takes visible topics but never a private topic of someone else', function () {
    $roadmap = container(Roadmap::class, $this->owner);
    $mine = container(Topic::class, $this->owner, 'private', 'mine');
    $public = container(Topic::class, $this->other, 'public', 'public');
    $secret = container(Topic::class, $this->other, 'private', 'secret');
    $public->problems()->attach(Problem::factory()->create());
    $add = fn (array $topics) => $this->post('/roadmaps/add-topic', [
        'roadmap_id' => $roadmap->id, 'topics' => array_map(fn ($topic) => ['id' => $topic->id], $topics),
    ]);

    $add([$mine, $secret])->assertForbidden();
    expect($roadmap->topics()->count())->toBe(0);

    $add([$public, $mine])->assertRedirect("/roadmaps/{$roadmap->id}");
    $this->get("/roadmaps/{$roadmap->id}")->assertInertia(fn ($page) => $page
        ->where('roadmap.topics.0.title', 'public')->where('roadmap.topics.0.problems_count', 1)->where('roadmap.topics.1.title', 'mine'));

    // In the order they were added, whichever columns are read
    expect($roadmap->topics()->pluck('title')->all())->toBe(['public', 'mine']);

    $this->delete("/roadmaps/{$roadmap->id}/remove-topic/{$mine->id}")->assertRedirect();
    expect($roadmap->topics()->pluck('title')->all())->toBe(['public']);
});
