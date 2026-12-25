<?php

use App\Models\Blog;
use App\Models\Group;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use Database\Seeders\CommunitySeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/*
| Opens every page of the site as different people, and looks for what no page may send: the address of somebody else,
| hidden tests and secret links. A page that is added later is checked without changing this file.
*/

beforeEach(function () {
    Storage::fake('local');
    $this->people = User::factory()->count(14)->sequence(fn ($sequence) => [
        'user_handle' => "person-{$sequence->index}", 'name' => "Person {$sequence->index}", 'email' => "secret-{$sequence->index}@private.test",
    ])->create();
    Problem::factory()->count(8)->sequence(fn ($sequence) => ['problem_handle' => "problem-{$sequence->index}"])->create([
        'testcases' => json_encode([['input' => '1', 'output' => '1']]),
        'judge' => ['tests' => [['input' => 'HIDDEN-TEST-INPUT', 'output' => 'HIDDEN-TEST-OUTPUT']]],
    ]);
    $this->seed(CommunitySeeder::class);

    $this->group = Group::firstWhere('slug', 'icpc-pharos');
    $this->owner = $this->group->owner_id;
    $this->sent = Submission::factory()->create(['owner_id' => $this->owner, 'problem_id' => Problem::first()->id, 'status' => 'done', 'result' => 'succeeded']);
    $this->blog = Blog::create(['title' => 'Blog', 'content' => 'Text', 'blog_type' => 'discussion', 'owner_id' => $this->owner, 'status' => 'visible']);

    // Something for each name that a route asks for. Pages that need more than this are named in the test.
    $training = $this->group->trainings()->where('status', '!=', 'draft')->first();
    $this->values = [
        'group' => $this->group->id, 'group:slug' => $this->group->slug, 'event' => $this->group->events()->where('for_teams', true)->latest('id')->value('id'),
        'training' => $training?->id, 'week' => $training?->weeks()->value('id'), 'problem' => 'problem-0', 'blog' => $this->blog->id, 'user' => $this->owner,
        'id' => $this->sent->id, 'run' => 'none', 'token' => 'none', 'hash' => 'none', 'level' => 1,
    ];
});

test('no page sends private things to people who should not have them', function (string $who) {
    $role = fn (string $role) => $this->group->members()->wherePivot('role', $role)->where('users.user_handle', '!=', $this->owner)->first();
    $viewer = match ($who) {
        'visitor' => null,
        'stranger' => User::factory()->create(['email' => 'stranger@private.test']),
        default => $role($who),
    };
    expect($who === 'visitor' || $viewer !== null)->toBeTrue();
    if ($viewer) {
        $this->actingAs($viewer);
    }
    $others = $this->people->pluck('email')->reject(fn ($email) => $email === $viewer?->email);

    $opened = 0;
    foreach (Route::getRoutes() as $route) {
        if (! in_array('GET', $route->methods(), true) || preg_match('#^(staff|_|storage|broadcasting|up$|verify-email)#', $route->uri())) {
            continue; // Staff pages have their own rights
        }
        $address = preg_replace_callback('/\{(\w+)(:\w+)?\??\}/', fn ($name) => $this->values[$name[1].($route->bindingFieldFor($name[1]) ? ':'.$route->bindingFieldFor($name[1]) : '')] ?? 1, $route->uri());
        $response = $this->get('/'.$address);
        expect($response->getStatusCode())->toBeLessThan(500, "{$address} breaks for the {$who}");
        if ($response->getStatusCode() !== 200) {
            continue;
        }
        $opened++;
        $page = html_entity_decode((string) $response->getContent());
        $found = $others->filter(fn ($email) => str_contains($page, $email))->values()->all();
        expect($found)->toBe([], "{$address} sends addresses to the {$who}")
            ->and(str_contains($page, 'HIDDEN-TEST'))->toBeFalse("{$address} sends hidden tests to the {$who}")
            ->and(preg_match('/"(password|remember_token|judge|pin)":(?!null)["\[{]/', $page))->toBe(0, "{$address} sends a secret field to the {$who}");
    }
    expect($opened)->toBeGreaterThan($who === 'visitor' ? 8 : 30);
})->with(['visitor', 'stranger', 'member', 'coach']);
