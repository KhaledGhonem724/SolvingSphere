<?php

use App\Models\Blog;
use App\Models\Group;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
| Every address of a community, asked as every role. The number is what the person gets:
| 200 the page or the action, 302 for a visitor "sign in first", 403 refused, 404 not told that it exists.
*/

const COMMUNITY_ROLES = ['visitor', 'stranger', 'member', 'coach', 'admin', 'owner'];

dataset('community routes', [
    // route => method, address, data, then the answer to each role
    'communities.index' => ['GET', '/communities', [], [200, 200, 200, 200, 200, 200]],
    'communities.show' => ['GET', '/c/team', [], [200, 200, 200, 200, 200, 200]],
    'communities.logo' => ['GET', '/c/team/logo', [], [200, 200, 200, 200, 200, 200]],
    'communities.join' => ['GET', '/c/team/join', [], [302, 200, 200, 200, 200, 200]],
    'groups.index' => ['GET', '/groups', [], [302, 200, 200, 200, 200, 200]],
    'groups.create' => ['GET', '/groups/create', [], [302, 200, 200, 200, 200, 200]],
    'groups.store' => ['POST', '/groups', ['name' => 'New', 'membership' => 'open'], [302, 200, 200, 200, 200, 200]],
    'groups.show' => ['GET', '/groups/{id}', [], [302, 200, 200, 200, 200, 200]],
    'groups.join' => ['POST', '/groups/{id}/join', [], [302, 200, 200, 200, 200, 200]],
    'groups.leave' => ['DELETE', '/groups/{id}/leave', [], [302, 200, 200, 200, 200, 200]],
    'groups.toggle_status' => ['PATCH', '/groups/{id}/toggle-status', [], [302, 403, 403, 403, 403, 403]],

    'groups.events.show' => ['GET', '/groups/{id}/events/{event}', [], [302, 404, 200, 200, 200, 200]],
    'chat.group' => ['POST', '/groups/{id}/chat', [], [302, 403, 200, 200, 200, 200]],
    'groups.posts.store' => ['POST', '/groups/{id}/posts', ['content' => 'Hi'], [302, 403, 200, 200, 200, 200]],
    'groups.posts.destroy' => ['DELETE', '/groups/{id}/posts/{post}', [], [302, 403, 403, 200, 200, 200]],
    'groups.items.store' => ['POST', '/groups/{id}/items', ['type' => 'sheets', 'id' => 0], [302, 403, 404, 404, 404, 404]],
    'groups.items.destroy' => ['DELETE', '/groups/{id}/items/blogs/{blog}', [], [302, 403, 403, 200, 200, 200]],

    'groups.posts.pin' => ['PATCH', '/groups/{id}/posts/{post}/pin', [], [302, 403, 403, 200, 200, 200]],
    'groups.manage' => ['GET', '/groups/{id}/manage', [], [302, 403, 403, 200, 200, 200]],
    'groups.requests' => ['GET', '/groups/{id}/manage/requests', [], [302, 403, 403, 200, 200, 200]],
    'groups.requests.accept' => ['POST', '/groups/{id}/manage/requests', ['handles' => ['waiting']], [302, 403, 403, 200, 200, 200]],
    'groups.requests.refuse' => ['DELETE', '/groups/{id}/manage/requests/waiting', [], [302, 403, 403, 200, 200, 200]],
    'groups.events.create' => ['GET', '/groups/{id}/events/create', [], [302, 403, 403, 200, 200, 200]],
    'groups.events.store' => ['POST', '/groups/{id}/events', ['type' => 'assignment', 'title' => 'A', 'ends_at' => '2100-01-01', 'problems' => ['p-1']], [302, 403, 403, 200, 200, 200]],
    'groups.events.edit' => ['GET', '/groups/{id}/events/{event}/edit', [], [302, 403, 403, 200, 200, 200]],
    'groups.events.update' => ['PUT', '/groups/{id}/events/{event}', ['title' => 'B', 'starts_at' => '2099-01-01', 'ends_at' => '2100-01-01', 'problems' => ['p-1']], [302, 403, 403, 200, 200, 200]],
    'groups.events.destroy' => ['DELETE', '/groups/{id}/events/{event}', [], [302, 403, 403, 200, 200, 200]],

    'groups.contest.scoreboard' => ['GET', '/groups/{id}/events/{event}/scoreboard', [], [302, 404, 200, 200, 200, 200]],
    'groups.contest.screen' => ['GET', '/groups/{id}/events/{event}/screen', [], [302, 404, 200, 200, 200, 200]],
    'groups.contest.problem' => ['GET', '/groups/{id}/events/{event}/problems/p-1', [], [302, 404, 200, 200, 200, 200]],
    'groups.contest.submissions' => ['GET', '/groups/{id}/events/{event}/submissions', [], [302, 404, 200, 200, 200, 200]],
    'groups.contest.questions' => ['GET', '/groups/{id}/events/{event}/questions', [], [302, 404, 200, 200, 200, 200]],
    'groups.contest.explanations' => ['GET', '/groups/{id}/events/{ended}/explanations', [], [302, 404, 200, 200, 200, 200]],
    'groups.contest.explain' => ['PUT', '/groups/{id}/events/{event}/explanations/p-1', ['text' => 'Sort'], [302, 403, 403, 200, 200, 200]],
    'groups.contest.similar' => ['GET', '/groups/{id}/events/{ended}/similar', [], [302, 403, 403, 200, 200, 200]],
    'groups.contest.similar.pair' => ['GET', '/groups/{id}/events/{ended}/similar/{sent}/{copy}', [], [302, 403, 403, 200, 200, 200]],
    'groups.contest.void' => ['PATCH', '/groups/{id}/events/{ended}/submissions/{sent}', ['voided' => true], [302, 403, 403, 200, 200, 200]],
    'groups.contest.enter' => ['PUT', '/groups/{id}/events/{event}/entry', ['team_id' => '{team}'], [302, 403, 403, 200, 200, 200]],
    'groups.contest.withdraw' => ['DELETE', '/groups/{id}/events/{event}/entry/{entry}', [], [302, 403, 403, 200, 200, 200]],
    'groups.contest.ask' => ['POST', '/groups/{id}/events/{running}/questions', ['question' => 'Why?'], [302, 403, 200, 200, 200, 200]],
    'groups.contest.announce' => ['POST', '/groups/{id}/events/{event}/announcements', ['answer' => 'Hi'], [302, 403, 403, 200, 200, 200]],
    'groups.contest.answer' => ['PATCH', '/groups/{id}/events/{event}/questions/{question}', ['answer' => 'Yes', 'is_public' => true], [302, 403, 403, 200, 200, 200]],
    'groups.contest.reveal' => ['POST', '/groups/{id}/events/{ended}/reveal', [], [302, 403, 403, 200, 200, 200]],

    'groups.seeking' => ['PUT', '/groups/{id}/seeking', ['looking' => true], [302, 403, 200, 200, 200, 200]],
    'groups.teams.store' => ['POST', '/groups/{id}/teams', ['name' => 'New'], [302, 403, 200, 200, 200, 200]],
    'groups.teams.update' => ['PATCH', '/groups/{id}/teams/{team}', ['name' => 'Other'], [302, 403, 403, 200, 200, 200]],
    'groups.teams.destroy' => ['DELETE', '/groups/{id}/teams/{team}', [], [302, 403, 403, 200, 200, 200]],
    'groups.teams.invite' => ['POST', '/groups/{id}/teams/{team}/members', ['user_handle' => 'member'], [302, 403, 403, 200, 200, 200]],
    // Only for the invited person
    'groups.teams.accept' => ['POST', '/groups/{id}/teams/{team}/accept', [], [302, 403, 403, 403, 403, 403]],
    'groups.teams.remove' => ['DELETE', '/groups/{id}/teams/{team}/members/target', [], [302, 403, 403, 200, 200, 200]],

    'groups.trainings.show' => ['GET', '/groups/{id}/trainings/{training}', [], [302, 404, 200, 200, 200, 200]],
    'groups.trainings.enroll' => ['POST', '/groups/{id}/trainings/{training}/enroll', [], [302, 403, 200, 200, 200, 200]],
    'groups.trainings.leave' => ['DELETE', '/groups/{id}/trainings/{training}/enroll', [], [302, 403, 200, 200, 200, 200]],
    'groups.trainings.index' => ['GET', '/groups/{id}/manage/trainings', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.create' => ['GET', '/groups/{id}/manage/trainings/create', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.store' => ['POST', '/groups/{id}/manage/trainings', ['level' => 1, 'title' => 'L', 'status' => 'open', 'min_solved' => 50, 'min_attended' => 0, 'weeks' => 2, 'opens_at' => '2099-01-01'], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.students' => ['GET', '/groups/{id}/manage/trainings/{training}', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.edit' => ['GET', '/groups/{id}/manage/trainings/{training}/edit', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.update' => ['PUT', '/groups/{id}/manage/trainings/{training}', ['level' => 1, 'title' => 'L', 'status' => 'open', 'min_solved' => 50, 'min_attended' => 0], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.destroy' => ['DELETE', '/groups/{id}/manage/trainings/{training}', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.students.add' => ['POST', '/groups/{id}/manage/trainings/{training}/students', ['user_handle' => 'member'], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.students.remove' => ['DELETE', '/groups/{id}/manage/trainings/{training}/students', ['handles' => ['target']], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.students.finish' => ['POST', '/groups/{id}/manage/trainings/{training}/finish', ['handles' => ['target']], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.students.message' => ['POST', '/groups/{id}/manage/trainings/{training}/message', ['handles' => ['target'], 'content' => 'Hi'], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks' => ['GET', '/groups/{id}/manage/trainings/{training}/weeks', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks.create' => ['GET', '/groups/{id}/manage/trainings/{training}/weeks/create', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks.store' => ['POST', '/groups/{id}/manage/trainings/{training}/weeks', ['opens_at' => '2099-01-01', 'session_minutes' => 60, 'problems' => ['p-1']], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks.edit' => ['GET', '/groups/{id}/manage/trainings/{training}/weeks/{week}/edit', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks.update' => ['PUT', '/groups/{id}/manage/trainings/{training}/weeks/{week}', ['opens_at' => '2099-01-01', 'session_minutes' => 60, 'problems' => ['p-1']], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks.destroy' => ['DELETE', '/groups/{id}/manage/trainings/{training}/weeks/{week}', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks.attendance' => ['GET', '/groups/{id}/manage/trainings/{training}/weeks/{week}/attendance', [], [302, 403, 403, 200, 200, 200]],
    'groups.trainings.weeks.mark' => ['PUT', '/groups/{id}/manage/trainings/{training}/weeks/{week}/attendance', ['present' => ['target']], [302, 403, 403, 200, 200, 200]],

    'groups.people' => ['GET', '/groups/{id}/manage/people', [], [302, 403, 403, 403, 200, 200]],
    'groups.invite' => ['POST', '/groups/{id}/invite', ['user_handle' => 'someone'], [302, 403, 403, 403, 200, 200]],
    'groups.members.update' => ['PATCH', '/groups/{id}/members/target', ['role' => 'coach'], [302, 403, 403, 403, 200, 200]],
    'groups.members.destroy' => ['DELETE', '/groups/{id}/members/target', [], [302, 403, 403, 403, 200, 200]],
    'groups.edit' => ['GET', '/groups/{id}/edit', [], [302, 403, 403, 403, 200, 200]],
    'groups.update' => ['PUT', '/groups/{id}', ['name' => 'N', 'membership' => 'apply'], [302, 403, 403, 403, 200, 200]],
    'groups.destroy' => ['DELETE', '/groups/{id}', [], [302, 403, 403, 403, 403, 200]],
]);

beforeEach(function () {
    Storage::fake('local');
    Storage::disk('local')->put('community-logos/x.png', 'x');
    $this->people = collect(['stranger', 'member', 'coach', 'admin', 'owner', 'waiting', 'target', 'someone'])
        ->mapWithKeys(fn ($handle) => [$handle => User::factory()->create(['user_handle' => $handle])]);
    $this->group = Group::create(['name' => 'Team', 'membership' => 'apply', 'owner_id' => 'owner', 'is_public' => true, 'logo' => 'community-logos/x.png']);
    foreach (['member' => 'member', 'coach' => 'coach', 'admin' => 'admin', 'owner' => 'admin', 'target' => 'member', 'waiting' => 'member'] as $handle => $role) {
        $this->group->people()->attach($handle, ['role' => $role, 'status' => $handle === 'waiting' ? 'requested' : 'active']);
    }
    $problem = Problem::factory()->create(['problem_handle' => 'p-1', 'testcases' => json_encode([['input' => '1', 'output' => '1']])]);
    $event = $this->group->events()->create(['type' => 'contest', 'title' => 'E', 'user_id' => 'owner', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(2)]);
    $event->problems()->sync([$problem->id => ['position' => 0]]);
    $post = $this->group->posts()->create(['user_id' => 'target', 'content' => 'Hello']);
    $blog = Blog::factory()->create(['owner_id' => 'target', 'is_draft' => false]);
    $this->group->blogs()->attach($blog->id);
    $training = $this->group->trainings()->create(['level' => 1, 'title' => 'L', 'status' => 'open']);
    $training->enrolled()->attach('target');
    $week = $training->weeks()->create(['opens_at' => now()->subWeek(), 'session_at' => now()->subDay()]);
    $contest = fn ($start, $end, $teams) => $this->group->events()->create(['type' => 'contest', 'title' => 'E', 'user_id' => 'owner', 'for_teams' => $teams, 'starts_at' => $start, 'ends_at' => $end]);
    [$running, $ended] = [$contest(now()->subHour(), now()->addHour(), false), $contest(now()->subDays(2), now()->subDay(), true)];
    $event->update(['for_teams' => true]);
    $team = $this->group->teams()->create(['name' => 'T', 'captain_id' => 'target']);
    $team->people()->attach('target', ['status' => 'active']);
    $entry = $event->entries()->create(['team_id' => $team->id, 'name' => 'T']);
    $ended->problems()->sync([$problem->id => ['position' => 0]]);
    // Coaches decide only about solutions of those who play
    foreach (['target', 'member'] as $player) {
        $ended->entries()->create(['name' => $player])->setPlayers([$player]);
    }
    [$sent, $copy] = array_map(fn ($handle) => tap(Submission::factory()->create(['owner_id' => $handle, 'problem_id' => $problem->id, 'status' => 'done', 'result' => 'succeeded']),
        fn ($one) => $one->forceFill(['group_event_id' => $ended->id, 'created_at' => now()->subHours(30)])->save()), ['target', 'member']);
    $question = $event->questions()->create(['user_id' => 'target', 'question' => 'Why?']);
    $this->ids = ['{sent}' => $sent->id, '{copy}' => $copy->id, '{running}' => $running->id, '{ended}' => $ended->id, '{team}' => $team->id, '{entry}' => $entry->id, '{question}' => $question->id, '{training}' => $training->id, '{week}' => $week->id, '{id}' => $this->group->id, '{event}' => $event->id, '{post}' => $post->id, '{blog}' => $blog->id];
});

test('each role gets only what is its own', function (string $method, string $address, array $data, array $answers) {
    foreach (COMMUNITY_ROLES as $place => $role) {
        if ($role !== 'visitor') {
            $this->actingAs($this->people[$role]);
        }
        // Each role finds the community as it was
        DB::beginTransaction();
        $response = $this->flushSession()->call($method, strtr($address, $this->ids), array_map(fn ($value) => $value === '{team}' ? $this->ids['{team}'] : $value, $data));
        DB::rollBack();
        Storage::disk('local')->put('community-logos/x.png', 'x');

        if ($answers[$place] === 200) {
            expect($response->getStatusCode())->toBeIn([200, 302], $role);
            $response->assertSessionHasNoErrors();
            expect((string) $response->headers->get('Location'))->not->toEndWith('/login');
        } elseif ($answers[$place] === 302) {
            $response->assertRedirect('/login');
        } else {
            expect($response->getStatusCode())->toBe($answers[$place], $role);
        }
    }
})->with('community routes');

test('nobody outside a private community is told that it exists', function (string $method, string $address, array $data, array $answers) {
    $this->group->update(['membership' => 'invite']);
    if (! str_contains($address, '{id}') && ! str_contains($address, '/c/')) {
        return expect(true)->toBeTrue();
    }

    $status = $this->actingAs($this->people['stranger'])->call($method, strtr($address, $this->ids), array_map(fn ($value) => $value === '{team}' ? $this->ids['{team}'] : $value, $data))->status();
    // Leaving says the same for every number, and the staff check comes before the community is looked at
    $same = str_ends_with($address, '/leave') ? 302 : (str_ends_with($address, '/toggle-status') ? 403 : 404);
    expect($status)->toBe($same);
})->with('community routes');

test('no address of a community is missing from this file', function () {
    $listed = collect(file(__FILE__))->map(fn ($line) => preg_match("/^    '([a-z_.]+)' => \['/", $line, $found) ? $found[1] : null)->filter();
    $routes = collect(Route::getRoutes())->filter(fn ($route) => preg_match('#^(groups|communities|c)(/|$)#', $route->uri()))->map->getName();

    expect($routes->diff($listed)->values()->all())->toBe([]);
});
