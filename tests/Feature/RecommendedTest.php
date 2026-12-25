<?php

use App\Models\Authority;
use App\Models\Problem;
use App\Models\Roadmap;
use App\Models\Role;
use App\Models\Sheet;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\RoleAndAuthoritySeeder;

beforeEach(function () {
    [$this->owner, $this->staff, $this->other] = User::factory()->count(3)->create();
    $role = Role::create(['name' => 'Coach', 'description' => '']);
    $role->authorities()->attach(Authority::create(['name' => 'manage_containers', 'description' => '']));
    $this->staff->forceFill(['role_id' => $role->id])->save();
    $this->make = function (string $model, string $title, string $visibility = 'public') {
        $list = new $model(['title' => $title, 'description' => 'D', 'owner_id' => $this->owner->user_handle]);
        $list->setVisibility($visibility);
        $list->save();

        return $list;
    };
    $this->mark = fn (string $type, $list, bool $recommended = true) => $this->from('/dashboard')->put("/recommended/{$type}/{$list->id}", compact('recommended'));
});

dataset('lists', [
    'sheet' => ['sheet', Sheet::class, '/sheet', 'sheets'],
    'topic' => ['topic', Topic::class, '/topics', 'topics'],
    'roadmap' => ['roadmap', Roadmap::class, '/roadmaps', 'roadmaps'],
]);

test('what the staff recommend comes first for everybody', function (string $type, string $model, string $url, string $prop) {
    [$first, $good] = [($this->make)($model, 'First'), ($this->make)($model, 'Good')];
    $changed = $good->fresh()->updated_at;
    $this->travel(1)->hours();
    $this->actingAs($this->staff);
    ($this->mark)($type, $good)->assertRedirect('/dashboard')->assertSessionHasNoErrors();

    $titles = fn () => array_column($this->get($url)->assertOk()->inertiaPage()['props'][$prop], 'recommended_at', 'title');
    $this->actingAs($this->other);
    expect(array_keys($titles()))->toBe(['Good', 'First'])->and($titles()['Good'])->not->toBeNull()->and($titles()['First'])->toBeNull();
    $this->get("{$url}/{$good->id}")->assertInertia(fn ($page) => $page->whereNot("{$type}.recommended_at", null));
    // It is not a change of the owner
    expect($good->fresh()->updated_at->equalTo($changed))->toBeTrue();

    $this->actingAs($this->staff);
    ($this->mark)($type, $good, false)->assertRedirect();
    expect(array_keys($titles()))->toBe(['First', 'Good'])->and($good->fresh()->recommended_at)->toBeNull();
})->with('lists');

test('only the staff who may recommend can do it', function (string $type, string $model) {
    $list = ($this->make)($model, 'Mine');
    ($this->mark)($type, $list)->assertRedirect('/login');
    foreach ([$this->owner, $this->other] as $user) {
        $this->actingAs($user);
        ($this->mark)($type, $list)->assertForbidden();
    }

    // Nor through the form of the owner
    $url = $model::URL."/{$list->id}";
    $this->actingAs($this->owner)->put($url, ['title' => 'Mine', 'visibility' => 'public', 'recommended_at' => now()])->assertSessionHasNoErrors();
    expect($list->fresh()->recommended_at)->toBeNull();
})->with('lists');

test('a private list is not recommended, and closing one takes the mark away', function (string $type, string $model) {
    $this->actingAs($this->staff);
    $private = ($this->make)($model, 'Private', 'private');
    ($this->mark)($type, $private)->assertUnprocessable();
    expect($private->fresh()->recommended_at)->toBeNull();

    $list = ($this->make)($model, 'Open');
    ($this->mark)($type, $list);
    $save = fn (string $visibility) => $this->put($model::URL."/{$list->id}", ['title' => 'Open', 'visibility' => $visibility])->assertSessionHasNoErrors();
    $this->actingAs($this->owner);
    $save('public');
    expect($list->fresh()->recommended_at)->not->toBeNull();
    $save('private');
    $save('public');
    expect($list->fresh()->recommended_at)->toBeNull();
})->with('lists');

test('the pickers offer them after the own ones, and a copy has no mark', function () {
    [$sheet, $good] = [($this->make)(Sheet::class, 'Sheet'), ($this->make)(Sheet::class, 'Good sheet')];
    [, $topic] = [($this->make)(Topic::class, 'Topic'), ($this->make)(Topic::class, 'Good topic')];
    $problem = Problem::factory()->create();
    foreach ([$good, $sheet] as $list) {
        $list->addProblems(collect([$problem->id]));
    }
    $good->recommend(true);
    $topic->recommend(true);
    ($this->make)(Topic::class, 'Newer');

    $this->actingAs($this->other);
    $mine = Topic::create(['title' => 'Own', 'description' => '', 'visibility' => 'private', 'share_token' => 'x', 'owner_id' => $this->other->user_handle]);
    expect($this->getJson('/sheet-picker')->json('*.title'))->toBe(['Good sheet', 'Sheet'])
        ->and(array_slice($this->getJson('/topic-picker')->json('*.title'), 0, 2))->toBe([$mine->title, 'Good topic']);

    $this->post("/sheet/{$good->id}/copy", ['title' => 'Copy']);
    expect(Sheet::firstWhere('title', 'Copy')->recommended_at)->toBeNull();
});

test('the first admin and the coaches may recommend', function () {
    Role::query()->delete();
    Authority::query()->delete();
    $this->seed(RoleAndAuthoritySeeder::class);
    $may = Role::whereHas('authorities', fn ($query) => $query->where('name', 'manage_containers'))->pluck('name')->sort()->values()->all();
    expect($may)->toBe(['Coach', 'Super Admin']);
});
