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
        $this->post($url, ['title' => $visibility, 'visibility' => $visibility])->assertSessionHasNoErrors()
            // The owner of a sheet or topic goes on by adding problems
            ->assertRedirect($model === Roadmap::class ? $url : "$url/".$model::max('id'));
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

test('a request in the background does not use up the messages of a form', function () {
    $background = function () {
        $this->getJson('/problem-search?q=nope')->assertOk();
        $this->getJson('/chat/unread')->assertOk();
    };

    $this->from('/sheet/create')->post('/sheet', ['title' => '', 'visibility' => 'public'])->assertRedirect('/sheet/create');
    $background();
    $this->get('/sheet/create')->assertInertia(fn ($page) => $page->has('errors', 1));

    $url = $this->post('/sheet', ['title' => 'Mine', 'visibility' => 'public'])->headers->get('Location');
    $background();
    $this->get($url)->assertInertia(fn ($page) => $page->where('flash.success', 'Sheet created successfully.'));

    // The page has shown it, so it does not come back
    $background();
    $this->get($url)->assertInertia(fn ($page) => $page->where('flash.success', null)->has('errors', 0));
});

test('a roadmap asks for a topic when every row is empty', function () {
    $roadmap = container(Roadmap::class, $this->owner);

    $this->post('/roadmaps/add-topic', ['roadmap_id' => $roadmap->id, 'topics' => []])->assertSessionHasErrors(['topics' => 'Choose a topic.']);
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
