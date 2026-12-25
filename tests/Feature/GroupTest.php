<?php

use App\Models\Authority;
use App\Models\Group;
use App\Models\Role;
use App\Models\Sheet;
use App\Models\User;

beforeEach(function () {
    [$this->owner, $this->user, $this->third] = User::factory()->count(3)->create();
    $this->actingAs($this->owner);
    $this->make = function (string $membership) {
        $this->actingAs($this->owner)->post('/groups', ['name' => "G {$membership}", 'membership' => $membership])->assertSessionHasNoErrors();

        return Group::latest('id')->first();
    };
    $this->status = fn (Group $group, User $user) => $group->people()->find($user->user_handle)?->pivot->status;
});

test('the creator owns the group and is its admin, and only the owner edits or deletes it', function () {
    $group = ($this->make)('open');
    $me = $group->people()->sole();
    expect($me->user_handle)->toBe($this->owner->user_handle)->and($me->pivot->role)->toBe('admin');

    $this->actingAs($this->user)->get("/groups/{$group->id}/edit")->assertForbidden();
    $this->put("/groups/{$group->id}", ['name' => 'x', 'membership' => 'open'])->assertForbidden();
    $this->delete("/groups/{$group->id}")->assertForbidden();

    $this->actingAs($this->owner)->get("/groups/{$group->id}/edit")->assertOk();
    $this->put("/groups/{$group->id}", ['name' => 'New', 'membership' => 'apply'])->assertRedirect("/groups/{$group->id}/edit");
    expect($group->fresh()->name)->toBe('New');
    $this->delete("/groups/{$group->id}")->assertRedirect('/communities');
    expect(Group::count())->toBe(0);
});

test('an open group is joined at once and can be left, but not by its owner', function () {
    $group = ($this->make)('open');

    $this->actingAs($this->user)->post("/groups/{$group->id}/join");
    expect(($this->status)($group, $this->user))->toBe('active');
    $this->delete("/groups/{$group->id}/leave");
    expect(($this->status)($group, $this->user))->toBeNull();

    $this->actingAs($this->owner)->delete("/groups/{$group->id}/leave")->assertSessionHas('error');
    expect(($this->status)($group, $this->owner))->toBe('active');
});

test('a request waits for a group admin and shows nothing until then', function () {
    $group = ($this->make)('apply');

    $this->actingAs($this->user)->post("/groups/{$group->id}/join");
    expect(($this->status)($group, $this->user))->toBe('requested');
    $this->get("/groups/{$group->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->where('canSee', false)->where('members', [])->where('requests', 0)->where('items', []));

    // Not even the person who asked can accept it
    $url = "/groups/{$group->id}/manage/requests";
    $this->post($url, ['handles' => [$this->user->user_handle]])->assertForbidden();

    $this->actingAs($this->owner)->get("/groups/{$group->id}")->assertInertia(fn ($page) => $page->where('requests', 1));
    $this->post($url, ['handles' => [$this->user->user_handle]])->assertRedirect();
    $this->actingAs($this->user)->get("/groups/{$group->id}?tab=members")->assertInertia(fn ($page) => $page->where('canSee', true)->has('members', 2));
});

test('a private group is invisible and closed without an invitation', function () {
    $group = ($this->make)('invite');

    $this->actingAs($this->user)->get('/communities')->assertInertia(fn ($page) => $page->has('groups.data', 0));
    $this->get("/groups/{$group->id}")->assertNotFound();
    $this->post("/groups/{$group->id}/join")->assertNotFound();
    $this->post("/groups/{$group->id}/invite", ['user_handle' => $this->user->user_handle])->assertNotFound();

    $this->actingAs($this->owner)->post("/groups/{$group->id}/invite", ['user_handle' => 'nobody'])->assertSessionHasErrors('user_handle');
    $this->post("/groups/{$group->id}/invite", ['user_handle' => $this->user->user_handle])->assertSessionHasNoErrors();
    expect(($this->status)($group, $this->user))->toBe('invited');

    $this->actingAs($this->user)->get('/communities')->assertInertia(fn ($page) => $page->where('groups.data.0.my_status', 'invited'));
    $this->post("/groups/{$group->id}/join");
    expect(($this->status)($group, $this->user))->toBe('active');
});

test('only the owner changes admins, and admins remove members only', function () {
    $group = ($this->make)('open');
    foreach ([$this->user, $this->third] as $person) {
        $this->actingAs($person)->post("/groups/{$group->id}/join");
    }
    $url = fn (User $user) => "/groups/{$group->id}/members/{$user->user_handle}";

    $this->patch($url($this->third), ['role' => 'admin'])->assertForbidden();
    $this->actingAs($this->owner)->patch($url($this->user), ['role' => 'admin'])->assertRedirect();

    $this->actingAs($this->user)->patch($url($this->third), ['role' => 'admin'])->assertForbidden();
    $this->delete($url($this->owner))->assertForbidden();
    $this->delete($url($this->third))->assertRedirect();
    expect(($this->status)($group, $this->third))->toBeNull();
});

test('members share their own items only, and a private sheet opens by its share link', function () {
    $group = ($this->make)('open');
    $sheet = fn (User $owner) => Sheet::create([
        'title' => 'S', 'description' => '', 'visibility' => 'private', 'owner_id' => $owner->user_handle, 'share_token' => "t-{$owner->user_handle}",
    ]);
    $mine = $sheet($this->user);
    $theirs = $sheet($this->third);
    $share = fn ($item, $type = 'sheets') => $this->post("/groups/{$group->id}/items", ['type' => $type, 'id' => $item->id]);

    $this->actingAs($this->user);
    $share($mine)->assertForbidden();
    $this->post("/groups/{$group->id}/join");
    $share($theirs)->assertForbidden();
    $share($mine, 'people')->assertSessionHasErrors('type');
    $share($mine)->assertSessionHasNoErrors();
    $share($mine);

    $this->get("/groups/{$group->id}")->assertInertia(fn ($page) => $page
        ->has('items', 1)->where('items.0.url', "/sheet/shared/{$mine->share_token}")->where('shareable', []));

    $this->actingAs($this->third)->delete("/groups/{$group->id}/items/sheets/{$mine->id}")->assertForbidden();
    $this->actingAs($this->user)->delete("/groups/{$group->id}/items/sheets/{$mine->id}")->assertRedirect();
    expect($group->sheets()->count())->toBe(0)->and(Sheet::count())->toBe(2);
});

test('staff can hide a group from everyone but its owner', function () {
    $group = ($this->make)('open');
    $this->patch("/groups/{$group->id}/toggle-status")->assertForbidden();

    $role = Role::create(['name' => 'Moderator']);
    $role->authorities()->attach(Authority::create(['name' => 'manage_groups', 'description' => '']));
    $this->third->update(['role_id' => $role->id]);

    $this->actingAs($this->third)->patch("/groups/{$group->id}/toggle-status")->assertRedirect();
    $this->get("/groups/{$group->id}")->assertOk();
    $this->actingAs($this->owner)->get("/groups/{$group->id}")->assertOk();
    $this->actingAs($this->user)->get("/groups/{$group->id}")->assertNotFound();
});
