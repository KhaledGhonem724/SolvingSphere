<?php

namespace App\Services;

use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\Submission;
use Illuminate\Support\Facades\Cache;

/**
 * Finds solutions that look like one another. Names, numbers, texts, spaces and comments do not matter: code becomes a row of
 * signs, and what is compared are the pieces of some signs that two solutions share. It only says where to look: people decide.
 */
class CodeSimilarity
{
    /** How many signs one piece has. */
    private const PIECE = 12;

    /** Solutions with fewer pieces are too short: everybody writes them the same way. */
    private const LEAST = 25;

    /** From which share on a pair is shown. */
    public const SHOWN = 0.6;

    /** How many pairs are shown. */
    private const MOST = 100;

    private const WORDS = '/^(abstract|and|as|auto|begin|bool|boolean|break|by|byte|case|catch|char|class|const|continue|def|default|del|delete|do|double|elif|else|enum|except|extends|false|final|finally|float|for|foreach|from|func|function|go|goto|group|having|if|implements|import|in|int|integer|interface|is|join|lambda|left|let|limit|list|long|map|namespace|new|nil|none|not|null|on|or|order|package|pass|private|protected|public|raise|range|return|select|set|short|signed|sizeof|static|str|string|struct|super|switch|template|this|throw|true|try|typedef|typename|union|unsigned|using|var|vector|virtual|void|where|while|with|yield)$/i';

    public function __construct(private ContestBoard $board) {}

    /**
     * The pairs of a contest, the most alike first: accepted solutions of different sides for one problem.
     *
     * @return list<array{problem: int, score: int, same: bool, solutions: list<array{id: int, name: string, community: ?string, by: string, minutes: int, language: string}>}>
     */
    public function pairs(GroupEvent $event): array
    {
        $state = $event->solutions()->where('status', 'done')->toBase()->selectRaw('count(*) as sent, max(id) as last')->first();

        return Cache::remember("similar:{$event->id}:{$state->sent}:{$state->last}:{$event->updated_at?->timestamp}", 3600, fn () => $this->find($event));
    }

    /** @return list<array> */
    private function find(GroupEvent $event): array
    {
        $side = [];
        foreach ($this->board->sides($event) as $row) {
            $side += array_fill_keys($row['handles'], $row);
        }
        $problems = $event->problems->reject->isQuiz();

        $pairs = [];
        foreach ($problems as $problem) {
            $accepted = $event->solutions()->where('problem_id', $problem->id)->where('status', 'done')->where('result', 'succeeded')
                ->whereIn('owner_id', array_map('strval', array_keys($side)))->with('owner:user_handle,name')->orderBy('id')->get()
                // The first one of each side
                ->unique(fn (Submission $one) => $side[$one->owner_id]['key'])->keyBy('id');
            foreach ($accepted->groupBy(fn (Submission $one) => self::family($one->language), preserveKeys: true) as $solutions) {
                foreach ($this->compare($solutions->map->code->all(), $problem->details['starter'] ?? '', $solutions->first()->language) as [$a, $b, $score]) {
                    $pairs[] = [
                        'problem' => $event->problems->search(fn (Problem $one) => $one->id === $problem->id),
                        'score' => (int) round(100 * $score),
                        // Not even the names are different
                        'same' => self::text($solutions[$a]->code) === self::text($solutions[$b]->code),
                        'solutions' => array_map(fn (int $id) => $this->describe($event, $solutions[$id], $side[$solutions[$id]->owner_id]), [$a, $b]),
                    ];
                }
            }
        }
        usort($pairs, fn ($x, $y) => [$y['same'], $y['score']] <=> [$x['same'], $x['score']]);

        return array_slice($pairs, 0, self::MOST);
    }

    /**
     * @param  array<int, string>  $codes
     * @return list<array{int, int, float}> two keys and the share of the shorter code that is in the other one
     */
    public function compare(array $codes, string $starter, string $language): array
    {
        $given = self::pieces($starter, $language);
        $pieces = array_map(fn (string $code) => array_diff_key(self::pieces($code, $language), $given), $codes);

        // A piece that very many have is how this problem is written
        $owners = [];
        foreach ($pieces as $id => $its) {
            foreach ($its as $piece => $lines) {
                $owners[$piece][] = $id;
            }
        }
        $usual = max(10, 0.4 * count($codes));
        $owners = array_filter($owners, fn ($ids) => count($ids) <= $usual);
        $sizes = array_map(fn ($its) => count(array_intersect_key($its, $owners)), $pieces);

        $shared = [];
        foreach ($owners as $ids) {
            for ($i = 0; $i < count($ids); $i++) {
                for ($j = $i + 1; $j < count($ids); $j++) {
                    $shared[$ids[$i]][$ids[$j]] = ($shared[$ids[$i]][$ids[$j]] ?? 0) + 1;
                }
            }
        }

        $found = [];
        foreach ($shared as $a => $others) {
            foreach ($others as $b => $count) {
                $size = min($sizes[$a], $sizes[$b]);
                if ($size >= self::LEAST && $count / $size >= self::SHOWN) {
                    $found[] = [$a, $b, (float) ($count / $size)];
                }
            }
        }

        return $found;
    }

    /**
     * The lines that two solutions share.
     *
     * @return array{list<int>, list<int>} numbers from 1
     */
    public static function sharedLines(string $a, string $b, string $language): array
    {
        [$first, $second] = [self::pieces($a, $language), self::pieces($b, $language)];
        $lines = function (array $its) {
            $all = [];
            foreach ($its as $ranges) {
                foreach ($ranges as [$from, $to]) {
                    $all += array_fill_keys(range($from, $to), true);
                }
            }
            ksort($all);

            return array_keys($all);
        };

        return [$lines(array_intersect_key($first, $second)), $lines(array_intersect_key($second, $first))];
    }

    /** C and C++ are written nearly the same way. */
    public static function family(string $language): string
    {
        return $language === 'c' ? 'cpp' : $language;
    }

    /** @return array<string, list<array{int, int}>> the first and last line of each place where a piece is */
    private static function pieces(string $code, string $language): array
    {
        $signs = self::signs($code, self::family($language));
        $pieces = [];
        for ($i = 0; $i + self::PIECE <= count($signs); $i++) {
            $part = array_slice($signs, $i, self::PIECE);
            $pieces['p'.hash('xxh64', implode(' ', array_column($part, 0)))][] = [$part[0][1], $part[self::PIECE - 1][1]];
        }

        return $pieces;
    }

    /** @return list<array{string, int}> each sign with its line */
    private static function signs(string $code, string $family): array
    {
        $code = str_replace(["\r\n", "\r"], "\n", $code);
        $leftOut = match ($family) {
            'python' => '"""[\s\S]*?"""|\'\'\'[\s\S]*?\'\'\'|\#[^\n]*|^[ \t]*(?:import|from)\b[^\n]*',
            'sql' => '--[^\n]*|/\*[\s\S]*?\*/',
            'cpp' => '//[^\n]*|/\*[\s\S]*?\*/|^[ \t]*\#[^\n]*|^[ \t]*using\b[^\n]*',
            default => '//[^\n]*|/\*[\s\S]*?\*/|^[ \t]*(?:import|using|package)\b[^\n]*',
        };
        preg_match_all('~(?<out>'.$leftOut.')|(?<text>"(?:\\\\.|[^"\\\\\n])*"|\'(?:\\\\.|[^\'\\\\\n])*\'|`(?:\\\\.|[^`\\\\])*`)|(?<number>\b\d[\w.]*)|(?<word>[\p{L}_$][\p{L}\p{N}_$]*)|(?<sign>[^\s])~mu',
            $code, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        $signs = [];
        [$line, $at] = [1, 0];
        foreach ($found ?: [] as $one) {
            $line += substr_count($code, "\n", $at, $one[0][1] - $at);
            $at = $one[0][1];
            $sign = match (true) {
                $one['out'][0] !== null => null,
                $one['text'][0] !== null => 'T',
                $one['number'][0] !== null => 'N',
                $one['word'][0] !== null => preg_match(self::WORDS, $one['word'][0]) ? strtolower($one['word'][0]) : 'V',
                // These come and go without a meaning
                default => in_array($one['sign'][0], [';', '{', '}'], true) ? null : $one['sign'][0],
            };
            if ($sign !== null) {
                $signs[] = [$sign, $line];
            }
        }

        return $signs;
    }

    private static function text(string $code): string
    {
        return preg_replace('/\s+/', '', $code);
    }

    private function describe(GroupEvent $event, Submission $solution, array $side): array
    {
        return $solution->only(['id', 'language']) + [
            'name' => $side['name'], 'community' => $side['community'], 'by' => $solution->owner->name,
            'minutes' => (int) $event->starts_at->diffInMinutes($solution->created_at),
        ];
    }
}
