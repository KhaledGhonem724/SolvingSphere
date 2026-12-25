<?php

use App\Models\Problem;
use App\Models\Sheet;
use App\Models\Submission;
use App\Models\Tag;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    [$this->user, $this->other] = User::factory()->count(2)->create();
    $this->actingAs($this->user);
    $this->problems = Problem::factory()->count(4)->sequence(fn ($s) => ['problem_handle' => "p-{$s->index}", 'title' => "Problem {$s->index}"])->create();
    $this->make = fn (string $model, ?User $owner = null, string $title = 'Mine') => $model::create([
        'title' => $title, 'description' => '', 'visibility' => 'public', 'owner_id' => ($owner ?? $this->user)->user_handle,
    ]);
    $this->handles = fn (Sheet|Topic $list) => $list->problems()->pluck('problem_handle')->all();
});

dataset('lists', ['sheet' => [Sheet::class, 'sheet'], 'topic' => [Topic::class, 'topic']]);

test('problems are added in order and once, and taken out again', function (string $model, string $type) {
    $list = ($this->make)($model);
    $url = "/my-lists/{$type}/{$list->id}";

    $this->postJson($url, ['problems' => ['p-2', 'p-0']])->assertOk()->assertJson(['type' => $type, 'problems_count' => 2, 'has' => 2]);
    $this->postJson($url, ['problems' => ['p-1', 'p-2']])->assertJson(['problems_count' => 3, 'has' => 2]);
    expect(($this->handles)($list))->toBe(['p-2', 'p-0', 'p-1']);

    $this->deleteJson($url, ['problems' => ['p-0']])->assertJson(['problems_count' => 2, 'has' => 0]);
    expect(($this->handles)($list))->toBe(['p-2', 'p-1']);
})->with('lists');

test('taking out can be undone, with its place and its link', function () {
    $topic = ($this->make)(Topic::class);
    $url = "/my-lists/topic/{$topic->id}";
    $this->postJson($url, ['problems' => ['p-0', 'p-1', 'p-2']]);
    $this->putJson("{$url}/link", ['problems' => ['p-1'], 'external_link' => 'https://example.com/a'])->assertOk();
    $pivot = $topic->problems()->firstWhere('problem_handle', 'p-1')->pivot;
    expect($pivot->external_link)->toBe('https://example.com/a');

    $this->deleteJson($url, ['problems' => ['p-1']])->assertOk();
    $this->postJson("{$url}/restore", ['problems' => ['p-1'], 'position' => $pivot->position, 'external_link' => $pivot->external_link])->assertOk();

    expect(($this->handles)($topic))->toBe(['p-0', 'p-1', 'p-2'])
        ->and($topic->problems()->firstWhere('problem_handle', 'p-1')->pivot->external_link)->toBe('https://example.com/a');

    $this->putJson("{$url}/link", ['problems' => ['p-1'], 'external_link' => 'javascript:alert(1)'])->assertUnprocessable()
        ->assertJsonPath('message', 'Write the full link, starting with https://');
    $this->putJson("{$url}/link", ['problems' => ['p-1'], 'external_link' => ''])->assertOk();
    expect($topic->problems()->firstWhere('problem_handle', 'p-1')->pivot->external_link)->toBeNull();
});

test('nobody changes the list of someone else', function (string $model, string $type) {
    $list = ($this->make)($model, $this->other);
    $list->addProblems(collect([$this->problems[0]->id]));
    $url = "/my-lists/{$type}/{$list->id}";

    $this->postJson($url, ['problems' => ['p-1']])->assertForbidden();
    $this->deleteJson($url, ['problems' => ['p-0']])->assertForbidden();
    $this->postJson("{$url}/restore", ['problems' => ['p-1'], 'position' => 1])->assertForbidden();
    $this->postJson("{$url}/paste", ['line' => 'p-1'])->assertForbidden();
    expect(($this->handles)($list))->toBe(['p-0']);

    auth()->logout();
    $this->postJson($url, ['problems' => ['p-1']])->assertUnauthorized();
    $this->getJson('/my-lists')->assertUnauthorized();
})->with('lists');

test('the window shows only my lists, the last used first, and what they have', function () {
    $old = ($this->make)(Sheet::class, title: 'Old');
    $new = ($this->make)(Sheet::class, title: 'New');
    ($this->make)(Sheet::class, $this->other, 'Theirs');
    ($this->make)(Topic::class, title: 'Graphs');
    $this->travel(1)->minutes();
    $this->postJson("/my-lists/sheet/{$old->id}", ['problems' => ['p-0']]);

    $lists = $this->getJson('/my-lists?problems[]=p-0&problems[]=p-1')->assertOk()->collect();
    expect($lists->pluck('title')->all())->toBe(['Old', 'New', 'Graphs'])
        ->and($lists->pluck('has')->all())->toBe([1, 0, 0]);
});

test('a new list is made with the problems in it', function (string $model, string $type) {
    $this->postJson('/my-lists', ['type' => $type, 'title' => '', 'public' => false, 'problems' => ['p-1']])->assertUnprocessable();
    $this->postJson('/my-lists', ['type' => $type, 'title' => 'Week 1', 'public' => false, 'problems' => ['p-1', 'p-0']])->assertCreated()->assertJson(['has' => 2]);

    $list = $model::sole();
    expect($list->owner_id)->toBe($this->user->user_handle)->and($list->visibility)->toBe('private')
        ->and($list->share_token)->not->toBeNull()->and(($this->handles)($list))->toBe(['p-1', 'p-0']);

    $this->postJson('/my-lists', ['type' => $type, 'title' => 'Open', 'public' => true])->assertCreated();
    expect($model::firstWhere('title', 'Open')->share_token)->toBeNull();
})->with('lists');

test('unknown problems and a full list are refused', function () {
    $sheet = ($this->make)(Sheet::class);
    $url = "/my-lists/sheet/{$sheet->id}";

    $this->postJson($url, ['problems' => ['p-0', 'nope']])->assertUnprocessable()->assertJsonPath('message', 'There is no such problem.');
    $this->postJson($url, [])->assertUnprocessable();
    $this->postJson('/my-lists/blog/1', ['problems' => ['p-0']])->assertNotFound();
    expect($sheet->problems()->count())->toBe(0);

    $sheet->addProblems(Problem::factory()->count(Sheet::MAX_PROBLEMS)->create()->pluck('id'));
    $this->postJson($url, ['problems' => ['p-0']])->assertUnprocessable()->assertJsonPath('message', 'This list is full.');
});

test('links and handles can be pasted, and what is not here is brought from its site', function () {
    $sheet = ($this->make)(Sheet::class);
    $paste = fn (string $line) => $this->postJson("/my-lists/sheet/{$sheet->id}/paste", ['line' => $line]);
    Http::fake(['*' => Http::response('', 500)]);

    $paste('p-0')->assertOk()->assertExactJson(['problem_handle' => 'p-0', 'title' => 'Problem 0', 'added' => true]);
    $paste(url('/problems/p-1?from=mail'))->assertJson(['problem_handle' => 'p-1', 'added' => true]);
    $paste('p-0')->assertJson(['added' => false]);
    Http::assertNothingSent();

    $paste('https://leetcode.com/problems/two-sum/')->assertJson(['title' => 'Two Sum', 'added' => true]);
    $paste('https://example.com/problems/p-2')->assertUnprocessable()->assertJsonPath('message', 'This is not the link of a problem on a site we know.');
    $paste('https://codeforces.com/problemset/problem/4/A')->assertUnprocessable()->assertJsonPath('message', 'Could not read this problem from its site. Check the link and try again.');
    $paste('nope')->assertUnprocessable()->assertJsonPath('message', 'There is no such problem.');

    expect(($this->handles)($sheet))->toHaveCount(3)->and(($this->handles)($sheet)[0])->toBe('p-0');
});

test('the picker finds by name, difficulty, tag and what is left to try', function () {
    $this->problems[0]->update(['difficulty' => 'easy']);
    $this->problems[1]->update(['difficulty' => 'hard']);
    $this->problems[1]->tags()->attach($tag = Tag::create(['name' => 'Graphs']));
    Tag::create(['name' => 'Empty']);
    Submission::factory()->create(['owner_id' => $this->user->user_handle, 'problem_id' => $this->problems[0]->id, 'result' => 'succeeded']);
    $pick = fn (array $query) => $this->getJson('/problem-picker?'.http_build_query($query))->assertOk()->json('problems.*.problem_handle');

    expect($pick(['q' => 'problem 2']))->toBe(['p-2'])
        ->and($pick(['q' => '%']))->toBe([])
        ->and($pick(['q' => '', 'difficulty' => 'easy']))->toBe(['p-0'])
        ->and($pick(['tag' => $tag->id]))->toBe(['p-1'])
        ->and($pick(['todo' => 1]))->toBe(['p-1', 'p-2', 'p-3'])
        ->and($pick(['handles' => ['p-3', 'p-1']]))->toBe(['p-1', 'p-3']);

    $row = $this->getJson('/problem-picker?q=problem 0')->json('problems.0');
    expect($row['state'])->toBe('solved')->and(array_keys($row))->toBe(['problem_handle', 'title', 'website', 'difficulty', 'state']);
    $this->getJson('/problem-tags')->assertExactJson([['id' => $tag->id, 'name' => 'Graphs']]);

    Problem::factory()->count(20)->create();
    $this->getJson('/problem-picker')->assertJsonCount(12, 'problems')->assertJsonPath('more', true);
});

test('contests are offered only problems whose result we can know', function () {
    Problem::query()->update(['website' => 'LeetCode']);
    Problem::factory()->create(['problem_handle' => 'known', 'website' => 'Codeforces']);

    expect($this->getJson('/problem-picker?judged=1')->json('problems.*.problem_handle'))->toBe(['known']);
});

test('old links to the adding pages open the list', function () {
    $sheet = ($this->make)(Sheet::class);
    $this->get("/sheet/{$sheet->id}/add-problem")->assertRedirect("/sheet/{$sheet->id}");
    $topic = ($this->make)(Topic::class);
    $this->get("/topics/{$topic->id}/add-problem")->assertRedirect("/topics/{$topic->id}");
});

test('the update keeps the order of old lists and drops what was in twice', function () {
    $migration = require database_path('migrations/2027_01_03_100000_order_problems_of_sheets_and_topics.php');
    $sheet = ($this->make)(Sheet::class);
    $migration->down();
    foreach ([3, 1, 3, 0] as $index) {
        DB::table('sheet_problem')->insert(['sheet_id' => $sheet->id, 'problem_id' => $this->problems[$index]->id]);
    }
    $migration->up();

    expect($sheet->problems()->get()->map(fn ($problem) => [$problem->problem_handle, $problem->pivot->position])->all())->toBe([['p-3', 1], ['p-1', 2], ['p-0', 3]]);
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'MySQL ends the transaction of the test when a table changes');
