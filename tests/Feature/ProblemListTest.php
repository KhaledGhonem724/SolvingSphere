<?php

use App\Models\Problem;
use App\Models\Tag;
use App\Models\User;

beforeEach(function () {
    [$math, $graphs] = [Tag::create(['name' => 'math']), Tag::create(['name' => 'graphs'])];
    $this->tags = ['math' => $math->id, 'graphs' => $graphs->id];

    Problem::factory()->create(['title' => 'Both', 'website' => 'HackerEarth'])->tags()->attach([$math->id, $graphs->id]);
    Problem::factory()->create(['title' => 'Only math', 'website' => 'Other'])->tags()->attach($math->id);
    Problem::factory()->create(['title' => 'No tags', 'website' => 'Other']);
});

test('guests can filter problems', function (array $filters, array $expected) {
    if (isset($filters['tags'])) {
        $filters['tags'] = array_map(fn ($name) => $this->tags[$name], $filters['tags']);
    }

    $titles = collect($this->get('/problems?'.http_build_query($filters))->assertOk()->viewData('page')['props']['problems']['data'] ?? [])->pluck('title');
    expect($titles->sort()->values()->all())->toBe($expected);
})->with([
    'none' => [[], ['Both', 'No tags', 'Only math']],
    'title' => [['title' => 'math'], ['Only math']],
    'website' => [['website' => 'Other'], ['No tags', 'Only math']],
    'any tag' => [['tags' => ['math', 'graphs']], ['Both', 'Only math']],
    'all tags' => [['tags' => ['math', 'graphs'], 'match_all_tags' => 1], ['Both']],
]);

test('a missing problem is not found and guests cannot add or submit', function () {
    $handle = rawurlencode(Problem::first()->problem_handle);

    $this->get("/problems/{$handle}")->assertOk();
    $this->get('/problems/nope')->assertNotFound();
    $this->get('/problems/create')->assertRedirect('/login');
    $this->post('/problems/create')->assertRedirect('/login');
    $this->post("/problems/{$handle}/submissions/create")->assertRedirect('/login');

    $this->actingAs(User::factory()->create())->get('/problems/create')->assertRedirect('/sources');
});
