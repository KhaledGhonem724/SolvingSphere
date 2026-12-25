<?php

use App\Models\Problem;
use App\Models\Roadmap;
use App\Models\Submission;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->owner, $this->walker] = User::factory()->count(2)->create();
    $this->actingAs($this->owner);
    $this->topic = fn (string $title, string $visibility = 'public', ?User $owner = null) => Topic::create([
        'title' => $title, 'description' => '', 'visibility' => $visibility, 'owner_id' => ($owner ?? $this->owner)->user_handle,
        'share_token' => $visibility === 'private' ? "token-{$title}" : null,
    ]);
    [$this->a, $this->b, $this->c] = array_map($this->topic, ['A', 'B', 'C']);
    $this->problems = Problem::factory()->count(3)->sequence(fn ($s) => ['problem_handle' => "p-{$s->index}", 'title' => "P{$s->index}", 'difficulty' => ['hard', 'easy', 'easy'][$s->index]])->create();
    $this->a->addProblems($this->problems->take(2)->pluck('id'));
    $this->b->addProblems($this->problems->slice(2)->pluck('id'));
    $this->roadmap = Roadmap::create(['title' => 'Start', 'description' => 'D', 'visibility' => 'public', 'owner_id' => $this->owner->user_handle]);
    foreach ([$this->a, $this->b, $this->c] as $topic) {
        $this->roadmap->addTopic($topic);
    }
    $this->url = "/roadmaps/{$this->roadmap->id}";
    $this->titles = fn () => $this->roadmap->topics()->pluck('title')->all();
    $this->submit = fn (int $index, string $result = 'succeeded') => Submission::factory()->create([
        'owner_id' => $this->walker->user_handle, 'problem_id' => $this->problems[$index]->id, 'result' => $result,
    ]);
    $this->path = fn (?string $url = null) => $this->get($url ?? $this->url)->assertOk()->inertiaPage()['props']['path'];
});

test('topics added later go to the end', function () {
    $this->postJson("{$this->url}/topics", ['id' => ($this->topic)('D')->id])->assertOk();
    $this->postJson("{$this->url}/topics", ['id' => ($this->topic)('E')->id])->assertOk();
    // Adding one again changes nothing
    $this->postJson("{$this->url}/topics", ['id' => $this->a->id])->assertOk();
    expect(($this->titles)())->toBe(['A', 'B', 'C', 'D', 'E'])
        ->and(DB::table('roadmap_topic')->orderBy('order')->pluck('order')->all())->toBe([1, 2, 3, 4, 5]);

    $this->postJson("{$this->url}/topics", [])->assertUnprocessable();
    $this->postJson("{$this->url}/topics", ['id' => 999])->assertUnprocessable();
});

test('a new topic is made with the name that was written', function () {
    $this->put($this->url, ['title' => 'Start', 'visibility' => 'private'])->assertRedirect($this->url)->assertSessionHasNoErrors();
    $this->postJson("{$this->url}/topics", ['title' => 'Graphs'])->assertOk();
    $topic = Topic::firstWhere('title', 'Graphs');
    expect(($this->titles)())->toBe(['A', 'B', 'C', 'Graphs'])
        ->and($topic->only(['owner_id', 'visibility']))->toBe(['owner_id' => $this->owner->user_handle, 'visibility' => 'private'])
        ->and($topic->share_token)->not->toBeNull();
});

test('a private topic of someone else is never added, and one closed later is hidden', function () {
    $secret = ($this->topic)('Secret', 'private', $this->walker);
    $this->postJson("{$this->url}/topics", ['id' => $secret->id])->assertForbidden();
    expect(($this->titles)())->toBe(['A', 'B', 'C']);

    $theirs = ($this->topic)('Theirs', 'public', $this->walker);
    $this->postJson("{$this->url}/topics", ['id' => $theirs->id])->assertOk();
    $theirs->setVisibility('private');
    $theirs->save();
    $path = ($this->path)();
    expect($path['stations'][3])->toBe(['id' => $theirs->id, 'open' => false])->and($path['total'])->toBe(3);
    $this->get($this->url)->assertDontSee($theirs->share_token);

    // Not even its own owner finds it on the way of others
    $this->actingAs($this->walker);
    expect(($this->path)()['stations'])->toHaveCount(3);
    $this->putJson("{$this->url}/topics/{$theirs->id}/done", ['done' => true])->assertNotFound();
});

test('a private topic of the owner opens with its link for others', function () {
    $this->postJson("{$this->url}/topics", ['id' => ($this->topic)('Mine', 'private')->id])->assertOk();
    expect(($this->path)()['stations'][3]['url'])->toStartWith('/topics/')->not->toContain('shared');
    $this->actingAs($this->walker);
    $url = ($this->path)()['stations'][3]['url'];
    expect($url)->toBe('/topics/shared/token-Mine');
    $this->get($url)->assertOk();
});

test('the owner puts the stations in order and takes them out', function () {
    [$a, $b, $c] = [$this->a->id, $this->b->id, $this->c->id];
    $this->putJson("{$this->url}/order", ['topics' => [$c, $a, $b]])->assertOk();
    expect(($this->titles)())->toBe(['C', 'A', 'B']);

    foreach ([[$a, $b], [$a, $b, 999], [$a, $b, $b], [$a, $a, $b, $c]] as $topics) {
        $this->putJson("{$this->url}/order", compact('topics'))->assertUnprocessable();
    }
    expect(($this->titles)())->toBe(['C', 'A', 'B']);

    $this->deleteJson("{$this->url}/topics/{$a}")->assertOk();
    $this->deleteJson("{$this->url}/topics/{$a}")->assertNotFound();
    expect(($this->titles)())->toBe(['C', 'B'])->and(Topic::find($a))->not->toBeNull();
});

test('only the owner changes a roadmap', function () {
    $this->actingAs($this->walker);
    $this->put($this->url, ['title' => 'Taken', 'visibility' => 'public'])->assertForbidden();
    $this->postJson("{$this->url}/topics", ['title' => 'X'])->assertForbidden();
    $this->putJson("{$this->url}/order", ['topics' => [$this->a->id]])->assertForbidden();
    $this->deleteJson("{$this->url}/topics/{$this->a->id}")->assertForbidden();
    expect(($this->titles)())->toBe(['A', 'B', 'C'])->and(Topic::where('title', 'X')->exists())->toBeFalse();
});

test('progress and the next step follow what is solved', function () {
    $this->actingAs($this->walker);
    // A new station begins with its lesson
    expect(($this->path)())->toMatchArray(['done' => 0, 'total' => 3, 'percent' => 0,
        'next' => ['number' => 1, 'id' => $this->a->id, 'station' => 'A', 'title' => 'A', 'url' => "/topics/{$this->a->id}"]]);

    // Then the problems from easy to hard
    ($this->submit)(1, 'failed');
    expect(($this->path)()['next']['url'])->toBe('/problems/p-1');
    ($this->submit)(1);
    $path = ($this->path)();
    expect($path['next']['url'])->toBe('/problems/p-0')->and($path['percent'])->toBe(16)->and($path['stations'][0])->toMatchArray(['solved' => 1, 'problems' => 2, 'done' => false]);

    ($this->submit)(0);
    $path = ($this->path)();
    expect($path['done'])->toBe(1)->and($path['percent'])->toBe(33)->and($path['next']['station'])->toBe('B')->and($path['stations'][0]['done'])->toBeTrue();

    ($this->submit)(2);
    // A station without problems is done when the user says so
    $done = fn (bool $done) => $this->putJson("{$this->url}/topics/{$this->c->id}/done", compact('done'))->assertOk();
    expect(($this->path)()['next']['station'])->toBe('C');
    $done(true);
    $done(true);
    expect(($this->path)())->toMatchArray(['done' => 3, 'percent' => 100, 'next' => null]);
    $done(false);
    expect(($this->path)()['next']['station'])->toBe('C');

    // Others have their own progress
    $this->actingAs($this->owner);
    expect(($this->path)()['done'])->toBe(0);
});

test('a roadmap that was started is on the home page until it is finished or left', function () {
    $this->actingAs($this->walker);
    $paths = fn () => $this->get('/dashboard')->assertOk()->inertiaPage()['props']['paths'];
    expect($paths())->toBe([]);

    ($this->submit)(1);
    $this->post("{$this->url}/start")->assertRedirect('/problems/p-0');
    $this->post("{$this->url}/start");
    expect($paths())->toHaveCount(1)->and($paths()[0])->toMatchArray(['title' => 'Start', 'url' => $this->url, 'percent' => 16])
        ->and($paths()[0]['next'])->toMatchArray(['number' => 1, 'station' => 'A', 'url' => '/problems/p-0']);
    $this->get('/roadmaps')->assertInertia(fn ($page) => $page->where("started.{$this->roadmap->id}", 16));
    $this->get("/topics/{$this->b->id}")->assertInertia(fn ($page) => $page
        ->where('paths', [['title' => 'Start', 'url' => $this->url, 'number' => 2, 'total' => 3, 'after' => ['title' => 'C', 'url' => "/topics/{$this->c->id}"]]]));

    $this->from($this->url)->delete("{$this->url}/start")->assertRedirect($this->url);
    expect($paths())->toBe([]);
    $this->get("/topics/{$this->b->id}")->assertInertia(fn ($page) => $page->where('paths', []));

    $this->post("{$this->url}/start");
    ($this->submit)(0);
    ($this->submit)(2);
    $this->putJson("{$this->url}/topics/{$this->c->id}/done", ['done' => true]);
    expect($paths())->toBe([]);
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('started', true)->where('path.percent', 100));
});

test('a private roadmap is walked with its link, until it gets a new one', function () {
    $this->put($this->url, ['title' => 'Start', 'visibility' => 'private']);
    $token = $this->roadmap->fresh()->share_token;
    $this->actingAs($this->walker);
    $paths = fn () => $this->get('/dashboard')->assertOk()->inertiaPage()['props']['paths'];

    $this->post("{$this->url}/start")->assertForbidden();
    $this->post("{$this->url}/start", ['token' => 'wrong'])->assertForbidden();
    $this->putJson("{$this->url}/topics/{$this->c->id}/done", ['done' => true])->assertForbidden();
    $this->post("{$this->url}/start", ['token' => $token])->assertRedirect("/topics/{$this->a->id}");
    $this->putJson("{$this->url}/topics/{$this->c->id}/done", ['done' => true, 'token' => $token])->assertOk();
    expect($paths()[0]['url'])->toBe("/roadmaps/shared/{$token}")->and(($this->path)($paths()[0]['url'])['done'])->toBe(1);

    $this->actingAs($this->owner)->put($this->url, ['title' => 'Start', 'visibility' => 'public']);
    $this->put($this->url, ['title' => 'Start', 'visibility' => 'private']);
    $this->actingAs($this->walker);
    expect($paths())->toBe([]);
});

test('a guest with the link sees the stations without progress', function () {
    $this->put($this->url, ['title' => 'Start', 'visibility' => 'private']);
    auth()->logout();
    $this->get('/roadmaps/shared/'.$this->roadmap->fresh()->share_token)->assertOk()
        ->assertInertia(fn ($page) => $page->has('path.stations', 3)->where('path.percent', 0)->where('started', false));
    $this->post("{$this->url}/start")->assertRedirect('/login');
});

test('the picker finds topics the user may see', function () {
    ($this->topic)('Array secret', 'private', $this->walker);
    ($this->topic)('Array mine', 'private');
    ($this->topic)('Array theirs', 'public', $this->walker);
    expect($this->getJson('/topic-picker?q=array')->assertOk()->json('*.title'))->toBe(['Array mine', 'Array theirs'])
        ->and($this->getJson('/topic-picker')->json())->toHaveCount(5);
});
