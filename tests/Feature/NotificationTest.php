<?php

use App\Models\Announcement;
use App\Models\Badge;
use App\Models\Blog;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleAndAuthoritySeeder;

beforeEach(function () {
    [$this->owner, $this->user, $this->third] = User::factory()->count(3)->create(['max_streak' => 0]);
    $this->kinds = fn (User $user) => $user->notifications()->pluck('type')->all();
});

test('a comment tells the author of the blog, and a reply tells the person answered', function () {
    $blog = Blog::factory()->create(['owner_id' => $this->owner->user_handle, 'title' => 'Graphs']);
    $comment = function (User $user, ?int $parent = null) use ($blog) {
        $this->actingAs($user)->post("/blogs/{$blog->id}/comments", ['content' => 'Hi', 'parent_id' => $parent])->assertSessionHasNoErrors();

        return $blog->comments()->latest('id')->value('id');
    };

    $first = $comment($this->user);
    $comment($this->owner, $first);
    expect(($this->kinds)($this->owner))->toBe(['comment'])->and(($this->kinds)($this->user))->toBe(['reply']);

    // Answering yourself on your own blog is not news
    $comment($this->owner, $comment($this->owner));
    expect($this->owner->notifications()->count())->toBe(1);

    // One comment gives one notification, even when the blog's author is also the person answered
    $comment($this->third, $blog->comments()->where('commenter_id', $this->owner->user_handle)->value('id'));
    expect($this->owner->notifications()->pluck('type')->sort()->values()->all())->toBe(['comment', 'reply'])
        ->and($this->user->notifications()->sole()->data)->toEqual(['subject' => 'Graphs', 'url' => "/blogs/{$blog->id}", 'actor' => $this->owner->name]);
});

test('a comment cannot answer a comment of another blog or be written on a hidden blog', function () {
    [$blog, $other] = Blog::factory()->count(2)->create(['owner_id' => $this->owner->user_handle]);
    $this->actingAs($this->user)->post("/blogs/{$other->id}/comments", ['content' => 'Hi']);

    $this->post("/blogs/{$blog->id}/comments", ['content' => 'Hi', 'parent_id' => $other->comments()->value('id')])->assertSessionHasErrors('parent_id');
    $blog->update(['status' => 'hidden']);
    $this->post("/blogs/{$blog->id}/comments", ['content' => 'Hi'])->assertNotFound();
});

test('groups tell their admins about requests and people about invitations and acceptance', function () {
    $this->actingAs($this->owner)->post('/groups', ['name' => 'G', 'membership' => 'apply']);
    $group = Group::sole();

    $this->actingAs($this->user)->post("/groups/{$group->id}/join");
    expect(($this->kinds)($this->owner))->toBe(['group_request']);

    $this->actingAs($this->owner)->patch("/groups/{$group->id}/members/{$this->user->user_handle}", ['action' => 'approve']);
    $this->post("/groups/{$group->id}/invite", ['user_handle' => $this->third->user_handle])->assertSessionHasNoErrors();
    expect(($this->kinds)($this->user))->toBe(['group_joined'])->and(($this->kinds)($this->third))->toBe(['group_invite']);
});

test('a badge is announced only the first time', function () {
    $badge = Badge::create(['title' => 'Star', 'goal' => 'Shine']);
    $badge->giveTo($this->user);
    $badge->giveTo($this->user);

    expect($this->user->notifications()->sole()->data['subject'])->toBe('Star');
});

test('announcements reach the people they are for and leave the bell when deleted', function () {
    $this->seed(RoleAndAuthoritySeeder::class);
    $admin = fn (string $role) => User::factory()->create(['role_id' => Role::where('name', $role)->value('id'), 'status' => 'admin']);
    [$boss, $analyst] = [$admin('Super Admin'), $admin('Data Analyst')];
    $send = fn (string $audience) => $this->actingAs($boss)->post('/staff/announcements', ['title' => $audience, 'content' => 'C', 'audience' => $audience])->assertSessionHasNoErrors();

    $send('everyone');
    $send('admins');
    $subjects = fn (User $user) => $user->notifications()->get()->pluck('data.subject')->sort()->values()->all();
    expect($subjects($this->user))->toBe(['everyone'])->and($subjects($analyst))->toBe(['admins', 'everyone'])->and($subjects($boss))->toBe([]);

    $this->delete('/staff/announcements/'.Announcement::where('title', 'everyone')->value('id'));
    expect($subjects($this->user))->toBe([])->and($subjects($analyst))->toBe(['admins']);
});

test('the bell lists, opens and clears only the user\'s own notifications', function () {
    foreach (['A', 'B'] as $title) {
        Badge::create(['title' => $title, 'goal' => 'x'])->giveTo($this->user);
    }
    $id = $this->user->notifications()->value('id');

    $this->getJson('/notifications/recent')->assertUnauthorized();
    $this->actingAs($this->third)->get("/notifications/{$id}/open")->assertNotFound();
    $this->post('/notifications/read-all');

    $this->actingAs($this->user)->getJson('/notifications/recent')->assertOk()->assertJsonPath('unread', 2)->assertJsonCount(2, 'items');
    $this->get("/notifications/{$id}/open")->assertRedirect('/profile');
    $this->get('/notifications')->assertOk()->assertInertia(fn ($page) => $page->has('items.data', 2)->where('unreadNotifications', 1));
    $this->post('/notifications/read-all');
    expect($this->user->unreadNotifications()->count())->toBe(0);
});

test('a kind that is turned off is not stored', function () {
    $this->actingAs($this->user)->put('/settings/notifications', ['muted' => ['nope']])->assertSessionHasErrors('muted.0');
    $this->put('/settings/notifications', ['muted' => ['badge']])->assertSessionHasNoErrors();
    $this->get('/settings/notifications')->assertInertia(fn ($page) => $page->where('muted', ['badge']));

    Badge::create(['title' => 'Star', 'goal' => 'x'])->giveTo($this->user->fresh());
    expect($this->user->notifications()->count())->toBe(0);

    $this->put('/settings/notifications', ['muted' => []])->assertSessionHasNoErrors();
    expect($this->user->fresh()->muted_notifications)->toBe([]);
});
