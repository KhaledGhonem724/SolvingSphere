<?php

use App\Models\Child;
use App\Models\User;
use App\Services\KidsLevels;
use App\Services\KidsRewards;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Page;

const PIN = '482915';

function child(User $parent, array $values = []): Child
{
    return Child::create($values + [
        'parent_id' => $parent->user_handle, 'player_number' => Child::newNumber(), 'pin' => PIN, 'nickname' => 'Star', 'avatar' => 'fox',
    ]);
}

beforeEach(function () {
    $this->parent = User::factory()->create();
    $this->child = child($this->parent);
    $this->enter = fn (?string $number = null, string $pin = PIN) => $this->post('/kids/login', ['player_number' => $number ?? $this->child->player_number, 'pin' => $pin]);
});

test('every level can be solved with the blocks it offers', function () {
    $run = Process::path(base_path())->run(['node', '--experimental-strip-types', '--no-warnings', 'tests/kids-levels.ts']);

    expect(trim($run->output().$run->errorOutput()))->toBe('ok 24');
});

test('a parent makes, changes and deletes an account', function () {
    $this->actingAs($this->parent);
    $data = ['nickname' => 'Comet', 'avatar' => 'owl', 'pin' => '٧٣٠٢٥٨', 'consent' => true];

    $this->post('/children', ['consent' => false] + $data)->assertSessionHasErrors('consent');
    $this->post('/children', $data)->assertSessionHasNoErrors();
    $made = Child::latest('id')->first();
    expect($made)->nickname->toBe('Comet')->player_number->toMatch('/^\d{7}$/')->pin->not->toContain('730258')
        ->and(password_verify('730258', $made->pin))->toBeTrue();

    $this->put("/children/{$made->id}", ['nickname' => 'Moon', 'avatar' => 'cat', 'pin' => ''])->assertSessionHasNoErrors();
    expect($made->fresh())->nickname->toBe('Moon')->pin->toBe($made->pin);

    $this->get('/children')->assertInertia(fn (Page $page) => $page->has('children', 2)
        ->where('children.1.nickname', 'Moon')->missing('children.1.pin')->has('children.1.worlds', 3));
    $this->delete("/children/{$made->id}");
    expect(Child::count())->toBe(1);
});

test('easy secret numbers are refused', function (string $pin) {
    $this->actingAs($this->parent)->post('/children', ['nickname' => 'A', 'avatar' => 'owl', 'pin' => $pin, 'consent' => true])->assertSessionHasErrors('pin');
})->with(['111111', '121212', '123456', '987654', '12345', '1234567', 'abcdef', '']);

test('a parent has a limited number of children', function () {
    foreach (range(2, Child::PER_PARENT) as $ignored) {
        child($this->parent);
    }
    $this->actingAs($this->parent)->post('/children', ['nickname' => 'A', 'avatar' => 'owl', 'pin' => PIN, 'consent' => true])->assertSessionHasErrors('nickname');
});

test('nobody touches the children of another parent', function () {
    $this->actingAs(User::factory()->create());

    $this->put("/children/{$this->child->id}", ['nickname' => 'X', 'avatar' => 'cat'])->assertNotFound();
    $this->post("/children/{$this->child->id}/play")->assertNotFound();
    $this->delete("/children/{$this->child->id}")->assertNotFound();
    $this->get('/children')->assertInertia(fn (Page $page) => $page->has('children', 0));
    expect($this->child->fresh()->nickname)->toBe('Star');
});

test('a child signs in with two numbers, in any digits', function () {
    $arabic = strtr($this->child->player_number, array_combine(range(0, 9), mb_str_split('٠١٢٣٤٥٦٧٨٩')));

    ($this->enter)($arabic, '٤٨٢٩١٥')->assertRedirect('/kids');
    $this->get('/kids')->assertInertia(fn (Page $page) => $page->component('kids/Home')->where('child.nickname', 'Star')
        ->where('auth.user', null)->has('levels', 24)->missing('child.player_number'));
    $this->get('/kids/login')->assertRedirect('/kids');
});

test('guessing the secret number is stopped', function () {
    foreach (range(1, 10) as $ignored) {
        ($this->enter)(pin: '000000')->assertSessionHasErrors(['pin' => 'The player number or the secret number is not right.']);
    }
    ($this->enter)()->assertSessionHasErrors(['pin' => 'Too many tries. Wait a little and ask your parent for help.']);
    $this->assertGuest('child');

    // From other places too, for the same child
    foreach (range(1, 10) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"]);
        ($this->enter)(pin: '000000');
    }
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1']);
    ($this->enter)()->assertSessionHasErrors('pin');
    $this->assertGuest('child');
});

test('a child signed in sees only the games', function (string $method, string $path) {
    ($this->enter)();
    $this->get('/kidsx')->assertNotFound();

    $this->call($method, $path)->assertRedirect('/kids');
})->with([
    ['GET', '/'], ['GET', '/login'], ['GET', '/register'], ['GET', '/dashboard'], ['GET', '/problems'], ['GET', '/blogs'], ['GET', '/search?q=a'],
    ['GET', '/chat'], ['GET', '/children'], ['GET', '/settings/profile'], ['POST', '/login'], ['POST', '/children'], ['POST', '/broadcasting/auth'],
]);

test('a parent who hands over the device is signed out of it', function () {
    $this->actingAs($this->parent)->post("/children/{$this->child->id}/play")->assertRedirect('/kids');
    $this->assertGuest('web')->assertAuthenticated('child');

    $this->post('/kids/leave')->assertRedirect('/kids/login');
    $this->assertGuest('child');
    $this->get('/children')->assertRedirect('/login');
});

test('visitors and grown-ups have no way into the games of a child', function () {
    $this->get('/kids')->assertRedirect('/kids/login');
    $this->actingAs($this->parent)->get('/kids/play/maze-1')->assertRedirect('/kids/login');
    $this->post('/kids/play/maze-1', ['stars' => 3])->assertRedirect('/kids/login');
});

test('a new secret number closes the game on other devices', function () {
    ($this->enter)();
    $this->get('/kids')->assertOk();
    $this->child->fresh()->update(['pin' => '730258']);
    auth('child')->forgetUser();

    $this->get('/kids')->assertRedirect('/kids/login');
});

test('levels open one after the other and keep the best stars', function () {
    ($this->enter)();
    $this->get('/kids/play/maze-2')->assertRedirect('/kids');
    $this->post('/kids/play/maze-2', ['stars' => 3])->assertForbidden();
    $this->get('/kids/play/nothing')->assertNotFound();
    $this->post('/kids/play/maze-1', ['stars' => 4])->assertSessionHasErrors('stars');
    $this->post('/kids/play/maze-1', ['stars' => 1, 'blocks' => 'not json'])->assertSessionHasErrors('blocks');
    $this->post('/kids/play/maze-1', ['stars' => 1, 'blocks' => json_encode(['x' => str_repeat('a', 20001)])])->assertSessionHasErrors('blocks');

    $this->post('/kids/play/maze-1', ['stars' => 3, 'blocks' => '{"blocks":{"blocks":[]}}'])->assertSessionHasNoErrors();
    $this->post('/kids/play/maze-1', ['stars' => 1, 'blocks' => '{"blocks":{"blocks":[1]}}']);
    expect($this->child->progress()->sole())->stars->toBe(3)->blocks->toBe(['blocks' => ['blocks' => [1]]]);

    $this->get('/kids/play/maze-2')->assertInertia(fn (Page $page) => $page->component('kids/Play')->where('number', 2)->where('next', 'maze-3')->where('child.stars', 3));
    $this->get('/kids/play/draw-8')->assertRedirect('/kids');
    expect($this->child->fresh()->last_played_at)->not->toBeNull();
});

test('a streak forgives one missed day and ends after two', function () {
    $play = function (string $day) {
        $this->travelTo($day.' 12:00');
        ($this->enter)();
        $this->post('/kids/play/maze-1', ['stars' => 1])->assertSessionHasNoErrors();
    };
    $streak = fn () => app(KidsRewards::class)->streak($this->child);
    expect($streak())->current->toBe(0)->today->toBeFalse()->week->toHaveCount(7);

    $play('2027-03-01');
    $play('2027-03-01');
    expect($streak())->current->toBe(1)->today->toBeTrue();
    $play('2027-03-02');
    $play('2027-03-04');
    expect($streak())->current->toBe(3)->total->toBe(3)
        ->and(array_column($streak()['week'], 'played'))->toBe([false, false, false, true, true, false, true]);

    $this->travelTo('2027-03-06 23:00');
    expect($streak())->current->toBe(3)->today->toBeFalse();
    $this->travelTo('2027-03-07 01:00');
    expect($streak())->current->toBe(0)->longest->toBe(3);
    $play('2027-03-07');
    expect($streak())->current->toBe(1)->longest->toBe(3)
        ->and(app(KidsRewards::class)->earned($this->child))->toContain('streak-3');
});

test('solving gives badges once, and tells which are new', function () {
    ($this->enter)();
    $this->from('/kids/play/maze-1')->post('/kids/play/maze-1', ['stars' => 3])->assertSessionHas('earned', ['first', 'three'])->assertSessionHas('newDay', true);
    $this->get('/kids/play/maze-1')->assertInertia(fn (Page $page) => $page->where('earned', ['first', 'three'])->where('newDay', true)->where('child.streak', 1));
    $this->post('/kids/play/maze-1', ['stars' => 3])->assertSessionHas('earned', [])->assertSessionHas('newDay', false);

    foreach (app(KidsLevels::class)->all() as $level) {
        $this->child->progress()->updateOrCreate(['level' => $level['id']], ['stars' => 3]);
    }
    expect(app(KidsRewards::class)->earned($this->child))->toHaveCount(11)->toContain('all', 'maze', 'draw', 'order', 'repeat', 'if')->not->toContain('streak-3');
});

test('a child wears only what was opened', function () {
    ($this->enter)();
    $this->put('/kids/me', ['hat' => 'crown'])->assertSessionHasErrors('hat');
    $this->put('/kids/me', ['theme' => 'space'])->assertSessionHasErrors('theme');
    $this->put('/kids/me', ['avatar' => 'dragon'])->assertSessionHasErrors('avatar');
    $this->put('/kids/me', ['theme' => 'candy', 'avatar' => 'owl', 'nickname' => 'Other', 'pin' => '000000'])->assertSessionHasNoErrors();
    $this->child->progress()->create(['level' => 'maze-1', 'stars' => 1]);
    $this->put('/kids/me', ['hat' => 'cap'])->assertSessionHasNoErrors();

    expect($this->child->fresh())->hat->toBe('cap')->theme->toBe('candy')->avatar->toBe('owl')->nickname->toBe('Star')->pin->toBe($this->child->pin);
    $this->get('/kids/me')->assertInertia(fn (Page $page) => $page->component('kids/Me')->has('badges', 14)->where('child.hat', 'cap')->missing('child.player_number'));
    $this->put('/kids/me', ['hat' => null]);
    expect($this->child->fresh()->hat)->toBeNull();
});

test('every reward opens with a badge that exists', function () {
    $badges = array_column(app(KidsRewards::class)->badges($this->child), 'id');
    expect(array_diff(array_filter([...KidsRewards::HATS, ...KidsRewards::THEMES]), $badges))->toBe([]);
});

test('a child account goes when its parent does', function () {
    $this->child->progress()->create(['level' => 'maze-1', 'stars' => 2]);
    app(KidsRewards::class)->playedToday($this->child);
    $this->parent->delete();

    $this->assertDatabaseCount('children', 0)->assertDatabaseCount('child_progress', 0)->assertDatabaseCount('child_days', 0);
});
