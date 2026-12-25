<?php

use App\Models\ExternalProblem;
use App\Models\Problem;
use App\Models\User;
use App\Services\Sources\ProblemCatalog;
use App\Services\Sources\StatementReader;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

// The texts here are ours, in the shape of each site's pages

beforeEach(function () {
    Sleep::fake();
    $this->actingAs(User::factory()->create());
});

function readPage(string $website, string $html): array
{
    Http::fake(['*' => Http::response($html)]);
    $problem = app(StatementReader::class)->read($website, 'https://example.test/problem');

    return ['testcases' => json_decode($problem['testcases'], true)] + $problem;
}

function codeforcesPage(string $extra = '', string $samples = '<div class="input"><div class="title">Input</div><pre>1 2<br>3</pre></div><div class="output"><div class="title">Output</div><pre>  6<br /></pre></div>'): string
{
    return '<html><body><div class="problem-statement"><div class="header"><div class="title">B2. Boxes of toys</div>'
        .'<div class="time-limit"><div class="property-title">time limit per test</div>1.5 seconds</div>'
        .'<div class="memory-limit"><div class="property-title">memory limit per test</div>512 megabytes</div></div>'
        .'<div><p>Sum $$$a_1 &lt; b$$$ and <span class="tex-font-style-tt">x</span> 10<sup class="upper-index">9</sup>.</p><p>$$$$$$\sum_i a_i$$$$$$</p><img src="/images/a.png"><script>alert(1)</script></div>'
        .'<div class="input-specification"><div class="section-title">Input</div><p>Three numbers.</p></div>'
        .$extra.'<div class="sample-tests"><div class="section-title">Example</div><div class="sample-test">'.$samples.'</div></div>'
        .'<div class="note"><div class="section-title">Note</div><p>Easy sum.</p></div></div></body></html>';
}

test('a Codeforces problem comes with its text, formulas, samples and limits', function () {
    expect(readPage('Codeforces', codeforcesPage()))
        ->title->toBe('Boxes of toys')
        ->timelimit->toBe('1.5 Sec')
        ->memorylimit->toBe('512 MB')
        ->testcases->toBe([['input' => "1 2\n3\n", 'output' => "  6\n"]])
        ->notes->toBe('<div><p>Easy sum.</p></div>')
        ->statement->toContain('\(a_1 &lt; b\)', '<code>x</code>', '10<sup>9</sup>', '\[\sum_i a_i\]', '<h3>Input</h3>', 'https://codeforces.com/images/a.png')
        ->statement->not->toContain('$$$', 'alert', 'Boxes of toys', '<pre>');
});

test('sample lines that are in elements of their own stay lines', function () {
    $lines = fn (string ...$lines) => implode('', array_map(fn ($line) => "<div class=\"test-example-line test-example-line-odd\">{$line}</div>", $lines));

    expect(readPage('Codeforces', codeforcesPage(samples: "<div class=\"input\"><pre>{$lines('2', '1 2')}</pre></div><div class=\"output\"><pre>YES\nNO\n</pre></div>"))['testcases'])
        ->toBe([['input' => "2\n1 2\n", 'output' => "YES\nNO\n"]]);
});

test('a problem that talks with its judge is shown but not judged here', function () {
    $problem = readPage('Codeforces', codeforcesPage('<div><div class="section-title">Interaction</div><p>Ask.</p></div>'));

    expect($problem['testcases'])->toBe([])->and($problem['notes'])->toContain('1 2<br>3', 'Easy sum.');
});

test('an AtCoder problem is read in English when it has it', function () {
    $task = fn (string $lang, string $in, string $out, string $text) => "<span class=\"lang-{$lang}\"><div class=\"part\"><section><h3>T</h3><p>{$text} <var>1 \\leq N</var></p></section></div>"
        ."<div class=\"part\"><section><h3>{$in} 1</h3><pre>3 4\r\n</pre></section></div><div class=\"part\"><section><h3>{$out} 1</h3><pre>7\r\n</pre><p>Three and four.</p></section></div></span>";
    $page = fn (string $tasks) => '<html><body><span class="h2">A - Two numbers <a href="/e">Editorial</a></span><p>Time Limit: 2 sec / Memory Limit: 1024 MiB</p><div id="task-statement"><span class="lang">'.$tasks.'</span></div></body></html>';
    $japanese = $task('ja', '入力例', '出力例', '足し算');

    expect(readPage('AtCoder', $page($japanese.$task('en', 'Sample Input', 'Sample Output', 'Add them.'))))
        ->title->toBe('Two numbers')
        ->timelimit->toBe('2 Sec')
        ->memorylimit->toBe('1024 MB')
        ->testcases->toBe([['input' => "3 4\n", 'output' => "7\n"]])
        ->statement->toContain('Add them. \(1 \leq N\)')->statement->not->toContain('足し算', 'Sample', '<pre>')
        ->notes->toContain('<h3>Sample Output 1</h3>', 'Three and four.');

    Http::swap(new Factory);
    expect(readPage('AtCoder', $page($japanese)))->statement->toContain('足し算')->testcases->toHaveCount(1);
});

function hackerrankPage(array $extra): string
{
    $detail = $extra + [
        'name' => 'Add', 'kind' => 'code', 'difficulty_name' => 'Advanced', 'track' => ['name' => 'Warmup', 'track_name' => 'Algorithms'],
        'problem_statement' => "Add \$a_1\$ and `\$b`.\n\n- one\n\n    then \$c\$\n\n```\ncost \$5\$\n```\n<img src=\"https://example.test/a.png\" onerror=\"x()\"><script>alert(1)</script>",
        'input_format' => ' ', 'constraints' => '$1 \le a < 5$', 'output_format' => '',
    ];

    return '<html><script type="application/json" id="initialData">'.rawurlencode(json_encode(['community' => ['challenges' => ['challenge' => ['master/add' => ['detail' => $detail]]]]])).'</script></html>';
}

test('a HackerRank problem comes from the data of its page', function () {
    $body = "<div class='challenge_sample_input'><div class='x challenge_sample_input_body'><style>.a{}</style><pre><code>STDIN      Function\n-----      --------\n2          a[] size n = 2\n1 2        a = [1, 2]\n5 6 7 8 9\n</code></pre></div></div>"
        ."<div class='challenge_sample_output'><div class='x challenge_sample_output_body'><pre>3\n</pre></div></div>"
        ."<div class='challenge_explanation'><div class='x challenge_explanation_body'><p>As <svg width=\"2ex\"><path d=\"M0 0\"></path></svg></p></div></div>";

    expect(readPage('HackerRank', hackerrankPage(['body_html' => $body])))
        ->title->toBe('Add')
        ->difficulty->toBe('hard')
        ->tags->toBe(['Algorithms', 'Warmup'])
        ->testcases->toBe([['input' => "2\n1 2\n5 6 7 8 9\n", 'output' => "3\n"]])
        ->statement->toContain('\(a_1\)', '<code>$b</code>', 'then \(c\)', "cost \$5\$\n", '<h3>Constraints</h3>', '\(1 \le a &lt; 5\)')
        ->statement->not->toContain('onerror', 'alert', 'Input Format', 'TEXFORMULA')
        ->notes->toMatch('~^<div><p>As <img src="data:image/svg\+xml;base64,[\w+/=]+"></p></div>$~');
});

test('HackerRank samples that are all in one part are told apart by their headings', function () {
    $sample = fn (int $n) => "<p><strong>Sample Input #{$n}</strong></p><pre>{$n}\n</pre><p>Sample Output #{$n}</p><pre>{$n}{$n}\n</pre><p>Explanation #{$n}</p><p>Twice.</p><pre>a picture</pre>";
    $problem = readPage('HackerRank', hackerrankPage(['body_html' => "<div class='challenge_sample_input'><div class='challenge_sample_input_body'>{$sample(1)}{$sample(2)}</div></div>"]));

    expect($problem['testcases'])->toBe([['input' => "1\n", 'output' => "11\n"], ['input' => "2\n", 'output' => "22\n"]])
        ->and($problem['notes'])->toContain('Explanation #1', 'a picture')->not->toContain('Sample Input');
});

test('a page without a problem is refused', function (string $website, string $html) {
    expect(fn () => readPage($website, $html))->toThrow(RuntimeException::class);
})->with([
    ['Codeforces', '<html><body>Just a moment</body></html>'],
    ['Codeforces', '<div class="problem-statement"><div class="header"><div class="title">A. X</div></div></div>'],
    ['AtCoder', ''],
    ['HackerRank', '<script id="initialData">%7B%7D</script>'],
]);

test('a pasted link brings the whole problem, also when it is newer than our list', function () {
    Http::fake(['codeforces.com/problemset/problem/9999/B2*' => Http::response(codeforcesPage())]);

    $this->post('/problems/create', ['problem-url' => 'https://codeforces.com/contest/9999/problem/B2'])->assertRedirect('/problems/codeforces-9999b2')->assertSessionHas('success');

    expect(Problem::sole())->title->toBe('Boxes of toys')->canBeJudged()->toBeFalse()->link->toBe('https://codeforces.com/problemset/problem/9999/B2')
        ->and(ExternalProblem::sole()->problem_id)->toBe(Problem::sole()->id);
    $this->get('/problems/codeforces-9999b2')->assertInertia(fn ($page) => $page->where('canComplete', false)->where('judgeable', false)->has('samples', 1));
});

test('a problem whose site does not answer is added and completed later', function () {
    $external = ExternalProblem::create(['website' => 'Codeforces', 'code' => '9B', 'title' => 'Ours', 'link' => 'https://codeforces.com/problemset/problem/9/B', 'tags' => ['math']]);
    Http::fakeSequence()->push('busy', 503)->push('busy', 503)->push(codeforcesPage());

    $this->post("/sources/{$external->id}/add")->assertRedirect('/problems/codeforces-9b')
        ->assertSessionHas('success', 'Problem added. The steps below bring its text.')->assertSessionMissing('error');
    $this->get('/problems/codeforces-9b')->assertInertia(fn ($page) => $page->where('canComplete', true));
    $this->post('/problems/codeforces-9b/text')->assertSessionHas('error');
    $this->post('/problems/codeforces-9b/text')->assertSessionHas('success');

    expect(Problem::sole())->title->toBe('Ours')->timelimit->toBe('1.5 Sec')->sampleTests()->toHaveCount(1);
    Http::assertSentCount(3);

    // It has its text now, so nobody asks for it again
    $this->post('/problems/codeforces-9b/text')->assertSessionHas('error');
    $this->post("/sources/{$external->id}/add");
    Http::assertSentCount(3);
});

test('a problem of ours or of LeetCode is never read from another site', function (string $website, bool $can) {
    expect(ProblemCatalog::canComplete(Problem::factory()->make(['website' => $website, 'statement' => ''])))->toBe($can);
})->with([['LeetCode', false], ['SolvingSphere', false], ['HackerRank', true]]);

test('completing a problem keeps the samples that its page no longer has', function () {
    Http::fake(['*' => Http::response(codeforcesPage('<div><div class="section-title">Interaction</div></div>'))]);
    $problem = Problem::factory()->create(['website' => 'Codeforces', 'statement' => '', 'difficulty' => 'hard', 'testcases' => '[{"input":"1","output":"2"}]']);

    expect(app(ProblemCatalog::class)->complete($problem))->toBeTrue()
        ->and($problem->fresh())->sampleTests()->toBe([['input' => '1', 'output' => '2']])->difficulty->toBe('hard')->statement->not->toBe('');
});

test('the command completes the problems that have no text', function () {
    Http::fake(['*' => Http::response(codeforcesPage())]);
    Problem::factory()->create(['website' => 'Codeforces', 'statement' => '', 'link' => 'https://codeforces.com/problemset/problem/9/B']);
    Problem::factory()->create(['website' => 'Codeforces', 'statement' => 'Has it', 'link' => 'https://codeforces.com/problemset/problem/9/C']);

    $this->artisan('app:fetch-statements')->expectsOutputToContain('1 of 1')->assertSuccessful();
    Http::assertSentCount(1);
});
