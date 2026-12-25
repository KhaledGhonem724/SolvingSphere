<?php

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
            // The owner goes on by filling it
            ->assertRedirect("$url/".$model::max('id'));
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
