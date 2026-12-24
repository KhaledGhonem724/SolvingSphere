<?php

namespace App\Services\Sources;

use PDO;
use RuntimeException;

/**
 * The texts of Codeforces problems up to February 2025, from the open archive open-r1/codeforces (CC BY 4.0).
 * Codeforces opens its pages only for people, so its problems come from here without asking it.
 * They are in a file of their own, which docs/codeforces-archive.md tells how to make. Without it there is no archive.
 */
class CodeforcesArchive
{
    /** Between numbers they write thin spaces, or none. */
    private const GAP = '[ \x{2009}\x{a0}]*';

    /** @return list<string> The problems that are in it, such as 4A */
    public function codes(): array
    {
        return $this->open()?->query('SELECT code FROM problems')->fetchAll(PDO::FETCH_COLUMN) ?? [];
    }

    /**
     * The problem of a link, before it is made safe. Null when it is not in the archive.
     * "archive" says how it was written: with "formulas", or "plain", where x² became x2.
     */
    public function problem(string $link): ?array
    {
        if (! preg_match('~/(\d+)/(?:problem/)?(\w+)/?$~D', $link, $match) || ! $query = $this->open()?->prepare('SELECT data FROM problems WHERE code = ?')) {
            return null;
        }
        $query->execute([strtoupper($match[1].$match[2])]);
        $data = $query->fetchColumn();

        return $data === false ? null : $this->page(json_decode($data, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * Fills the file again from the lines of JSON that were downloaded.
     *
     * @return array{int, int} How many problems were kept, and how many have no complete text
     */
    public function import(string $file): array
    {
        $lines = fopen($file, 'r') ?: throw new RuntimeException("{$file} cannot be read.");
        $db = $this->connect();
        $db->exec('CREATE TABLE IF NOT EXISTS problems (code TEXT PRIMARY KEY, data TEXT NOT NULL)');
        $db->beginTransaction();
        $db->exec('DELETE FROM problems');
        $insert = $db->prepare('INSERT OR IGNORE INTO problems VALUES (?, ?)');
        $kept = $left = 0;

        while (($line = fgets($lines)) !== false) {
            $row = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            try {
                $this->page($row);
            } catch (RuntimeException) {
                $left++;

                continue;
            }
            // The same problem can be in two contests
            foreach ([$row['id'], ...($row['aliases'] ?? [])] as $id) {
                if (preg_match('~^\d+/\w{1,4}$~D', $id)) {
                    $insert->execute([str_replace('/', '', $id), $line]);
                }
            }
            $kept++;
        }
        fclose($lines);
        $kept ? $db->commit() : $db->rollBack();

        return [$kept, $left];
    }

    private function open(): ?PDO
    {
        return is_file((string) config('services.codeforces.archive')) ? $this->connect() : null;
    }

    private function connect(): PDO
    {
        return new PDO('sqlite:'.config('services.codeforces.archive'));
    }

    /** The same parts that StatementReader finds on a page of Codeforces. */
    private function page(array $row): array
    {
        $text = fn (string $field) => trim($row[$field] ?? '');
        if ($text('description') === '') {
            throw new RuntimeException('It has no text, only pictures.');
        }
        $plain = ! str_contains(implode('', array_filter($row, is_string(...))), '$$$');
        $html = fn (string $field) => $this->html($plain ? $this->powers($text($field)) : $text($field));

        $statement = $html('description');
        foreach (['Input' => 'input_format', 'Output' => 'output_format', 'Interaction' => 'interaction_format'] as $heading => $field) {
            $statement .= $text($field) === '' ? '' : "<h3>{$heading}</h3>".$html($field);
        }
        if (($row['input_mode'] ?? '') === 'file') {
            $statement .= '<p>Read the input from the file <code>input.txt</code>, and write the output to the file <code>output.txt</code>.</p>';
        }

        $samples = array_map(fn ($sample) => array_map(fn ($side) => trim($sample[$side] ?? '', "\n")."\n", ['input' => 'input', 'output' => 'output']), $row['examples'] ?? []);
        $complete = ! in_array('', array_map(fn ($sample) => trim($sample['output']), $samples), true);
        // The judge answers back in these, which ours cannot do, so their samples are only shown
        $talks = $text('interaction_format') !== '' || ! $complete;
        $box = fn (string $name, string $text) => trim($text) === '' ? '' : "<p><b>{$name}</b></p><pre>".e($text).'</pre>';
        $shown = $talks ? implode('', array_map(fn ($sample) => $box('Input', $sample['input']).$box('Output', $sample['output']), $samples)) : '';

        return [
            'title' => $row['title'],
            'statement' => $statement,
            'notes' => $shown.$html('note'),
            'testcases' => $talks ? [] : $samples,
            'timelimit' => isset($row['time_limit']) ? "{$row['time_limit']} Sec" : '',
            'memorylimit' => isset($row['memory_limit']) ? "{$row['memory_limit']} MB" : '',
            'archive' => $plain ? 'plain' : 'formulas',
        ];
    }

    /**
     * Before 2018 powers were raised only by their style, which the archive lost: "n ≤ 105" was 10⁵, not 105.
     * The powers of ten can be known by what is around them. The page warns about the rest.
     */
    private function powers(string $text): string
    {
        $gap = self::GAP;
        $raise = fn (string $digits) => strtr($digits, ['-' => '⁻', '0' => '⁰', '1' => '¹', '2' => '²', '3' => '³', '4' => '⁴', '5' => '⁵', '6' => '⁶', '7' => '⁷', '8' => '⁸', '9' => '⁹']);

        return preg_replace_callback_array([
            "~((?:[≤<≥>·×*]|\\bexceeds?\\b){$gap}-?{$gap}10)(1[0-8]|[2-9])(?!\\d|\\.\\d)~u" => fn ($match) => $match[1].$raise($match[2]),
            "~(-{$gap}10)(1[0-8]|[2-9])(?={$gap}[≤<])~u" => fn ($match) => $match[1].$raise($match[2]),
            "~(?<!\\d)(10)(9)(?={$gap}\\+{$gap}[79]\\b)~u" => fn ($match) => $match[1].$raise($match[2]),
            "~(\\b(?:exceeds?|errors?|errors? of|than|precision of|accuracy of|within){$gap}10){$gap}[-–−]{$gap}(\\d{1,2})\\b~u" => fn ($match) => $match[1].$raise("-{$match[2]}"),
        ], $text);
    }

    /** Their text has paragraphs, lists and formulas between dollars. Everything else is only text. */
    private function html(string $text): string
    {
        [$text, $formulas] = $this->formulas($text);
        $html = '';
        $list = null;
        $number = 0;
        foreach (preg_split('~\n\s*\n|\n(?=- |\d+\. )~', trim($text), flags: PREG_SPLIT_NO_EMPTY) as $block) {
            preg_match('~^(?:-|(\d+)\.) +~', $block, $mark);
            $tag = match (true) {
                $mark === [] => null,
                ! isset($mark[1]) => 'ul',
                // A list of ours always counts from 1
                (int) $mark[1] === ($list === 'ol' ? $number : 0) + 1 => 'ol',
                default => null,
            };
            if ($tag !== $list) {
                $html .= ($list ? "</{$list}>" : '').($tag ? "<{$tag}>" : '');
                $number = 0;
            }
            $list = $tag;
            $number++;
            $line = e($tag ? substr($block, strlen($mark[0])) : trim($block));
            // The items of a list inside a list have only spaces between them
            $line = preg_replace('~(?<=[.:;,?!)\x03]) {3,}(?=\S)~', '<br>', nl2br($line, false));
            $line = preg_replace_callback('~https?://(?:\([^\s()]*\)|(?!&(?:lt|gt|quot);)[^\s()<>])+~', function ($match) {
                $link = rtrim($match[0], '.,;:');

                return "<a href=\"{$link}\">{$link}</a>".substr($match[0], strlen($link));
            }, $line);
            $html .= $tag ? "<li>{$line}</li>" : "<p>{$line}</p>";
        }

        return strtr($html.($list ? "</{$list}>" : ''), $formulas);
    }

    /**
     * Takes the formulas out of a text, so that nothing else changes them. They are between $$$ or $$, and those
     * on a line of their own between $$$$$$. Two that touch each other share one row of dollars.
     *
     * @return array{string, array<string, string>}
     */
    private function formulas(string $text): array
    {
        $left = '';
        $formulas = [];
        $open = 0;
        $tex = '';
        foreach (preg_split('~(\$+)~', str_replace(["\x02", "\x03"], '', $text), flags: PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            $dollars = $i % 2 ? strlen($part) : 0;
            $inside = $open ? preg_replace('~\\\\[{}]~', '', $tex) : '';
            if ($open && $dollars === $open && substr_count($inside, '{') > substr_count($inside, '}')) {
                // A formula in the words of another, such as \text{add $x$}
                $tex .= '$';
            } elseif ($open && $dollars >= $open) {
                $formulas["\x02".count($formulas)."\x03"] = [$tex, $open];
                $left .= array_key_last($formulas);
                $open = $dollars - $open;
                $tex = '';
            } elseif ($open) {
                $tex .= $part;
            } elseif ($dollars > 1) {
                $open = $dollars;
            } else {
                $left .= $part;
            }
            if (! in_array($open, [0, 2, 3, 6], true)) {
                throw new RuntimeException('A formula is missing.');
            }
        }
        if ($open) {
            throw new RuntimeException('A formula has no end.');
        }

        // One that is a paragraph of its own is drawn large
        $alone = fn (string $name) => preg_match("~(?:^|\n)\s*{$name}\s*(?:\n|$)~D", $left) === 1;

        return [$left, array_combine(array_keys($formulas), array_map(
            fn ($name, $formula) => e($formula[1] === 6 || $alone($name) ? "\\[{$formula[0]}\\]" : "\\({$formula[0]}\\)"),
            array_keys($formulas), $formulas,
        ))];
    }
}
