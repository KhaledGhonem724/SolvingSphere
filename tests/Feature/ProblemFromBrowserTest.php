<?php

use App\Models\ExternalProblem;
use App\Models\Problem;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'First Person']);
    $this->actingAs($this->user);
});

const CODEFORCES_LINK = 'https://codeforces.com/contest/1872/problem/B?locale=en';
const LEETCODE_LINK = 'https://leetcode.com/problems/add-two/description/?envType=daily';

/** What the button sends: formulas are drawn already, with their TeX next to them. */
function openCodeforcesPage(string $text = 'Add <script type="math/tex" id="MathJax-Element-1">a < b</script>.'): string
{
    return '<div class="problem-statement"><div class="header"><div class="title">B. Add two</div>
        <div class="time-limit"><div class="property-title">time limit per test</div>2 seconds</div><div class="memory-limit"><div class="property-title">memory limit per test</div>256 megabytes</div></div>
        <div><p>'.$text.'</p><script type="math/tex; mode=display">x^2</script><script>alert(1)</script><img src=x onerror=alert(1)></div>
        <div class="sample-tests"><div class="section-title">Example</div><div class="sample-test">
        <div class="input"><div class="title">Input<div title="Copy" class="input-output-copier">Copy</div></div><pre>1 2</pre></div>
        <div class="output"><div class="title">Output<div title="Copy" class="input-output-copier">Copy</div></div><pre>3</pre></div></div></div></div>';
}

function openLeetCodePage(): string
{
    return '<div class="text-difficulty-medium">Medium</div><a href="/tag/array/">Array</a><a href="/tag/math/">Math</a><a href="/tag/array/">Array</a>
        <div data-track-load="description_content"><p>Return <code>a + b</code>.</p><p><strong>Input:</strong> a = 1</p><a href="javascript:alert(1)">x</a></div>';
}

function bring(string $url, string $html, string $title = 'Problem - B - Codeforces')
{
    return test()->from('/sources/browser')->post('/sources/browser', compact('url', 'html', 'title'));
}

test('the page of the button is for users', function () {
    $this->get('/sources/browser')->assertOk()->assertInertia(fn (Page $page) => $page->component('problems/FromBrowser'));
    auth()->logout();
    $this->get('/sources/browser')->assertRedirect('/login');
    $this->post('/sources/browser')->assertRedirect('/login');
});

test('a Codeforces problem comes from the browser with its formulas and samples', function () {
    bring(CODEFORCES_LINK, openCodeforcesPage())->assertRedirect('/problems/codeforces-1872b');

    $problem = Problem::sole();
    expect($problem)->title->toBe('Add two')->website->toBe('Codeforces')->link->toBe('https://codeforces.com/problemset/problem/1872/B')
        ->sampleTests()->toBe([['input' => "1 2\n", 'output' => "3\n"]])
        ->and($problem->statement)->toContain('\(a &lt; b\)', '\[x^2\]')->not->toContain('alert', 'onerror', '<script', 'Copy');
    $this->get('/problems/codeforces-1872b')->assertInertia(fn (Page $page) => $page->where('broughtBy', 'First Person')->where('fromBrowser', false)->missing('problem.judge'));
});

test('a LeetCode problem comes with its level and topics', function () {
    bring(LEETCODE_LINK, openLeetCodePage(), '(3) Add Two - LeetCode')->assertRedirect();

    $problem = Problem::sole();
    expect($problem)->title->toBe('Add Two')->difficulty->toBe('medium')->sampleTests()->toBe([])
        ->and($problem->statement)->toContain('<code>a + b</code>')->not->toContain('javascript:')
        ->and($problem->tags->pluck('name')->sort()->values()->all())->toBe(['Array', 'Math']);
});

test('the text completes a problem that was added with its link only', function () {
    $this->post('/problems/create', ['problem-url' => 'https://leetcode.com/problems/add-two/'])->assertSessionHas('success', 'Problem added. The steps below bring its text.');
    $problem = Problem::sole();
    $this->get("/problems/{$problem->problem_handle}")->assertInertia(fn (Page $page) => $page->where('fromBrowser', true)->where('broughtBy', null));

    bring(LEETCODE_LINK, openLeetCodePage(), 'Add Two (hard name) - LeetCode');
    expect(Problem::sole())->id->toBe($problem->id)->title->toBe('Add Two (hard name)')->statement->toContain('a + b')->and($problem->tags()->count())->toBe(2);
});

test('a text is replaced only by who brought it or by staff', function () {
    bring(CODEFORCES_LINK, openCodeforcesPage('First text'));
    $text = fn () => Problem::sole()->statement;

    $this->actingAs(User::factory()->create());
    bring(CODEFORCES_LINK, openCodeforcesPage('Text of another'))->assertRedirect('/problems/codeforces-1872b');
    expect($text())->toContain('First text');

    $this->actingAs($this->user);
    bring(CODEFORCES_LINK, openCodeforcesPage('Better text'));
    expect($text())->toContain('Better text');

    // What we read ourselves stays
    Problem::sole()->update(['judge' => null]);
    bring(CODEFORCES_LINK, openCodeforcesPage('Bad text'));
    expect($text())->toContain('Better text')->and(Problem::sole()->judge)->toBeNull();
});

test('a page without a problem adds nothing', function (string $url, string $html) {
    bring($url, $html)->assertRedirect('/sources/browser')->assertSessionHasErrors('url');
    expect(Problem::count())->toBe(0)->and(ExternalProblem::count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'nothing on it' => [CODEFORCES_LINK, ''],
    'not loaded yet' => [LEETCODE_LINK, '<a href="/tag/array/">Array</a>'],
    'another page there' => ['https://codeforces.com/profile/someone', openCodeforcesPage()],
    'another site' => ['https://evil.test/contest/1872/problem/B', openCodeforcesPage()],
    'not a link' => ['javascript:alert(1)', openCodeforcesPage()],
]);

test('sites that we can read are read by us, not taken from the browser', function () {
    Http::fake(['*' => Http::response('gone', 500)]);
    bring('https://atcoder.jp/contests/abc138/tasks/abc138_a', '<p>Bad text</p>')->assertSessionHasErrors('url');
    Http::assertSentCount(1);
    expect(Problem::count())->toBe(0);
});
