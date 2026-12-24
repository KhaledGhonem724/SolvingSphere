<?php

use App\Models\Problem;
use App\Support\HtmlSanitizer;

test('unsafe markup is removed', function (string $html) {
    $clean = strtolower((new HtmlSanitizer)->clean($html));

    expect($clean)->not->toMatch('/<(script|style|svg|math|iframe|object|form|input|template|noscript)/')
        ->not->toMatch('/<[^>]*\son\w+\s*=/')
        ->not->toMatch('/(href|src)="(?!https?:)/')
        ->not->toContain('style=');
})->with([
    '<script>alert(1)</script>',
    '<img src=x onerror=alert(1)>',
    '<img src="data:text/html,x" onload="alert(1)">',
    '<a href="javascript:alert(1)">x</a>',
    "<a href=\"java\tscript:alert(1)\">x</a>",
    '<a href="//evil.test">x</a>',
    '<svg><style><img src=x onerror=alert(1)></style></svg>',
    '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)>',
    '<noscript><p title="</noscript><img src=x onerror=alert(1)>">',
    '<iframe src="https://evil.test"></iframe>',
    '<p style="position:fixed" onclick="alert(1)">x</p>',
    '&lt;img src=x onerror=alert(1)&gt;<b',
]);

test('problem formatting, math and unicode survive', function () {
    $html = '<h2>Input</h2><p>If $a &lt; b$ then <b>مرحبا</b><br>x<sub>1</sub></p><pre>1 2'."\n".'3</pre>'
        .'<ul><li>one</li></ul><table><tr><td colspan="2">c</td></tr></table><img src="https://cdn.test/a.png?x=1&amp;y=2" alt="fig">';

    expect((new HtmlSanitizer)->clean($html))->toBe($html);
});

test('plain text comparisons are kept', function () {
    expect((new HtmlSanitizer)->clean('1 <= N <= 10 and a & b'))->toBe('1 &lt;= N &lt;= 10 and a &amp; b')
        ->and((new HtmlSanitizer)->clean(null))->toBe('');
});

test('the problem page sends sanitized html', function () {
    Problem::factory()->create([
        'website' => 'Codeforces', 'problem_handle' => 'p-1', 'statement' => '<p>ok</p><script>alert(1)</script>', 'notes' => '<img src=x onerror=alert(1)>',
    ]);

    $problem = $this->get('/problems/p-1')->assertOk()->viewData('page')['props']['problem'];

    expect($problem['statement'])->toBe('<p>ok</p>')->and($problem['notes'])->not->toContain('onerror');
});
