<?php

namespace App\Services\Sources;

use App\Models\Problem;
use App\Services\HackerEarthImporter;
use App\Support\HtmlSanitizer;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use RuntimeException;

/**
 * Reads a whole problem from its page on another site: the text, the samples and the limits.
 * One page for each problem that somebody adds, never a site from end to end.
 * Formulas are kept as TeX between \( \) or \[ \], and drawn by the browser.
 */
class StatementReader
{
    /**
     * LeetCode is not here: it stops every program that opens its pages. Codeforces often does the same, so most of
     * its problems come from an archive, and the rest are added with their link only. We ask plainly and take no for an answer.
     */
    public const SITES = ['Codeforces', 'AtCoder', 'HackerEarth', 'HackerRank'];

    /** Sites that open for people and stop programs. A user who has the problem open can send what is on their screen. */
    public const FROM_BROWSER = ['Codeforces', 'LeetCode'];

    public function __construct(private SourceApi $api, private HackerEarthImporter $hackerearth, private HtmlSanitizer $sanitizer, private CodeforcesArchive $archive) {}

    /** @return array{title: string, statement: string, notes: ?string, testcases: string, timelimit: string, memorylimit: string, difficulty: ?string, tags: list<string>, archive?: string} */
    public function read(string $website, string $link): array
    {
        if ($website === 'HackerEarth') {
            $page = $this->hackerearth->fetch($link);
            $problem = Arr::except($page['problem'], ['problem_handle', 'link', 'website']) + ['tags' => $page['tags']];
        } elseif ($website !== 'Codeforces' || ! $problem = $this->archive->problem($link)) {
            $html = $this->api->page($website, $link)->throw()->body();
            $problem = match ($website) {
                'Codeforces' => $this->codeforces($html),
                'AtCoder' => $this->atcoder($html),
                'HackerRank' => $this->hackerrank($html),
            };
        }

        return $this->finished($problem);
    }

    /**
     * Reads the parts of a page that a user has open in their browser and sent with the button. They can hold anything.
     *
     * @return array The same as read()
     */
    public function fromBrowser(string $website, string $html, string $title): array
    {
        return $this->finished(match ($website) {
            'Codeforces' => $this->codeforces($this->undrawn($html)),
            'LeetCode' => $this->leetcode($html, $title),
        });
    }

    /** Whatever the page was, only safe HTML leaves this class. */
    private function finished(array $problem): array
    {
        $problem['statement'] = trim($this->sanitizer->clean($problem['statement']));
        $notes = trim($this->sanitizer->clean($problem['notes'] ?? ''));
        $problem['notes'] = trim(strip_tags($notes, '<img>')) === '' ? null : $notes;
        if ($problem['statement'] === '' || trim($problem['title']) === '') {
            throw new RuntimeException('The page has no problem on it.');
        }
        if (is_array($problem['testcases'])) {
            $problem['testcases'] = json_encode($problem['testcases'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        return $problem + ['difficulty' => null, 'tags' => []];
    }

    private function codeforces(string $html): array
    {
        $page = $this->document($html, 'https://codeforces.com');
        $root = $this->find($page, 'problem-statement')[0] ?? throw new RuntimeException('No statement on the page.');

        // Buttons that the page adds to its samples
        foreach ($this->find($page, 'input-output-copier', $root) as $node) {
            $node->parentNode->removeChild($node);
        }
        foreach (['tex-font-style-tt' => 'code', 'tex-font-style-bf' => 'b', 'tex-font-style-it' => 'i', 'tex-font-style-sl' => 'i', 'tex-font-style-underline' => 'u', 'tex-font-style-striked' => 's', 'section-title' => 'h3'] as $class => $tag) {
            foreach ($this->find($page, $class, $root) as $node) {
                $this->rename($node, $tag);
            }
        }

        $line = fn (string $class) => trim(Str::after($this->find($page, $class, $root)[0]?->textContent ?? '', 'per test'));
        $title = trim($this->find($page, 'title', $root)[0]?->textContent ?? '');
        $parts = ['statement' => '', 'notes' => ''];
        $samples = '';
        foreach ($root->childNodes as $part) {
            $class = $part instanceof DOMElement ? $part->getAttribute('class') : 'header';
            if ($class === 'sample-tests') {
                $samples .= $this->html($part);
            } elseif ($class !== 'header') {
                $parts[$class === 'note' ? 'notes' : 'statement'] .= $this->html($part);
            }
        }
        // The page shows its own heading above the notes
        $parts['notes'] = preg_replace('~<h3>[^<]*</h3>~', '', $parts['notes'], 1);

        // The judge answers back in these, which ours cannot do, so their samples are only shown
        $interactive = preg_match('~<h3>\s*Interaction\s*</h3>~i', $parts['statement']) === 1;
        if ($interactive) {
            $parts['notes'] = $samples.$parts['notes'];
        }

        return array_map($this->dollars(...), $parts) + [
            'title' => preg_replace('/^[A-Z]\d*\.\s*/', '', $title),
            'timelimit' => $this->seconds($line('time-limit')),
            'memorylimit' => $this->megabytes($line('memory-limit')),
            'testcases' => $interactive ? [] : $this->samples(
                $page->query(".//div[contains(@class, 'sample-tests')]//div[@class='input']//pre", $root),
                $page->query(".//div[contains(@class, 'sample-tests')]//div[@class='output']//pre", $root),
            ),
        ];
    }

    /** In a browser the formulas are drawn already, and each keeps its TeX in a script next to the drawing. */
    private function undrawn(string $html): string
    {
        return preg_replace_callback('~<script[^>]*\btype="math/tex(;\s*mode=display)?"[^>]*>(.*?)</script>~s', function ($match) {
            $tex = e(trim(preg_replace('~%?\s*(?:<!\[CDATA\[|\]\]>)~', '', $match[2])));

            return ($match[1] ?? '') !== '' ? "\\[{$tex}\\]" : "\\({$tex}\\)";
        }, $html);
    }

    /** Its problems ask for a function, not a program, so the examples stay in the text. */
    private function leetcode(string $html, string $title): array
    {
        $page = $this->document($html, 'https://leetcode.com');
        $root = $page->query("//*[@data-track-load='description_content']")->item(0) ?? throw new RuntimeException('No statement on the page.');
        $level = $page->query("//*[contains(@class, 'text-difficulty-')]")->item(0)?->getAttribute('class') ?? '';

        return [
            'title' => trim(preg_replace('/^\(\d+\)\s*|\s+-\s+LeetCode.*$/i', '', $title)),
            'statement' => $this->html($root),
            'notes' => null,
            'timelimit' => '',
            'memorylimit' => '',
            'testcases' => [],
            'difficulty' => preg_match('/text-difficulty-(easy|medium|hard)/', $level, $match) ? $match[1] : null,
            'tags' => array_slice(array_values(array_unique(array_filter(array_map(
                fn ($link) => mb_substr(trim($link->textContent), 0, 50),
                iterator_to_array($page->query("//a[contains(@href, '/tag/')]"), false),
            )))), 0, 15),
        ];
    }

    /** $$$x$$$ in a line, and twice as many around a formula of its own. */
    private function dollars(string $html): string
    {
        $html = preg_replace_callback('~\${6}(.+?)\${6}~s', fn ($match) => "\\[{$match[1]}\\]", $html);

        return preg_replace_callback('~\${3}(.+?)\${3}~s', fn ($match) => "\\({$match[1]}\\)", $html);
    }

    private function atcoder(string $html): array
    {
        $page = $this->document($html, 'https://atcoder.jp');
        $task = $page->query("//*[@id='task-statement']")->item(0) ?? throw new RuntimeException('No statement on the page.');
        // Old problems are only in Japanese
        $root = $this->find($page, 'lang-en', $task)[0] ?? $this->find($page, 'lang-ja', $task)[0] ?? $task;

        foreach (iterator_to_array($page->query('.//var', $root)) as $formula) {
            $formula->parentNode->replaceChild($page->document->createTextNode("\\({$formula->textContent}\\)"), $formula);
        }

        $pres = ['input' => [], 'output' => []];
        $notes = '';
        foreach (iterator_to_array($page->query('.//h3', $root)) as $heading) {
            if (! preg_match('/^\s*(Sample Input|入力例|Sample Output|出力例)/u', $heading->textContent, $match)) {
                continue;
            }
            $part = $page->query("ancestor::*[self::section or @class='part'][last()]", $heading)->item(0);
            $pre = $page->query($part ? './/pre' : 'following-sibling::pre[1]', $part ?? $heading)->item(0);
            if (! $pre) {
                continue;
            }
            $pres[in_array($match[1], ['Sample Input', '入力例'], true) ? 'input' : 'output'][] = $pre;
            $title = trim($heading->textContent);
            $pre->parentNode->removeChild($pre);
            $heading->parentNode->removeChild($heading);
            if ($part) {
                // What is left explains the sample
                if (trim($part->textContent) !== '' || $page->query('.//img', $part)->length > 0) {
                    $notes .= '<h3>'.e($title).'</h3>'.$this->html($part);
                }
                $part->parentNode->removeChild($part);
            }
        }

        $heading = trim($this->find($page, 'h2')[0]?->firstChild?->textContent ?? '');
        preg_match('/Time Limit:\s*([\d.]+\s*\w+)\s*\/\s*Memory Limit:\s*([\d.]+\s*\w+)/', $html, $limits);

        return [
            'title' => preg_replace('/^\S{1,4}\s*-\s*/u', '', $heading),
            'statement' => $this->html($root),
            'notes' => $notes,
            'timelimit' => $this->seconds($limits[1] ?? ''),
            'memorylimit' => $this->megabytes($limits[2] ?? ''),
            'testcases' => $this->samples($pres['input'], $pres['output']),
        ];
    }

    /** The page carries its data as JSON, with the text in Markdown. */
    private function hackerrank(string $html): array
    {
        $data = preg_match('~<script[^>]*\bid="initialData"[^>]*>(.*?)</script>~s', $html, $match) ? json_decode(rawurldecode(trim($match[1])), true) : null;
        $challenge = Arr::first($data['community']['challenges']['challenge'] ?? [])['detail'] ?? throw new RuntimeException('No statement on the page.');

        $text = $challenge['problem_statement'] ?? '';
        foreach (['Input Format' => 'input_format', 'Constraints' => 'constraints', 'Output Format' => 'output_format'] as $heading => $field) {
            if (trim($challenge[$field] ?? '') !== '') {
                $text .= "\n\n### {$heading}\n\n".trim($challenge[$field], "\r\n");
            }
        }

        $page = $this->document($this->drawings($challenge['body_html'] ?? ''), 'https://www.hackerrank.com');
        $show = fn (string ...$classes) => implode('', array_map(
            fn ($node) => trim($node->textContent) === '' && $node->getElementsByTagName('img')->length === 0 ? '' : $this->html($node),
            array_merge(...array_map(fn ($class) => $this->find($page, $class), $classes)),
        ));
        $notes = $show('challenge_sample_input', 'challenge_sample_output', 'challenge_explanation_body');
        $samples = $challenge['kind'] === 'code' ? $this->takeSamples($page) : [];
        if ($samples !== []) {
            // What is left explains them
            $notes = $show('challenge_sample_input_body', 'challenge_sample_output_body', 'challenge_explanation_body');
        }

        return [
            'title' => trim($challenge['name'] ?? ''),
            'statement' => $this->markdown($text),
            'notes' => $notes,
            'timelimit' => '',
            'memorylimit' => '',
            'testcases' => $samples,
            'difficulty' => match ($challenge['difficulty_name'] ?? null) {
                'Easy' => 'easy',
                'Medium' => 'medium',
                'Hard', 'Advanced', 'Expert' => 'hard',
                default => null,
            },
            'tags' => array_values(array_unique(array_filter([$challenge['track']['track_name'] ?? null, $challenge['track']['name'] ?? null]))),
        ];
    }

    /**
     * Moves the samples out of a HackerRank page. Each has a part of its own, or all are in one part under headings.
     *
     * @return list<array{input: string, output: string}>
     */
    private function takeSamples(DOMXPath $page): array
    {
        $found = ['input' => [], 'output' => []];
        $used = [];
        foreach (array_keys($found) as $kind) {
            foreach ($this->find($page, "challenge_sample_{$kind}_body") as $body) {
                foreach (iterator_to_array($page->query('.//pre', $body)) as $pre) {
                    $heading = null;
                    foreach ($page->query('.//p | .//h1 | .//h2 | .//h3 | .//h4 | .//pre', $body) as $node) {
                        if ($node === $pre) {
                            break;
                        }
                        $heading = preg_match('/^\s*(?:Sample\s+(?:Input|Output)|Explanation)\b/i', $node->textContent) ? $node : $heading;
                    }
                    $is = ! $heading ? $kind : (preg_match('/^\s*Sample\s+(Input|Output)/i', $heading->textContent, $match) ? strtolower($match[1]) : null);
                    // Only the first one under a heading is the sample
                    if ($is && ! ($heading && in_array($heading, $used, true))) {
                        $found[$is][] = $pre;
                        $used[] = $heading;
                    }
                }
            }
        }
        $samples = $this->samples($found['input'], $found['output']);
        foreach (array_filter([...$used, ...$found['input'], ...$found['output']]) as $node) {
            $node->parentNode?->removeChild($node);
        }

        return array_map(fn ($sample) => ['input' => $this->withoutRemarks($sample['input'])] + $sample, $samples);
    }

    /** Some of their inputs have a second column that tells what each line means. */
    private function withoutRemarks(string $input): string
    {
        $input = preg_replace('/^\s*STDIN\s+Function[^\n]*\n[-\s]*\n/i', '', $input, 1, $annotated);

        return $annotated ? preg_replace('/(?: {2,}|\t| (?=[a-z_]\w*(?:\[\])*\s+(?:=|size)))[^\n]*$/im', '', $input) : $input;
    }

    /** Their Markdown has HTML and $formulas$ in it. Code keeps its dollars. The result still has to be cleaned. */
    private function markdown(string $text): string
    {
        $formulas = $written = [];
        $text = preg_replace_callback(
            '~```.*?```|`[^`\n]+`|<pre\b.*?</pre>|\$\$(.+?)\$\$|\$([^$\n]+)\$~s',
            function ($match) use (&$formulas, &$written) {
                if (! isset($match[1])) {
                    return $match[0];
                }
                $name = 'TEXFORMULA'.count($formulas).'X';
                $formulas[$name] = e(isset($match[2]) ? "\\({$match[2]}\\)" : "\\[{$match[1]}\\]");
                $written[$name] = e($match[0]);

                return $name;
            },
            $text,
        );

        $html = (string) (new GithubFlavoredMarkdownConverter(['html_input' => 'allow', 'max_nesting_level' => 20]))->convert(mb_scrub($text));
        // Lines that start with spaces are code only outside a list
        $html = preg_replace_callback('~<pre><code.*?</code></pre>~s', fn ($match) => strtr($match[0], $written), $html);

        return strtr($html, $formulas);
    }

    /** Formulas that come only as drawings become pictures, where nothing can run. */
    private function drawings(string $html): string
    {
        return preg_replace_callback('~<svg\b(.*?)</svg>~s', function ($match) {
            if (! str_contains($match[0], '<path')) {
                return '';
            }
            $svg = str_contains(Str::before($match[1], '>'), ' xmlns=') ? $match[0] : '<svg xmlns="http://www.w3.org/2000/svg"'.$match[1].'</svg>';

            return '<img alt="" src="data:image/svg+xml;base64,'.base64_encode($svg).'">';
        }, $html);
    }

    private function document(string $html, string $site): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.mb_scrub($html).'</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (iterator_to_array((new DOMXPath($document))->query('//style | //script')) as $node) {
            $node->parentNode->removeChild($node);
        }
        foreach (['img' => 'src', 'a' => 'href'] as $tag => $name) {
            foreach ($document->getElementsByTagName($tag) as $node) {
                $link = $node->getAttribute($name);
                if (str_starts_with($link, '/')) {
                    $node->setAttribute($name, (str_starts_with($link, '//') ? 'https:' : $site).$link);
                }
            }
        }

        return new DOMXPath($document);
    }

    /** @return list<DOMElement> */
    private function find(DOMXPath $page, string $class, ?DOMNode $within = null): array
    {
        return iterator_to_array($page->query(".//*[contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')]", $within ?? $page->document), false);
    }

    private function html(DOMNode $node): string
    {
        return $node->ownerDocument->saveHTML($node);
    }

    private function rename(DOMElement $node, string $tag): void
    {
        $new = $node->ownerDocument->createElement($tag);
        while ($node->firstChild) {
            $new->appendChild($node->firstChild);
        }
        $node->parentNode->replaceChild($new, $node);
    }

    /**
     * @param  iterable<DOMNode>  $inputs
     * @param  iterable<DOMNode>  $outputs
     * @return list<array{input: string, output: string}> None when they do not go together
     */
    private function samples(iterable $inputs, iterable $outputs): array
    {
        $texts = fn (iterable $nodes) => array_map($this->lines(...), is_array($nodes) ? $nodes : iterator_to_array($nodes, false));
        [$inputs, $outputs] = [$texts($inputs), $texts($outputs)];

        return count($inputs) === count($outputs) && ! in_array('', array_map('trim', $outputs), true)
            ? array_map(fn ($input, $output) => compact('input', 'output'), $inputs, $outputs)
            : [];
    }

    /** The text of a sample. Some pages put every line in an element of its own instead of ending it. */
    private function lines(DOMNode $node): string
    {
        $text = '';
        $walk = function (DOMNode $node) use (&$walk, &$text) {
            foreach ($node->childNodes as $child) {
                if ($child->nodeName === 'br') {
                    $text .= "\n";
                } elseif ($child instanceof DOMElement) {
                    $walk($child);
                    $text .= $child->nodeName === 'div' && ! str_ends_with($text, "\n") ? "\n" : '';
                } else {
                    $text .= $child->textContent;
                }
            }
        };
        $walk($node);

        return trim(str_replace(["\r\n", "\u{a0}"], ["\n", ' '], $text), "\n")."\n";
    }

    private function seconds(string $text): string
    {
        return preg_match('/([\d.]+)\s*(ms)?/', $text, $match) ? ($match[2] ?? '' ? $match[1] / 1000 : $match[1]).' Sec' : '';
    }

    private function megabytes(string $text): string
    {
        return preg_match('/\d+/', $text, $match) ? (preg_match('/\d\s*G/', $text) ? $match[0] * 1024 : $match[0]).' MB' : '';
    }
}
