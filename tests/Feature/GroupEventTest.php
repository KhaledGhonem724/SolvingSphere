<?php

use App\Models\Blog;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\GroupPost;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;

beforeEach(function () {
    $this->freezeSecond();
    [$this->admin, $this->ali, $this->mona, $this->stranger] = User::factory()->count(4)->sequence(
        ['name' => 'Admin'], ['name' => 'Ali'], ['name' => 'Mona'], ['name' => 'Stranger'],
    )->create();
    $this->group = Group::create(['name' => 'Team', 'membership' => 'apply', 'owner_id' => $this->admin->user_handle]);
    foreach ([[$this->admin, 'admin'], [$this->ali, 'member'], [$this->mona, 'member']] as [$user, $role]) {
        $this->group->people()->attach($user->user_handle, ['role' => $role, 'status' => 'active']);
    }
    $tests = json_encode([['input' => '1', 'output' => '1']]);
    [$this->a, $this->b] = Problem::factory()->count(2)->create(['testcases' => $tests]);
    $this->url = "/groups/{$this->group->id}";

    $this->event = function (string $type, $start, $end) {
        $event = $this->group->events()->create(['type' => $type, 'title' => 'E', 'user_id' => $this->admin->user_handle, 'starts_at' => $start, 'ends_at' => $end]);
        $event->problems()->sync([$this->a->id => ['position' => 0], $this->b->id => ['position' => 1]]);

        return $event;
    };
    $this->submit = fn (User $user, Problem $problem, string $result, $at) => Submission::factory()->create([
        'owner_id' => $user->user_handle, 'problem_id' => $problem->id, 'status' => 'done', 'result' => $result, 'created_at' => $at,
    ]);
});

test('members post and reply, others cannot read or write', function () {
    $this->actingAs($this->stranger)->post("{$this->url}/posts", ['content' => 'x'])->assertForbidden();
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('posts', null));

    $this->actingAs($this->ali)->post("{$this->url}/posts", ['content' => 'Hello'])->assertSessionHasNoErrors();
    $post = GroupPost::sole();
    expect($this->mona->notifications()->count())->toBe(1)->and($this->ali->notifications()->count())->toBe(0);

    $this->actingAs($this->mona)->post("{$this->url}/posts", ['content' => 'Hi', 'parent_id' => $post->id])->assertSessionHasNoErrors();
    $reply = GroupPost::latest('id')->first();
    $this->post("{$this->url}/posts", ['content' => 'Hi', 'parent_id' => $reply->id])->assertSessionHasErrors('parent_id');
    expect($this->ali->notifications()->count())->toBe(1)->and($this->admin->notifications()->count())->toBe(1);

    $this->patch("{$this->url}/posts/{$post->id}/pin")->assertForbidden();
    $this->delete("{$this->url}/posts/{$post->id}")->assertForbidden();
    $this->actingAs($this->admin)->patch("{$this->url}/posts/{$post->id}/pin")->assertRedirect();
    $this->get($this->url)->assertInertia(fn ($page) => $page->where('posts.data.0.is_pinned', true)->has('posts.data.0.replies', 1));

    $other = Group::create(['name' => 'Other', 'membership' => 'open', 'owner_id' => $this->admin->user_handle]);
    $other->people()->attach($this->admin->user_handle, ['role' => 'admin', 'status' => 'active']);
    $this->delete("/groups/{$other->id}/posts/{$post->id}")->assertNotFound();
    $this->delete("{$this->url}/posts/{$post->id}")->assertRedirect();
    expect(GroupPost::count())->toBe(0);
});

test('admins make assignments and contests, and the times are stored in the zone of the site', function () {
    $data = ['type' => 'contest', 'title' => 'Cup', 'starts_at' => now()->addHour()->utc()->toIso8601ZuluString(),
        'ends_at' => now()->addHours(3)->utc()->toIso8601ZuluString(), 'problems' => [$this->b->problem_handle, $this->a->problem_handle]];
    $this->actingAs($this->ali)->post("{$this->url}/events", $data)->assertForbidden();
    $this->get("{$this->url}/events/create")->assertForbidden();

    $this->actingAs($this->admin)->post("{$this->url}/events", ['ends_at' => $data['starts_at'], 'starts_at' => $data['ends_at']] + $data)->assertSessionHasErrors('ends_at');
    $this->post("{$this->url}/events", ['problems' => ['nope']] + $data)->assertSessionHasErrors('problems.0');
    $empty = Problem::factory()->create(['testcases' => '[]']);
    $this->post("{$this->url}/events", ['problems' => [$empty->problem_handle]] + $data)->assertSessionHasErrors('problems');

    $this->post("{$this->url}/events", $data)->assertSessionHasNoErrors();
    $event = GroupEvent::sole();
    expect($event->starts_at->equalTo(now()->addHour()))->toBeTrue()
        ->and($event->problems->pluck('id')->all())->toBe([$this->b->id, $this->a->id])
        ->and($this->ali->notifications()->count())->toBe(1);

    // Members wait for the problems
    $this->get("{$this->url}/events/{$event->id}")->assertInertia(fn ($page) => $page->has('problems', 2));
    $this->actingAs($this->ali)->get("{$this->url}/events/{$event->id}")
        ->assertInertia(fn ($page) => $page->has('problems', 0)->where('canSeeProblems', false))->assertDontSee($this->a->problem_handle);
    $this->put("{$this->url}/events/{$event->id}", $data)->assertForbidden();
    $this->delete("{$this->url}/events/{$event->id}")->assertForbidden();
    $this->actingAs($this->stranger)->get("{$this->url}/events/{$event->id}")->assertNotFound();

    $this->travel(2)->hours();
    $this->actingAs($this->ali)->get("{$this->url}/events/{$event->id}")->assertInertia(fn ($page) => $page->has('problems', 2)->where('event.state', 'running'));
    $this->actingAs($this->admin)->put("{$this->url}/events/{$event->id}", ['title' => 'New', 'problems' => [$this->a->problem_handle]] + $data)->assertSessionHasNoErrors();
    expect($event->refresh()->title)->toBe('New')->and($event->problems)->toHaveCount(1);
    $this->delete("{$this->url}/events/{$event->id}")->assertRedirect("{$this->url}?tab=events");
    expect(GroupEvent::count())->toBe(0);
});

test('an assignment counts earlier solutions and marks late ones', function () {
    $event = ($this->event)('assignment', now()->subDays(3), now()->subDay());
    ($this->submit)($this->ali, $this->a, 'succeeded', now()->subDays(5));
    ($this->submit)($this->ali, $this->b, 'succeeded', now());
    ($this->submit)($this->mona, $this->a, 'failed', now()->subDays(2));

    $this->actingAs($this->ali)->get("{$this->url}/events/{$event->id}")->assertInertia(fn ($page) => $page
        ->has('results', 3)
        ->where('results.0.name', 'Ali')->where('results.0.solved', 1)
        ->where('results.0.cells.0.state', 'solved')->where('results.0.cells.1.state', 'late')
        ->where('results.1.rank', 2)->where('results.2.rank', 2)->where('results.2.cells.0.state', 'tried'));
});

test('a contest ranks by solved problems, then by time and wrong tries', function () {
    $start = now()->subHour();
    $event = ($this->event)('contest', $start, now()->addHour());
    ($this->submit)($this->ali, $this->a, 'succeeded', $start->copy()->subDay()); // Before the contest: not counted
    ($this->submit)($this->ali, $this->a, 'failed', $start->copy()->addMinutes(5));
    ($this->submit)($this->ali, $this->a, 'succeeded', $start->copy()->addMinutes(10));
    ($this->submit)($this->mona, $this->a, 'succeeded', $start->copy()->addMinutes(25));

    $this->actingAs($this->ali)->get("{$this->url}/events/{$event->id}")->assertInertia(fn ($page) => $page
        ->has('results', 2)
        ->where('results.0.name', 'Mona')->where('results.0.penalty', 25)
        ->where('results.1.name', 'Ali')->where('results.1.penalty', 30)->where('results.1.cells.0.wrong', 1));
});

test('during a contest there are no hints and no reading of the code of others', function () {
    ($this->event)('contest', now()->subHour(), now()->addHour());
    $submission = ($this->submit)($this->ali, $this->a, 'failed', now());
    $submission->update(['ai_response' => null]);

    $this->actingAs($this->ali)->post("/submissions/{$submission->id}/ai-hint")->assertSessionHasErrors('hint');
    $this->get("/submissions/{$submission->id}")->assertInertia(fn ($page) => $page->where('locked', false)->where('submission.code', $submission->code));
    $this->actingAs($this->mona)->get("/submissions/{$submission->id}")
        ->assertInertia(fn ($page) => $page->where('locked', true)->where('submission.code', '')->where('submission.judge_results', null));

    $this->travel(2)->hours();
    $this->get("/submissions/{$submission->id}")->assertInertia(fn ($page) => $page->where('submission.code', $submission->code));
});

test('the ranking counts each problem once, on the day it was first solved', function () {
    ($this->submit)($this->ali, $this->a, 'succeeded', now()->subDays(20));
    ($this->submit)($this->ali, $this->a, 'succeeded', now());
    ($this->submit)($this->mona, $this->a, 'succeeded', now()->subDay());

    $this->actingAs($this->ali)->get("{$this->url}?tab=ranking")
        ->assertInertia(fn ($page) => $page->where('ranking.0.name', 'Mona')->where('ranking.0.total', 1)->where('ranking.1.total', 0));
    $this->get("{$this->url}?tab=ranking&period=all")
        ->assertInertia(fn ($page) => $page->where('ranking.0.name', 'Ali')->where('ranking.0.rank', 1)->where('ranking.1.rank', 1)->where('ranking.2.rank', 3));
});

test('home lists running events of my groups, and drafts are not shared', function () {
    ($this->event)('assignment', now()->subDay(), now()->addDay());
    ($this->submit)($this->ali, $this->a, 'succeeded', now());
    $this->actingAs($this->ali)->get('/dashboard')->assertInertia(fn ($page) => $page->has('events', 1)->where('events.0.solved_count', 1)->where('events.0.problems_count', 2));
    $this->actingAs($this->stranger)->get('/dashboard')->assertInertia(fn ($page) => $page->has('events', 0));

    $draft = Blog::factory()->create(['owner_id' => $this->ali->user_handle, 'is_draft' => true]);
    $this->actingAs($this->ali)->get("{$this->url}?tab=shared")->assertInertia(fn ($page) => $page->has('shareable', 0));
    $this->post("{$this->url}/items", ['type' => 'blogs', 'id' => $draft->id])->assertStatus(422);
});
