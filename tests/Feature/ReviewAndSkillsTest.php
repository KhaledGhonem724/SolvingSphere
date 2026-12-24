<?php

use App\Models\Problem;
use App\Models\ProblemReview;
use App\Models\Role;
use App\Models\Submission;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\RoleAndAuthoritySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->samples = json_encode([['input' => '1', 'output' => '1']]);
    $this->problem = Problem::factory()->create(['testcases' => $this->samples, 'problem_handle' => 'one']);
    $this->submit = fn (bool $solved, ?Problem $problem = null) => tap(Submission::factory()->create([
        'owner_id' => $this->user->user_handle, 'problem_id' => ($problem ?? $this->problem)->id,
        'status' => 'done', 'result' => $solved ? 'succeeded' : 'failed',
    ]), fn ($submission) => ProblemReview::record($submission, $solved));
    $this->due = fn () => ProblemReview::sole()->due_on?->toDateString();
    $this->actingAs($this->user);
});

test('a solved problem comes back after 3, 7 and 21 days and then ends', function () {
    ($this->submit)(false);
    expect(ProblemReview::count())->toBe(0);

    ($this->submit)(true);
    foreach ([3, 7, 21] as $days) {
        expect(($this->due)())->toBe(today()->addDays($days)->toDateString());
        ($this->submit)(true); // Too early: it does not count
        expect(($this->due)())->toBe(today()->addDays($days)->toDateString());

        $this->travel($days)->days();
        ($this->submit)(true);
    }
    expect(($this->due)())->toBeNull();

    ($this->submit)(true);
    expect(($this->due)())->toBeNull();
});

test('a mistake in a review starts the days again', function () {
    ($this->submit)(true);
    $this->travel(3)->days();
    ($this->submit)(true);
    $this->travel(7)->days();
    ($this->submit)(false);

    expect(($this->due)())->toBe(today()->addDays(3)->toDateString())->and(ProblemReview::sole()->step)->toBe(0);
});

test('home shows at most three reviews a day', function () {
    $problems = Problem::factory()->count(5)->create(['testcases' => $this->samples]);
    $problems->each(fn ($problem) => ($this->submit)(true, $problem));
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('reviews', 0));

    $this->travel(3)->days();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('reviews', 3)->where('reviews.0.problem_handle', $problems[0]->problem_handle));
    ($this->submit)(true, $problems[0]);
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('reviews', 2));

    $this->travel(1)->days();
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->has('reviews', 3));
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertInertia(fn ($page) => $page->has('reviews', 0));
});

test('reviews of a problem can be stopped and started again', function () {
    $this->get('/problems/one')->assertInertia(fn ($page) => $page->where('review', null));
    $this->post('/reviews/one')->assertForbidden();

    ($this->submit)(true);
    $this->get('/problems/one')->assertInertia(fn ($page) => $page->where('review.is_due', false)->where('review.due_on', today()->addDays(3)->toDateString()));

    // Somebody else cannot stop them
    $this->actingAs(User::factory()->create())->delete('/reviews/one');
    expect(($this->due)())->not->toBeNull();

    $this->actingAs($this->user)->delete('/reviews/one')->assertRedirect();
    $this->get('/problems/one')->assertInertia(fn ($page) => $page->where('review.due_on', null));
    ($this->submit)(true);
    expect(($this->due)())->toBeNull();

    $this->post('/reviews/one')->assertRedirect();
    expect(($this->due)())->toBe(today()->addDays(3)->toDateString());
});

test('the skill map counts each problem once and offers an easy one', function () {
    $tag = fn (string $name) => Tag::named($name)->id;
    $this->problem->tags()->sync([$tag('Graphs'), $tag('Breadth First Search')]);
    Problem::factory()->create(['testcases' => $this->samples, 'problem_handle' => 'hard', 'difficulty' => 'hard'])->tags()->sync([$tag('Graphs')]);
    Problem::factory()->create(['testcases' => $this->samples, 'problem_handle' => 'easy', 'difficulty' => 'easy'])->tags()->sync([$tag('Graphs')]);
    Problem::factory()->create(['problem_handle' => 'no-samples'])->tags()->sync([$tag('Graphs')]);
    ($this->submit)(true);

    $this->get('/profile')->assertOk()->assertInertia(fn ($page) => $page->has('skills', 1)
        ->where('skills.0', ['name' => 'Graphs', 'solved' => 1, 'total' => 3, 'next' => 'easy']));
});

test('one tag is used whatever its spelling', function () {
    expect(Tag::named('merge sort')->id)->toBe(Tag::named('Merge Sort')->id)
        ->and(Tag::named('Breadth-first search')->name)->toBe('Breadth First Search')
        ->and(Tag::count())->toBe(2);
});

test('the migration merges old tags without losing any', function () {
    DB::table('tags')->insert([['name' => 'Merge sort'], ['name' => 'Merge Sort'], ['name' => 'Hashmap'], ['name' => 'Math']]);
    $ids = DB::table('tags')->pluck('id', 'name');
    $other = Problem::factory()->create();
    $this->problem->tags()->sync([$ids['Merge sort'], $ids['Merge Sort'], $ids['Hashmap']]);
    $other->tags()->sync([$ids['Merge Sort'], $ids['Math']]);
    ($this->submit)(true);
    Submission::query()->update(['created_at' => '2026-01-01 10:00:00']);

    $migration = require database_path('migrations/2026_12_23_200000_add_problem_reviews_and_merge_tags.php');
    $migration->down();
    $migration->up();

    expect(DB::table('tags')->orderBy('name')->pluck('name')->all())->toBe(['Hash Maps', 'Math', 'Merge Sort'])
        ->and($this->problem->tags()->orderBy('name')->pluck('name')->all())->toBe(['Hash Maps', 'Merge Sort'])
        ->and($other->tags()->orderBy('name')->pluck('name')->all())->toBe(['Math', 'Merge Sort'])
        ->and(($this->due)())->toBe('2026-01-04');
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'MySQL takes "Merge sort" and "Merge Sort" for one name, so it never has both');

test('only staff who manage problems set the difficulty', function () {
    $this->seed(RoleAndAuthoritySeeder::class);
    $this->patch('/staff/problems/one/difficulty', ['difficulty' => 'hard'])->assertForbidden();

    $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'Coach')->value('id')]));
    $this->patch('/staff/problems/one/difficulty', ['difficulty' => 'wrong'])->assertSessionHasErrors('difficulty');
    $this->patch('/staff/problems/one/difficulty', ['difficulty' => 'hard'])->assertSessionHasNoErrors();
    expect($this->problem->fresh()->difficulty)->toBe('hard');

    $this->patch('/staff/problems/one/difficulty', ['difficulty' => null])->assertSessionHasNoErrors();
    $this->get('/problems?difficulty=unknown')->assertInertia(fn ($page) => $page->has('problems.data', 1));
});

test('missing difficulties are read from HackerEarth and nothing else changes', function () {
    Sleep::fake();
    $link = 'https://www.hackerearth.com/problem/algorithm/';
    $this->problem->update(['difficulty' => 'easy', 'website' => 'HackerEarth', 'link' => $link.'known-1/']);
    foreach (['found', 'silent', 'broken'] as $name) {
        Problem::factory()->create(['problem_handle' => $name, 'title' => $name, 'website' => 'HackerEarth', 'link' => $link.$name.'-1/']);
    }
    $page = fn (?string $level) => '<script>self.__next_f.push([1,'.json_encode(json_encode(['problem_data' => ['title' => 'New title', 'tags' => '', 'level' => $level]])).'])</script>';
    Http::fake(['*found*' => Http::response($page('M')), '*silent*' => Http::response($page(null)), '*' => Http::response('', 404)]);

    $this->artisan('app:fetch-difficulties')->expectsOutputToContain('1 of 3')->assertSuccessful();

    expect(Problem::where('problem_handle', '!=', 'one')->orderBy('id')->pluck('difficulty', 'title')->all())->toBe(['found' => 'medium', 'silent' => null, 'broken' => null]);
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'known-1'));
});
