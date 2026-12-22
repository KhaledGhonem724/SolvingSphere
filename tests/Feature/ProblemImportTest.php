<?php

use App\Models\Problem;
use App\Models\User;
use App\Services\HackerEarthImporter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

const PROBLEM_URL = 'https://www.hackerearth.com/practice/algorithms/searching/practice-problems/algorithm/add-two-ab12/';

beforeEach(fn () => $this->actingAs(User::factory()->create()));

/** A page shaped like theirs: JSON split over several script chunks. */
function problemPage(array $extra = []): string
{
    $data = json_encode(['x' => 1, 'problem_data' => array_replace([
        'title' => 'Add "two" {numbers}', 'description' => 'SECRET STATEMENT', 'tags' => 'Easy,,Math,Easy,easy,Approved,Open',
        'time_limit' => 1, 'memory_limit' => 256, 'extra' => ['sample_input' => "1 2\r\n", 'sample_output' => "3\r\n", 'event' => ['a' => '}']],
    ], $extra), 'after' => ['problem_data' => null]]);

    return '<html>'.implode('', array_map(
        fn ($part) => '<script>self.__next_f.push([1,'.json_encode($part, JSON_UNESCAPED_SLASHES).'])</script>',
        mb_str_split($data, 70),
    )).'</html>';
}

test('importing keeps the facts and samples but not the statement', function () {
    Http::fake(['*' => Http::response(problemPage())]);

    $this->post('/problems/create', ['problem-url' => PROBLEM_URL.'?ref=x#top'])->assertRedirect('/problems/add-two-ab12');

    $problem = Problem::sole();
    expect($problem->only(['title', 'link', 'timelimit', 'memorylimit', 'statement']))->toBe([
        'title' => 'Add "two" {numbers}', 'link' => PROBLEM_URL, 'timelimit' => '1 Sec', 'memorylimit' => '256 MB', 'statement' => '',
    ])
        ->and($problem->sampleTests())->toBe([['input' => "1 2\r\n", 'output' => "3\r\n"]])
        ->and($problem->tags->pluck('name')->sort()->values()->all())->toBe(['Easy', 'Math']);
    $this->get('/problems/add-two-ab12')->assertOk()->assertDontSee('SECRET STATEMENT');
});

test('a sample stored elsewhere on the page is not mistaken for text', function () {
    Http::fake(['*' => Http::response(problemPage(['extra' => ['sample_input' => '$61', 'sample_output' => '3']]))]);
    $this->post('/problems/create', ['problem-url' => PROBLEM_URL]);

    expect(Problem::sole()->sampleTests())->toBe([]);
});

test('only HackerEarth problem links are fetched', function (string $url) {
    Http::fake();
    $this->post('/problems/create', ['problem-url' => $url])->assertSessionHasErrors('problem-url');

    Http::assertNothingSent();
    expect(HackerEarthImporter::handle($url))->toBeNull();
})->with([
    'http://127.0.0.1/problem/algorithm/x/',
    'http://www.hackerearth.com/problem/algorithm/x/',
    'https://www.hackerearth.com.evil.test/problem/algorithm/x/',
    'https://evil.test/?https://www.hackerearth.com/problem/algorithm/x/',
    'https://www.hackerearth.com@evil.test/problem/algorithm/x/',
    'https://www.hackerearth.com/practice/',
    'https://www.hackerearth.com/problem/multiple-choice/x/',
]);

test('a failed import returns a form error and stores nothing', function (Closure $failure) {
    Http::fake(['*' => $failure]);

    $this->from('/problems/create')->post('/problems/create', ['problem-url' => PROBLEM_URL])
        ->assertRedirect('/problems/create')->assertSessionHasErrors('problem-url');
    expect(Problem::count())->toBe(0);
})->with([
    'not found' => [fn () => Http::response('gone', 404)],
    'page without data' => [fn () => Http::response('<html></html>')],
    'unreachable' => [fn () => throw new ConnectionException('refused')],
]);

test('importing the same problem twice returns a form error', function () {
    Http::fake();
    Problem::factory()->create(['problem_handle' => 'add-two-ab12']);

    $this->post('/problems/create', ['problem-url' => PROBLEM_URL])->assertSessionHasErrors('problem-url');
    Http::assertNothingSent();
});
