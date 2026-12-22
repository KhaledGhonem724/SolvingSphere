<?php

use App\Models\Blog;
use App\Models\Problem;
use App\Models\Sheet;
use App\Models\Submission;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->problem = Problem::factory()->create(['problem_handle' => 'graph-1', 'title' => 'Shortest Path']);
    $this->actingAs($this->user);
});

function pageProps($response): array
{
    return json_decode(json_encode($response->assertOk()->viewData('page')['props']), true);
}

test('the submissions list is paginated newest first and keeps filters', function () {
    Submission::factory()->count(25)->create(['language' => 'java']);
    $newest = Submission::factory()->create(['language' => 'java']);
    Submission::factory()->create(['language' => 'cpp']);

    $page = pageProps($this->get('/submissions?language=java'))['submissions'];

    expect($page['data'])->toHaveCount(20)
        ->and($page['total'])->toBe(26)
        ->and($page['data'][0]['id'])->toBe($newest->id)
        ->and($page['next_page_url'])->toContain('language=java');

    expect(pageProps($this->get($page['next_page_url']))['submissions']['data'])->toHaveCount(6);
});

test('the submissions list does not send code or emails', function () {
    Submission::factory()->create();

    $row = pageProps($this->get('/submissions'))['submissions']['data'][0];

    expect($row)->not->toHaveKeys(['code', 'ai_response'])
        ->and($row['problem']['problem_handle'])->toBe('graph-1')
        ->and($row['problem'])->not->toHaveKey('statement')
        ->and($row['owner']['name'])->toBe($this->user->name)
        ->and($row['owner'])->not->toHaveKey('email');
});

test('the problem page sends only the five newest submissions and the total', function () {
    $ids = Submission::factory()->count(8)->create()->pluck('id');

    $problem = pageProps($this->get('/problems/graph-1'))['problem'];

    expect(array_column($problem['submissions'], 'id'))->toBe($ids->reverse()->take(5)->values()->all())
        ->and($problem['submissions_count'])->toBe(8)
        ->and($problem['submissions'][0])->not->toHaveKey('code')
        ->and($problem['submissions'][0]['owner'])->toBe(['user_handle' => $this->user->user_handle, 'name' => $this->user->name]);
});

test('list pages do not send problem statements', function () {
    $container = ['title' => 'T', 'description' => 'D', 'visibility' => 'public', 'owner_id' => $this->user->user_handle];
    ($sheet = Sheet::create($container))->problems()->attach($this->problem);
    ($topic = Topic::create($container))->problems()->attach($this->problem, ['external_link' => 'https://x.test']);

    $list = pageProps($this->get('/problems'))['problems']['data'][0];
    $inSheet = pageProps($this->get("/sheet/{$sheet->id}"))['sheet']['problems'][0];
    $inTopic = pageProps($this->get("/topics/{$topic->id}"))['topic']['problems'][0];

    foreach ([$list, $inSheet, $inTopic] as $problem) {
        expect($problem)->not->toHaveKey('statement')->and($problem['title'])->toBe('Shortest Path');
    }
    expect($inTopic['pivot']['external_link'])->toBe('https://x.test');

    expect(pageProps($this->get("/sheet/{$sheet->id}/add-problem")))->not->toHaveKey('problems')
        ->and(pageProps($this->get("/topics/{$topic->id}/add-problem")))->not->toHaveKey('problems');
});

test('problems can be searched by handle or title', function () {
    Problem::factory()->count(15)->sequence(fn ($s) => ['problem_handle' => "dp-{$s->index}", 'title' => 'Knapsack'])->create();

    $this->getJson('/problem-search?q=shortest')->assertOk()
        ->assertExactJson([['problem_handle' => 'graph-1', 'title' => 'Shortest Path']]);
    $this->getJson('/problem-search?q=graph')->assertJsonCount(1);
    $this->getJson('/problem-search?q=dp-')->assertJsonCount(10);
    $this->getJson('/problem-search?q=')->assertExactJson([]);
    $this->getJson('/problem-search?q=%25')->assertExactJson([]);

    auth()->logout();
    $this->getJson('/problem-search?q=graph')->assertUnauthorized();
});

test('profile queries do not grow with the number of blogs', function () {
    $count = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $stats = pageProps($this->get('/profile'))['statistics'];

        return [count(DB::getQueryLog()), $stats['totalBlogScore']];
    };

    Blog::factory()->create(['owner_id' => $this->user->user_handle, 'score' => 3]);
    $count(); // the first request also records activity
    [$few] = $count();
    Blog::factory()->count(10)->create(['owner_id' => $this->user->user_handle, 'score' => 2]);
    [$many, $score] = $count();

    expect($many)->toBe($few)->and((int) $score)->toBe(23);
});
