<?php

use App\Models\ExternalProblem;
use App\Models\Problem;
use App\Models\Role;
use App\Models\User;
use App\Services\Sources\CodeforcesArchive;
use App\Services\Sources\StatementReader;
use Database\Seeders\RoleAndAuthoritySeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->folder = sys_get_temp_dir().'/archive-'.Str::random(12);
    mkdir($this->folder);
    config(['services.codeforces.archive' => "{$this->folder}/texts.sqlite"]);
    $this->actingAs($this->user = User::factory()->create());
});

afterEach(function () {
    array_map(unlink(...), glob("{$this->folder}/*"));
    rmdir($this->folder);
});

/** A problem as it is in the archive. */
function archived(string $id, array $values = []): array
{
    return $values + [
        'id' => $id, 'aliases' => null, 'title' => 'Add two', 'time_limit' => 1.5, 'memory_limit' => 256.0, 'input_mode' => 'stdio',
        'description' => 'Add $$$a$$$ and $$$b$$$.', 'input_format' => 'Two numbers.', 'output_format' => 'Their sum.', 'interaction_format' => null,
        'note' => null, 'examples' => [['input' => '1 2', 'output' => '3']],
    ];
}

function importArchive(array ...$rows)
{
    $file = test()->folder.'/rows.jsonl';
    file_put_contents($file, implode("\n", array_map(json_encode(...), $rows))."\n");

    return test()->artisan('app:import-codeforces', ['file' => $file]);
}

/** The text of a problem with this description. */
function textOf(string $description, array $values = []): string
{
    importArchive(archived('4/A', ['description' => $description, 'input_format' => null, 'output_format' => null] + $values))->run();

    return app(StatementReader::class)->read('Codeforces', 'https://codeforces.com/problemset/problem/4/A')['statement'];
}

test('a problem of the archive comes whole, and its site is not asked', function () {
    importArchive(archived('4/A', ['aliases' => ['5/C'], 'note' => 'It is $$$1 + 2$$$.']))->expectsOutputToContain('1 problems')->assertSuccessful();
    ExternalProblem::create(['website' => 'Codeforces', 'code' => '4A', 'title' => 'Add two', 'link' => 'https://codeforces.com/problemset/problem/4/A', 'rating' => 800]);

    $this->post('/problems/create', ['problem-url' => 'https://codeforces.com/contest/4/problem/a?locale=en'])->assertSessionHas('success', 'Problem added.');

    $problem = Problem::sole();
    expect($problem->statement)->toBe('<p>Add \(a\) and \(b\).</p><h3>Input</h3><p>Two numbers.</p><h3>Output</h3><p>Their sum.</p>')
        ->and($problem->notes)->toBe('<p>It is \(1 + 2\).</p>')
        ->and($problem->sampleTests())->toBe([['input' => "1 2\n", 'output' => "3\n"]])
        ->and([$problem->timelimit, $problem->memorylimit])->toBe(['1.5 Sec', '256 MB'])
        ->and(app(CodeforcesArchive::class)->codes())->toEqualCanonicalizing(['4A', '5C']);
    $this->get("/problems/{$problem->problem_handle}")->assertInertia(fn (Page $page) => $page->where('archive', 'formulas')->where('fromBrowser', false)->where('broughtBy', null)->missing('problem.judge'));
    Http::assertNothingSent();
});

test('a problem that was added without its text gets it from the archive', function () {
    Http::fake(['codeforces.com/*' => Http::response('', 403)]);
    $this->post('/problems/create', ['problem-url' => 'https://codeforces.com/problemset/problem/4/A']);
    $external = ExternalProblem::create(['website' => 'Codeforces', 'code' => '4A', 'title' => 'Add two', 'link' => 'https://codeforces.com/problemset/problem/4/A']);
    $this->post("/sources/{$external->id}/add")->assertSessionHas('success', 'Problem added. The steps below bring its text.');

    importArchive(archived('4/A'))->run();
    $this->artisan('app:fetch-statements')->expectsOutputToContain('1 of 1 problems now have their text here.');
    expect(Problem::sole())->statement->toContain('Add')->judge->toBe(['archive' => 'formulas']);
});

test('the list starts with the problems whose text is here', function () {
    $add = fn (string $code, int $rating, ?Problem $problem = null) => ExternalProblem::create([
        'website' => 'Codeforces', 'code' => $code, 'title' => $code, 'link' => "https://codeforces.com/problemset/problem/{$code}", 'rating' => $rating, 'problem_id' => $problem?->id,
    ]);
    $add('9A', 800);
    $add('9B', 900, Problem::factory()->create(['website' => 'Codeforces', 'statement' => '']));
    $add('9C', 1000, Problem::factory()->create(['website' => 'Codeforces', 'statement' => '<p>Brought</p>']));
    $add('4A', 1200);

    $order = fn () => collect($this->get('/sources')->assertOk()->viewData('page')['props']['problems']['data'])->pluck('ready', 'code')->all();
    expect($order())->toBe(['9C' => true, '9A' => false, '9B' => false, '4A' => false]);

    importArchive(archived('4/A'))->run();
    expect($order())->toBe(['9C' => true, '4A' => true, '9A' => false, '9B' => false]);
    expect($this->get('/sources?title=4A')->viewData('page')['props']['problems']['total'])->toBe(1);

    ExternalProblem::create(['website' => 'AtCoder', 'code' => 'abc138_a', 'title' => 'Red or Not', 'link' => 'https://atcoder.jp/contests/abc138/tasks/abc138_a']);
    $this->get('/sources?website=AtCoder')->assertInertia(fn (Page $page) => $page->where('problems.data.0.ready', true));
});

test('paragraphs, lists and formulas keep their form, and the rest is only text', function (string $text, string $html) {
    expect(textOf($text))->toBe($html);
})->with([
    'paragraphs and lines' => ["One.\n\nTwo\nlines.", "<p>One.</p><p>Two<br>\nlines.</p>"],
    'lists' => ["Do:\n\n- a;\n- b.\n\n1. x\n2. y\n\nEnd.", '<p>Do:</p><ul><li>a;</li><li>b.</li></ul><ol><li>x</li><li>y</li></ol><p>End.</p>'],
    'a list with blank lines' => ["1. x\n\n2. y", '<ol><li>x</li><li>y</li></ol>'],
    'a number that starts no list' => ["2. x\n\nEnd.", '<p>2. x</p><p>End.</p>'],
    'HTML is shown, not used' => ['<b>x</b> & <script>alert(1)</script>', '<p>&lt;b&gt;x&lt;/b&gt; &amp; &lt;script&gt;alert(1)&lt;/script&gt;</p>'],
    'a large formula' => ['So $$$$$$x < 1$$$$$$ holds.', '<p>So \[x &lt; 1\] holds.</p>'],
    'formulas that touch' => ['$$$a$$$$$$b$$$', '<p>\(a\)\(b\)</p>'],
    'a formula of an old problem' => ["Find $$\\sum_{i} a_i$$ of\n\n$$\\frac{1}{2}$$\n\nthem.", '<p>Find \(\sum_{i} a_i\) of</p><p>\[\frac{1}{2}\]</p><p>them.</p>'],
    'a formula with lines' => ["A $$$\\begin{cases}\n\n- x\n\\end{cases}$$$ b", "<p>A \\(\\begin{cases}\n\n- x\n\\end{cases}\\) b</p>"],
    'a formula inside another' => ['$$$\text{add $$$x$$$ to \{}$$$', '<p>\[\text{add $x$ to \{}\]</p>'],
    'one dollar' => ['It costs $5 or $6.', '<p>It costs $5 or $6.</p>'],
    'links' => ['See https://en.wikipedia.org/wiki/King_(chess). <http://a.test/?b=1&c>', '<p>See <a href="https://en.wikipedia.org/wiki/King_(chess)">https://en.wikipedia.org/wiki/King_(chess)</a>. &lt;<a href="http://a.test/?b=1&amp;c">http://a.test/?b=1&amp;c</a>&gt;</p>'],
    'a link that does something' => ['javascript:alert(1)', '<p>javascript:alert(1)</p>'],
]);

test('powers of ten of old problems are put back only where they are certain', function (string $text, string $right) {
    expect(textOf($text))->toBe('<p>'.e($right, false).'</p>');
})->with([
    ['(1 ≤ n ≤ 105, 1 ≤ k ≤ 1018)', '(1 ≤ n ≤ 10⁵, 1 ≤ k ≤ 10¹⁸)'],
    ["( -\u{2009}109 ≤ x < 2·109).", "( -\u{2009}10⁹ ≤ x < 2·10⁹)."],
    ['modulo 1000000007 (109 + 7)', 'modulo 1000000007 (10⁹ + 7)'],
    ["does not exceed 10\u{2009}-\u{2009}6.", 'does not exceed 10⁻⁶.'],
    ['It has 105 rooms, 10 - 6 = 4, n ≤ 100, n ≤ 1024, x ≤ 10.5', 'It has 105 rooms, 10 - 6 = 4, n ≤ 100, n ≤ 1024, x ≤ 10.5'],
    // This one has its powers
    ['$$$n$$$ ≤ 105', '\(n\) ≤ 105'],
]);

test('the page warns about a problem that was written without formulas', function () {
    importArchive(archived('4/A', ['description' => 'Print 2n.']))->run();
    ExternalProblem::create(['website' => 'Codeforces', 'code' => '4A', 'title' => 'Add two', 'link' => 'https://codeforces.com/problemset/problem/4/A']);
    $this->post('/problems/create', ['problem-url' => 'https://codeforces.com/problemset/problem/4/A']);

    $this->get('/problems/codeforces-4a')->assertInertia(fn (Page $page) => $page->where('archive', 'plain'));
});

test('a problem that is not complete is left out', function (array $values) {
    importArchive(archived('4/A', $values), archived('4/B'))->expectsOutputToContain('1 were left out')->assertSuccessful();
    expect(app(CodeforcesArchive::class)->codes())->toBe(['4B']);
})->with([
    'only a picture' => [['description' => null]],
    'a formula is missing' => [['description' => 'Print $$$$ now.']],
    'a formula without an end' => [['note' => 'Print $$$a now.']],
]);

test('samples of a problem that talks with its judge are only shown', function () {
    importArchive(
        archived('4/A', ['interaction_format' => 'Ask it.']),
        archived('4/B', ['input_mode' => 'file']),
        archived('4/C', ['examples' => [['input' => '1 2', 'output' => '']]]),
    )->run();
    $read = fn (string $index) => app(StatementReader::class)->read('Codeforces', "https://codeforces.com/problemset/problem/4/{$index}");

    expect($read('A'))->testcases->toBe('[]')->notes->toContain("<pre>1 2\n</pre>")->statement->toContain('<h3>Interaction</h3><p>Ask it.</p>')
        ->and($read('B'))->statement->toContain('<code>input.txt</code>')
        ->and($read('C'))->testcases->toBe('[]')->notes->toBe("<p><b>Input</b></p><pre>1 2\n</pre>");
});

test('a file with nothing in it keeps the old archive', function () {
    importArchive(archived('4/A'))->run();
    importArchive(archived('4/B', ['description' => '']))->assertFailed();
    expect(app(CodeforcesArchive::class)->codes())->toBe(['4A']);
});

test('staff can put the page from their browser in the place of an archived text', function () {
    importArchive(archived('4/A'))->run();
    $page = '<div class="problem-statement"><div class="header"><div class="title">A. Add two</div></div><div><p>With a picture</p></div></div>';
    $bring = fn () => $this->post('/sources/browser', ['url' => 'https://codeforces.com/problemset/problem/4/A', 'html' => $page, 'title' => 'Problem - 4A - Codeforces']);
    ExternalProblem::create(['website' => 'Codeforces', 'code' => '4A', 'title' => 'Add two', 'link' => 'https://codeforces.com/problemset/problem/4/A']);
    $this->post('/problems/create', ['problem-url' => 'https://codeforces.com/problemset/problem/4/A']);

    $bring()->assertRedirect('/problems/codeforces-4a');
    expect(Problem::sole()->statement)->not->toContain('picture');

    $this->seed(RoleAndAuthoritySeeder::class);
    $staff = User::factory()->create(['role_id' => Role::firstWhere('name', 'Super Admin')->id]);
    $this->actingAs($staff);
    $bring();
    expect(Problem::sole())->statement->toContain('With a picture')->judge->toBe(['brought_by' => $staff->user_handle]);
});
