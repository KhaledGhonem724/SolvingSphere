<?php

use App\Models\Group;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use Database\Seeders\CommunitySeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->freezeSecond();
    [$this->owner, $this->user, $this->third] = User::factory()->count(3)->sequence(['name' => 'Olivia Owner'], ['name' => 'Ali Member'], ['name' => 'Third'])->create();
    $this->community = function (array $fields = []) {
        $group = Group::create($fields + ['name' => 'ICPC Pharos', 'membership' => 'apply', 'owner_id' => $this->owner->user_handle, 'is_public' => true]);
        $group->people()->attach($this->owner->user_handle, ['role' => 'admin', 'status' => 'active']);

        return $group;
    };
    $this->join = fn (Group $group, User $user, array $row = []) => $group->people()->attach($user->user_handle, $row + ['role' => 'member', 'status' => 'active']);
    $this->contest = function (Group $group, $start, $end, string $title = 'Round') {
        $event = $group->events()->create(['type' => 'contest', 'title' => $title, 'user_id' => $this->owner->user_handle, 'starts_at' => $start, 'ends_at' => $end]);
        $event->problems()->sync([Problem::factory()->create(['title' => 'Secret problem'])->id => ['position' => 0]]);

        return $event;
    };
});

test('a visitor reads the page without signing in, and learns neither names nor problems', function () {
    $group = ($this->community)(['tagline' => 'Train with us', 'type' => 'university', 'city' => 'Alexandria']);
    ($this->join)($group, $this->user, ['university_number' => 'U-77']);
    ($this->contest)($group, now()->addDay(), now()->addDays(2), 'Round 8');
    $last = ($this->contest)($group, now()->subHour(), now()->addHour(), 'Round 7');
    Submission::factory()->create(['owner_id' => $this->user->user_handle, 'problem_id' => $last->problems->first()->id, 'status' => 'done', 'result' => 'succeeded', 'created_at' => now()]);

    $response = $this->get('/c/icpc-pharos')->assertOk()->assertInertia(fn ($page) => $page->component('communities/Show')
        ->where('group.tagline', 'Train with us')->where('group.members_count', 2)
        ->where('next.title', 'Round 8')->where('next.problems_count', 1)
        ->where('last.title', 'Round 7')->where('last.state', 'running')->where('last.people', 1)->where('last.top', [])
        ->where('me', ['status' => null, 'canRead' => false, 'canManage' => false]));
    foreach (['Ali Member', 'U-77', 'Olivia Owner', $this->user->user_handle, $this->owner->user_handle, 'Secret problem'] as $private) {
        $response->assertDontSee($private);
    }

    // Members see who leads
    $this->actingAs($this->user)->get('/c/icpc-pharos')->assertInertia(fn ($page) => $page->where('last.top.0.name', 'Ali Member')->where('me.canRead', true));
});

test('a page is closed to visitors until the community opens it, and to all when it is private or hidden', function () {
    $group = ($this->community)(['is_public' => false]);
    ($this->contest)($group, now()->addDay(), now()->addDays(2));
    $this->get('/c/icpc-pharos')->assertNotFound();
    $this->get('/communities')->assertInertia(fn ($page) => $page->has('groups.data', 0)->has('contests', 0));

    // Signed in: the community was listed before too, but its events are for members
    $this->actingAs($this->user)->get('/c/icpc-pharos')->assertInertia(fn ($page) => $page->where('next', null));
    $this->get('/communities')->assertInertia(fn ($page) => $page->has('groups.data', 1)->where('groups.data.0.event', null)->has('contests', 0));
    $this->actingAs($this->owner)->get('/communities')->assertInertia(fn ($page) => $page->has('contests', 1)->where('mine.0.my_role', 'owner'));

    $group->update(['membership' => 'invite', 'is_public' => true]);
    $this->actingAs($this->user)->get('/c/icpc-pharos')->assertNotFound();
    $group->update(['membership' => 'open', 'status' => 'hidden']);
    $this->get('/c/icpc-pharos')->assertNotFound();
    auth()->logout();
    $this->get('/c/icpc-pharos')->assertNotFound();
});

test('the list is searched by name and city, and filtered', function () {
    ($this->community)(['type' => 'university', 'city' => 'Alexandria']);
    ($this->community)(['name' => 'Night Owls', 'membership' => 'open']);
    $names = fn (string $query) => collect($this->get("/communities?{$query}")->viewData('page')['props']['groups']['data'])->pluck('name')->all();

    expect($names(''))->toHaveCount(2)
        ->and($names('search=alexan'))->toBe(['ICPC Pharos'])
        ->and($names('search=%25'))->toBe([])
        ->and($names('type=study_group'))->toBe(['Night Owls'])
        ->and($names('type=nonsense'))->toHaveCount(2)
        ->and($names('open=1'))->toBe(['Night Owls']);
});

test('a visitor who wants to join comes back after making an account', function () {
    ($this->community)();
    $this->get('/c/icpc-pharos/join')->assertRedirect('/login');
    $this->post('/register', ['name' => 'New', 'user_handle' => 'new-one', 'email' => 'new@example.com', 'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'])
        ->assertRedirect('/c/icpc-pharos/join');
    $this->get('/c/icpc-pharos/join')->assertOk();
});

test('a university asks for the number, and shows it to coaches and admins only', function () {
    $group = ($this->community)(['type' => 'university']);
    $coach = User::factory()->create();
    ($this->join)($group, $coach, ['role' => 'coach', 'university_number' => '1']);
    $url = "/groups/{$group->id}";

    $this->actingAs($this->user)->post("{$url}/join")->assertSessionHasErrors('university_number');
    $this->post("{$url}/join", ['university_number' => '<b>1</b>'])->assertSessionHasErrors('university_number');
    expect($group->requests()->count())->toBe(0);
    $this->post("{$url}/join", ['university_number' => '2023-15'])->assertRedirect('/c/icpc-pharos');
    // Asking again does not call the coaches again
    $this->post("{$url}/join");
    expect($coach->notifications()->count())->toBe(1)->and($coach->notifications->first()->data['url'])->toBe("{$url}/manage/requests");
    $this->actingAs($this->third)->post("{$url}/join", ['university_number' => '2023-15']);

    $this->actingAs($coach)->get("{$url}/manage/requests")->assertInertia(fn ($page) => $page->has('requests', 2)
        ->where('requests.0.university_number', '2023-15')->where('requests.0.sameNumber', true)->where('community.requests', 2));
    $this->post("{$url}/manage/requests", ['handles' => [$this->user->user_handle]])->assertSessionHas('success', 'Request accepted.');
    $this->delete("{$url}/manage/requests/{$this->third->user_handle}")->assertSessionHas('success');
    // A coach answers requests with this address, and cannot remove members with it
    $this->delete("{$url}/manage/requests/{$this->user->user_handle}")->assertStatus(422);

    expect($group->roleOf($this->user))->toBe('member')->and($group->people()->whereKey($this->third->user_handle)->exists())->toBeFalse()
        ->and($this->user->notifications()->sole()->data['url'])->toBe($url);
    $this->actingAs($this->user)->get("{$url}?tab=members")->assertOk()->assertDontSee('2023-15')->assertDontSee('university_number');
    $this->actingAs($this->owner)->get("{$url}/manage/people?search=2023")->assertInertia(fn ($page) => $page->has('people.data', 1));
});

test('a member from before the numbers can add one, once', function () {
    $group = ($this->community)(['type' => 'university']);
    ($this->join)($group, $this->user, ['role' => 'coach']);
    $this->actingAs($this->user)->get("/groups/{$group->id}")->assertInertia(fn ($page) => $page->where('needsNumber', true));
    $this->post("/groups/{$group->id}/join", ['university_number' => '5'])->assertRedirect("/groups/{$group->id}");
    $this->post("/groups/{$group->id}/join", ['university_number' => '6']);

    $me = $group->people()->find($this->user->user_handle)->pivot;
    expect([$me->university_number, $me->role, $me->status])->toBe(['5', 'coach', 'active']);
});

test('admins give roles below their own, and only the owner makes admins', function () {
    $group = ($this->community)();
    ($this->join)($group, $this->user, ['role' => 'admin']);
    ($this->join)($group, $this->third);
    $role = fn (User $by, User $of, string $role) => $this->actingAs($by)->patch("/groups/{$group->id}/members/{$of->user_handle}", ['role' => $role]);

    $role($this->user, $this->third, 'coach')->assertRedirect();
    expect($group->roleOf($this->third))->toBe('coach');
    $role($this->user, $this->third, 'admin')->assertForbidden();
    $role($this->user, $this->user, 'member')->assertForbidden();
    $role($this->user, $this->owner, 'member')->assertForbidden();
    $role($this->owner, $this->owner, 'member')->assertForbidden();
    $role($this->owner, $this->third, 'owner')->assertSessionHasErrors('role');
    $role($this->owner, $this->third, 'admin')->assertRedirect();
    $this->actingAs($this->user)->delete("/groups/{$group->id}/members/{$this->third->user_handle}")->assertForbidden();
    expect($group->roleOf($this->third))->toBe('admin');

    $waiting = User::factory()->create();
    ($this->join)($group, $waiting, ['status' => 'requested']);
    $role($this->owner, $waiting, 'coach')->assertStatus(422);
});

test('the look is saved, and refused when it is not safe or cannot be read', function () {
    Storage::fake('local');
    $group = ($this->community)();
    ($this->join)($group, $this->user, ['role' => 'admin']);
    $url = "/groups/{$group->id}";
    $base = ['name' => 'ICPC Pharos', 'membership' => 'apply'];

    $this->actingAs($this->owner);
    foreach ([
        'color' => ['#FFEE00', 'red', '#12345', 'url(x)'], 'slug' => ['A B', '../x', '-a-b', ''], 'type' => ['army'], 'art' => ['x'],
        'logo' => [
            UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('a.png', '<?php echo 1;'),
            UploadedFile::fake()->create('big.png', 2000, 'image/png'),
        ],
    ] as $field => $values) {
        foreach ($values as $value) {
            $this->put($url, $base + [$field => $value])->assertSessionHasErrors($field);
        }
    }

    // 70 by 70 pixels, made by hand because this PHP may have no image library
    $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 70, 70, 8, 0, 0, 0, 0)).$chunk('IDAT', gzcompress(str_repeat("\0".str_repeat("\x80", 70), 70))).$chunk('IEND', '');
    $upload = fn () => UploadedFile::fake()->createWithContent('logo.png', $png);

    $this->put($url, $base + ['slug' => 'pharos', 'color' => '#a5152a', 'art' => 'lighthouse', 'type' => 'university', 'logo' => $upload()])->assertSessionHasNoErrors();
    $first = $group->refresh()->logo;
    expect($group->only(['slug', 'color', 'art', 'type']))->toBe(['slug' => 'pharos', 'color' => '#a5152a', 'art' => 'lighthouse', 'type' => 'university']);
    $this->get($group->logoUrl())->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

    // A new logo replaces the file. An admin who is not the owner does not change the link
    $this->actingAs($this->user)->put($url, $base + ['slug' => 'mine', 'logo' => $upload()])->assertSessionHasNoErrors();
    expect($group->refresh()->slug)->toBe('pharos')->and($group->logo)->not->toBe($first);
    Storage::disk('local')->assertMissing($first)->assertExists($group->logo);

    // Private: neither the page nor the logo is for others
    $this->put($url, ['name' => 'ICPC Pharos', 'membership' => 'invite', 'is_public' => true]);
    expect($group->refresh()->is_public)->toBeFalse();
    $this->actingAs($this->third)->get($group->logoUrl())->assertNotFound();

    $this->actingAs($this->owner)->delete($url);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('communities get different links, also with Arabic names', function () {
    $slugs = collect(['ICPC Pharos', 'ICPC Pharos', 'نادي البرمجة', '!!!', '???'])->map(fn ($name) => ($this->community)(['name' => $name])->slug);

    expect($slugs->unique())->toHaveCount(5)->and($slugs[1])->toBe('icpc-pharos-2')->and($slugs[3])->toBe('community')
        ->and($slugs->every(fn ($slug) => preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)))->toBeTrue();
});

test('the sample communities are made once, with the logo of ICPC Pharos', function () {
    Storage::fake('local');
    User::factory()->count(12)->create();
    Problem::factory()->count(8)->create();
    $this->seed(CommunitySeeder::class);
    $this->seed(CommunitySeeder::class);

    expect(Group::count())->toBe(4);
    $this->get('/c/icpc-pharos')->assertOk()->assertInertia(fn ($page) => $page->where('group.color', '#A5152A')->where('group.art', 'lighthouse')->has('next')->has('last'));
    $this->get('/c/icpc-pharos/logo')->assertOk();
});

test('leaving says what ended: a membership, a request or an invitation', function (string $status, string $message) {
    $group = ($this->community)();
    ($this->join)($group, $this->user, ['status' => $status]);
    $this->actingAs($this->user)->delete("/groups/{$group->id}/leave")->assertRedirect('/communities')->assertSessionHas('success', $message);
    expect($group->people()->find($this->user->user_handle))->toBeNull();
})->with([
    ['active', 'You are no longer in the community.'],
    ['requested', 'Your request was cancelled.'],
    ['invited', 'Invitation declined.'],
]);

test('every governorate has a drawing, and the page and the server know the same ones', function () {
    preg_match_all("/^    '?([a-z-]+)'?: \{\R        governorate: '([^']+)'/m", file_get_contents(resource_path('js/components/community-landmarks.tsx')), $drawn);
    expect($drawn[1])->toHaveCount(27)->and(array_unique($drawn[2]))->toHaveCount(27)
        ->and(['balloons', ...$drawn[1]])->toEqualCanonicalizing(Group::ART);

    $group = ($this->community)();
    $this->actingAs($this->owner);
    foreach (Group::ART as $art) {
        $this->put("/groups/{$group->id}", ['name' => 'G', 'slug' => 'g', 'type' => 'club', 'membership' => 'open', 'color' => '#1F4E79', 'art' => $art])->assertRedirect()->assertSessionHasNoErrors();
        expect($group->refresh()->art)->toBe($art);
    }
});
