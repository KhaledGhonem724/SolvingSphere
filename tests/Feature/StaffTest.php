<?php

use App\Models\Announcement;
use App\Models\Authority;
use App\Models\Badge;
use App\Models\Blog;
use App\Models\Report;
use App\Models\Role;
use App\Models\Submission;
use App\Models\Problem;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\RoleAndAuthoritySeeder;

beforeEach(function () {
    $this->seed(RoleAndAuthoritySeeder::class);
    $this->admin = fn (string $role) => User::factory()->create(['role_id' => Role::where('name', $role)->value('id'), 'status' => 'admin']);
    $this->boss = ($this->admin)('Super Admin');
    $this->user = User::factory()->create();
    $this->authority = fn (string $name) => Authority::where('name', $name)->value('id');
});

$pages = [
    '/staff', '/staff/statistics', '/staff/reports', '/staff/tasks', '/staff/tasks/create', '/staff/announcements', '/staff/badges',
    '/staff/blogs/manage', '/staff/roles', '/staff/roles/create', '/staff/admins', '/staff/admins/create', '/staff/admins/promote',
];

test('every staff page opens for a super admin and for nobody else', function (string $page) {
    $this->get($page)->assertRedirect('/login');
    $this->actingAs($this->user)->get($page)->assertForbidden();
    $this->actingAs($this->boss)->get($page)->assertOk()->assertInertia();
})->with($pages);

test('an admin opens only the pages of their role', function () {
    $this->actingAs(($this->admin)('Data Analyst'));

    $this->get('/staff')->assertOk()->assertInertia(fn ($page) => $page->has('auth.authorities', 2));
    $this->get('/staff/statistics')->assertOk();
    $this->get('/staff/tasks')->assertForbidden();
    $this->post('/staff/announcements', [])->assertForbidden();
    $this->get('/staff/admins')->assertForbidden();
});

test('a report becomes a task that an admin takes and solves', function () {
    $blog = Blog::factory()->create(['owner_id' => $this->user->user_handle]);
    $this->post('/reports/create', ['type' => 'ethical'])->assertRedirect('/login');

    $this->actingAs($this->user)->get("/reports/create?type=blog&id={$blog->id}")->assertOk();
    $this->post('/reports/create', ['type' => 'ethical', 'reportable_type' => 'blog', 'reportable_id' => 999])->assertSessionHasErrors('reportable_id');
    $this->post('/reports/create', ['type' => 'ethical', 'message' => 'Spam', 'reportable_type' => 'blog', 'reportable_id' => $blog->id])->assertRedirect('/dashboard');
    $report = Report::sole();

    $this->actingAs($this->boss)->get("/staff/reports/{$report->id}")->assertInertia(fn ($page) => $page->where('report.about.url', "/blogs/{$blog->id}"));
    $this->get("/staff/reports/{$report->id}/create-task")->assertOk();
    $this->post('/staff/tasks/create', ['type' => 'ethical', 'authority_id' => ($this->authority)('manage_blogs'), 'report_id' => $report->id])->assertSessionHasNoErrors();
    $task = Task::sole();
    expect($task->user_note)->toBe('Spam')->and($task->status->value)->toBe('free')->and($report->fresh()->status->value)->toBe('reviewed');
    $this->get("/staff/tasks/{$task->id}/edit")->assertOk();

    // An admin without the authority can neither read the task nor take it
    $this->actingAs(($this->admin)('Data Analyst'))->get("/staff/tasks/{$task->id}")->assertForbidden();
    $this->post("/staff/tasks/{$task->id}/update-status/assigned")->assertForbidden();
    $this->post("/staff/tasks/{$task->id}/add-note", ['admin_note' => 'x'])->assertForbidden();
    $this->get('/staff/authorities/'.($this->authority)('manage_blogs').'/tasks')->assertForbidden();

    $this->actingAs($inspector = ($this->admin)('Inspector'))->get('/staff')->assertInertia(fn ($page) => $page->has('openTasks', 1));
    $this->post("/staff/tasks/{$task->id}/update-status/assigned")->assertRedirect('/staff');
    $this->get('/staff')->assertInertia(fn ($page) => $page->has('openTasks', 0)->has('myTasks', 1));
    $this->post("/staff/tasks/{$task->id}/add-note", ['admin_note' => 'Hidden now'])->assertRedirect();
    $this->post("/staff/tasks/{$task->id}/update-status/solved")->assertRedirect('/staff');
    expect($task->fresh()->status->value)->toBe('solved')->and($task->fresh()->assignee_id)->toBe($inspector->user_handle);
});

test('announcements for one authority reach only its admins', function () {
    $this->actingAs($this->boss);
    $send = fn (array $data) => $this->post('/staff/announcements', $data + ['title' => 'T', 'content' => 'C']);
    $send(['audience' => 'admins', 'authority_id' => ($this->authority)('manage_statistics')])->assertSessionHasNoErrors();
    $send(['audience' => 'admins', 'title' => 'All admins'])->assertSessionHasNoErrors();
    $send(['audience' => 'nobody'])->assertSessionHasErrors('audience');

    $this->actingAs(($this->admin)('Data Analyst'))->get('/staff')->assertInertia(fn ($page) => $page->has('announcements', 2));
    $this->actingAs(($this->admin)('Inspector'))->get('/staff')->assertInertia(fn ($page) => $page->has('announcements', 1));

    $this->actingAs($this->boss)->put('/staff/announcements/'.Announcement::first()->id, ['title' => 'N', 'content' => 'C', 'audience' => 'everyone', 'authority_id' => ($this->authority)('manage_statistics')]);
    expect(Announcement::first()->only(['title', 'authority_id']))->toBe(['title' => 'N', 'authority_id' => null]);
    $this->delete('/staff/announcements/'.Announcement::first()->id);
    expect(Announcement::count())->toBe(1);
});

test('staff create badges and give them by hand', function () {
    $this->actingAs($this->boss);
    $this->post('/staff/badges', ['title' => 'A', 'goal' => 'g', 'metric' => 'solved_problems'])->assertSessionHasErrors('threshold');
    $this->post('/staff/badges', ['title' => 'A', 'goal' => 'g', 'metric' => 'password', 'threshold' => 1])->assertSessionHasErrors('metric');
    $this->post('/staff/badges', ['title' => 'Helper', 'goal' => 'Help others', 'metric' => ''])->assertSessionHasNoErrors();

    $badge = Badge::sole();
    $this->actingAs($this->user)->get('/profile')->assertInertia(fn ($page) => $page->has('badges', 0));
    $this->actingAs($this->boss)->post("/staff/badges/{$badge->id}/give", ['user_handle' => $this->user->user_handle])->assertSessionHasNoErrors();
    $this->actingAs($this->user)->get('/profile')->assertInertia(fn ($page) => $page->where('badges.0.earned', true));
});

test('removing an admin keeps the account and its blogs', function () {
    $inspector = ($this->admin)('Inspector');
    Blog::factory()->create(['owner_id' => $inspector->user_handle]);

    $this->actingAs($this->boss)->delete("/staff/admins/{$inspector->user_handle}")->assertRedirect('/staff/admins');
    expect($inspector->fresh()->only(['role_id', 'status']))->toBe(['role_id' => null, 'status' => 'user'])->and(Blog::count())->toBe(1);

    $this->delete("/staff/admins/{$this->boss->user_handle}")->assertSessionHas('error');
    expect($this->boss->fresh()->role_id)->not->toBeNull();
});

test('admins are created and promoted', function () {
    $role = Role::where('name', 'Coach')->value('id');
    $this->actingAs($this->boss)->post('/staff/admins', [
        'user_handle' => 'new-coach', 'name' => 'N', 'email' => 'coach@example.test', 'role_id' => $role, 'password' => 'long-enough', 'password_confirmation' => 'long-enough',
    ])->assertSessionHasNoErrors();
    $this->post("/staff/admins/promote/{$this->user->user_handle}", ['role_id' => $role])->assertSessionHasNoErrors();

    expect(User::where('role_id', $role)->where('status', 'admin')->count())->toBe(2);
});

test('admins cannot lock themselves out through roles', function () {
    $role = $this->boss->role;
    $this->actingAs($this->boss)->put("/staff/roles/{$role->id}", ['name' => $role->name, 'authorities' => []])->assertSessionHasErrors('authorities');
    $this->delete("/staff/roles/{$role->id}")->assertSessionHas('error');
    expect($role->authorities()->count())->toBeGreaterThan(5);
});

test('a hidden blog is seen by its author and staff only', function () {
    $blog = Blog::factory()->create(['owner_id' => $this->user->user_handle]);
    $this->actingAs($this->boss)->patch("/staff/blogs/{$blog->id}/toggle-status")->assertRedirect();
    $this->get("/blogs/{$blog->id}")->assertOk();
    $this->actingAs($this->user)->get("/blogs/{$blog->id}")->assertOk();
    $this->actingAs(User::factory()->create())->get("/blogs/{$blog->id}")->assertNotFound();
    $this->get('/blogs')->assertInertia(fn ($page) => $page->has('blogs.data', 0));
});

test('statistics count submissions per day', function () {
    $this->travelTo(now()->setTime(12, 0));
    $problem = Problem::factory()->create();
    foreach ([0, 0, 3, 30] as $days) {
        Submission::factory()->create(['problem_id' => $problem->id, 'status' => 'done', 'result' => $days ? 'failed' : 'succeeded', 'created_at' => now()->subDays($days)]);
    }

    $this->actingAs($this->boss)->get('/staff/statistics')->assertInertia(fn ($page) => $page
        ->where('submissions.total', 4)->where('submissions.passed', 2)
        ->has('submissions.days', 14)->where('submissions.days.13.count', 2)->where('submissions.days.10.count', 1)
        ->where('topProblems.0.submissions_count', 4));
});

test('the command makes the first super admin', function () {
    Role::query()->delete();
    $this->artisan('app:make-admin', ['user_handle' => 'nobody'])->assertFailed();
    $this->artisan('app:make-admin', ['user_handle' => $this->user->user_handle])->assertSuccessful();

    expect($this->user->fresh()->hasAuthority('manage_roles'))->toBeTrue()->and(Badge::count())->toBe(6);
});

test('the command sets a new password only when both entries match', function () {
    $ask = fn (string $first, string $second) => $this->artisan('app:set-password', ['user_handle' => $this->user->user_handle])
        ->expectsQuestion('New password (at least 8 characters, it stays hidden)', $first)
        ->expectsQuestion('Type it again', $second);

    $ask('new-secret-1', 'other-secret')->assertFailed();
    $ask('short', 'short')->assertFailed();
    $ask('new-secret-1', 'new-secret-1')->assertSuccessful();

    $this->post('/login', ['email' => $this->user->email, 'password' => 'new-secret-1'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($this->user->fresh());
});
