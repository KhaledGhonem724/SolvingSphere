<?php

use App\Models\Group;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\Tag;
use App\Models\Team;
use App\Models\User;

beforeEach(function () {
    $this->people = collect(['coach', 'ali', 'mona', 'sara', 'omar', 'nada', 'stranger'])
        ->mapWithKeys(fn ($handle) => [$handle => User::factory()->create(['user_handle' => $handle, 'name' => ucfirst($handle)])]);
    $this->group = Group::create(['name' => 'Club', 'membership' => 'apply', 'owner_id' => 'coach']);
    foreach (['coach' => 'admin', 'ali' => 'member', 'mona' => 'member', 'sara' => 'member', 'omar' => 'member', 'nada' => 'member'] as $handle => $role) {
        $this->group->people()->attach($handle, ['role' => $role, 'status' => 'active']);
    }
    $this->url = "/groups/{$this->group->id}";
    $this->as = fn (string $handle) => $this->actingAs($this->people[$handle]);
    $this->team = function (string $name, array $people) {
        $team = $this->group->teams()->create(['name' => $name, 'captain_id' => $people[0]]);
        foreach ($people as $place => $handle) {
            $team->people()->attach($handle, ['status' => 'active', 'is_reserve' => $place === 3]);
        }

        return $team;
    };
});

test('a team is made by invitation, with three players and one reserve', function () {
    ($this->as)('ali')->post("{$this->url}/teams", ['name' => 'Off By One'])->assertSessionHasNoErrors();
    $team = Team::sole();
    expect($team->captain_id)->toBe('ali');
    $this->post("{$this->url}/teams", ['name' => 'Second'])->assertSessionHasErrors('captain_id');

    foreach (['mona', 'sara', 'omar'] as $handle) {
        $this->post("{$this->url}/teams/{$team->id}/members", ['user_handle' => $handle])->assertSessionHasNoErrors();
    }
    $this->post("{$this->url}/teams/{$team->id}/members", ['user_handle' => 'mona'])->assertSessionHasErrors('user_handle');
    $this->post("{$this->url}/teams/{$team->id}/members", ['user_handle' => 'nada'])->assertSessionHasErrors('user_handle');
    $this->post("{$this->url}/teams/{$team->id}/members", ['user_handle' => 'stranger'])->assertSessionHasErrors('user_handle');
    expect($team->people()->pluck('team_members.is_reserve', 'users.user_handle')->map(fn ($reserve) => (bool) $reserve)->all())
        ->toEqual(['ali' => false, 'mona' => false, 'sara' => false, 'omar' => true])
        ->and($this->people['mona']->notifications()->sole()->type)->toBe('team_invite');

    // Nobody is in the team before they say yes, and only the invited can
    expect(Team::of($this->group, 'mona'))->toBeNull();
    ($this->as)('nada')->post("{$this->url}/teams/{$team->id}/accept")->assertForbidden();
    ($this->as)('mona')->get("{$this->url}?tab=teams")->assertInertia(fn ($page) => $page->has('teams.invitations', 1)->where('teams.mine', null));
    $this->post("{$this->url}/teams/{$team->id}/accept")->assertSessionHasNoErrors();
    expect(Team::of($this->group, 'mona')->id)->toBe($team->id)
        ->and($this->people['ali']->notifications()->sole()->type)->toBe('team_joined');
});

test('nobody is in two teams of a community', function () {
    $first = ($this->team)('A', ['ali']);
    $second = ($this->team)('B', ['mona']);
    foreach ([$first, $second] as $team) {
        $team->people()->attach('sara', ['status' => 'invited']);
    }

    ($this->as)('sara')->post("{$this->url}/teams/{$first->id}/accept")->assertSessionHasNoErrors();
    // The other invitation is gone with it
    $this->post("{$this->url}/teams/{$second->id}/accept")->assertForbidden();
    $second->people()->attach('sara', ['status' => 'invited']);
    $this->post("{$this->url}/teams/{$second->id}/accept")->assertSessionHasErrors('team');
    $this->put("{$this->url}/seeking", ['looking' => true])->assertSessionHasErrors('looking');

    // In another community the person is free
    $other = Group::create(['name' => 'Other', 'membership' => 'open', 'owner_id' => 'coach']);
    $other->people()->attach('sara', ['role' => 'member', 'status' => 'active']);
    $this->post("/groups/{$other->id}/teams", ['name' => 'A'])->assertSessionHasNoErrors();
});

test('the captain and coaches run a team, and the others do not', function () {
    $team = ($this->team)('A', ['ali', 'mona', 'sara', 'omar']);
    $address = "{$this->url}/teams/{$team->id}";

    ($this->as)('mona')->patch($address, ['name' => 'X'])->assertForbidden();
    $this->delete($address)->assertForbidden();
    $this->post("{$address}/members", ['user_handle' => 'nada'])->assertForbidden();
    $this->delete("{$address}/members/sara")->assertForbidden();

    ($this->as)('ali')->patch($address, ['name' => 'New', 'coach_id' => 'coach', 'reserve_id' => 'mona'])->assertSessionHasNoErrors();
    expect($team->refresh()->name)->toBe('New')->and($team->coach_id)->toBeNull() // Only a coach chooses the coach
        ->and($team->members()->wherePivot('is_reserve', true)->pluck('users.user_handle')->all())->toBe(['mona']);
    $this->patch($address, ['reserve_id' => null])->assertSessionHasErrors('reserve_id');
    $this->patch($address, ['captain_id' => 'nada'])->assertSessionHasErrors('captain_id');

    ($this->as)('coach')->patch($address, ['coach_id' => 'mona'])->assertSessionHasErrors('coach_id');
    $this->patch($address, ['coach_id' => 'coach', 'captain_id' => 'sara'])->assertSessionHasNoErrors();
    expect($team->refresh()->only(['captain_id', 'coach_id']))->toBe(['captain_id' => 'sara', 'coach_id' => 'coach']);
    $this->post("{$this->url}/teams", ['name' => 'For Nada', 'captain_id' => 'nada'])->assertSessionHasNoErrors();
    expect(Team::of($this->group, 'nada')->captain_id)->toBe('nada');

    // A team of another community has no page here
    $other = Group::create(['name' => 'Other', 'membership' => 'open', 'owner_id' => 'coach']);
    $other->people()->attach('coach', ['role' => 'admin', 'status' => 'active']);
    $this->delete("/groups/{$other->id}/teams/{$team->id}")->assertNotFound();
});

test('a team gets a new captain, and goes with the last person', function () {
    $team = ($this->team)('A', ['ali', 'mona']);
    ($this->as)('ali')->delete("{$this->url}/teams/{$team->id}/members/ali")->assertRedirect();
    expect($team->refresh()->captain_id)->toBe('mona');

    // Who leaves the community leaves the team too
    ($this->as)('mona')->delete("{$this->url}/leave")->assertRedirect();
    expect(Team::count())->toBe(0);
});

test('people who look for a team are listed until they are in one', function () {
    $graphs = Problem::factory()->create(['testcases' => json_encode([['input' => '1', 'output' => '1']])]);
    $graphs->tags()->attach(Tag::create(['name' => 'Graphs']));
    $this->group->events()->create(['type' => 'assignment', 'title' => 'S', 'user_id' => 'coach', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()])
        ->problems()->attach($graphs, ['position' => 0]);
    Submission::factory()->create(['owner_id' => 'sara', 'problem_id' => $graphs->id, 'status' => 'done', 'result' => 'succeeded']);
    $training = $this->group->trainings()->create(['level' => 2, 'title' => 'L', 'status' => 'open']);
    $training->enrolled()->attach('sara');

    ($this->as)('sara')->put("{$this->url}/seeking", ['looking' => true, 'note' => 'Free on Saturdays'])->assertSessionHasNoErrors();
    $team = ($this->team)('A', ['ali']);
    ($this->as)('ali')->get("{$this->url}?tab=teams")->assertInertia(fn ($page) => $page
        ->has('teams.seeking', 1)->where('teams.seeking.0.name', 'Sara')->where('teams.seeking.0.level', 2)
        ->where('teams.seeking.0.strong', 'Graphs')->where('teams.seeking.0.note', 'Free on Saturdays'));

    $this->post("{$this->url}/teams/{$team->id}/members", ['user_handle' => 'sara']);
    ($this->as)('sara')->post("{$this->url}/teams/{$team->id}/accept");
    $this->get("{$this->url}?tab=teams")->assertInertia(fn ($page) => $page
        ->has('teams.seeking', 0)->where('teams.mine', $team->id)
        // What one of them solved, the team solved
        ->where('teams.shown.skills.0.name', 'Graphs')->where('teams.shown.skills.0.percent', 100));
});

test('coaches see who is free, members do not get that list', function () {
    ($this->team)('A', ['ali', 'mona']);
    ($this->as)('coach')->get("{$this->url}?tab=teams")->assertInertia(fn ($page) => $page->has('teams.free', 4)->has('teams.coaches', 1));
    ($this->as)('ali')->get("{$this->url}?tab=teams")->assertInertia(fn ($page) => $page->has('teams.free', 0)->has('teams.coaches', 0));
    ($this->as)('stranger')->get("{$this->url}?tab=teams")->assertInertia(fn ($page) => $page->where('teams', null));
});
