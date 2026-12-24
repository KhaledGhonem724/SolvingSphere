<?php

namespace App\Services\Sources;

use App\Models\ExternalProblem;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\Tag;
use App\Models\User;
use App\Services\HackerEarthImporter;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/** The lists of problems on other sites. One gets its text and samples when somebody adds it here. */
class ProblemCatalog
{
    /** Sites whose list of problems can be searched here. */
    public const SEARCHABLE = ['Codeforces', 'AtCoder', 'HackerEarth'];

    /** The practice sections of HackerEarth that hold programming problems. */
    private const HACKEREARTH_TRACKS = ['basic-programming', 'data-structures', 'algorithms', 'math'];

    /** Sites that do not offer their list, so a problem is known only from a link that a user pastes. */
    private const LINK_ONLY = [
        'LeetCode' => ['~^https://(?:www\.)?leetcode\.com/problems/([a-z0-9-]{1,150})(?:/[\w/-]*)?$~D', 'https://leetcode.com/problems/%s/'],
        'HackerRank' => ['~^https://(?:www\.)?hackerrank\.com/(?:contests/[\w-]+/)?challenges/([a-z0-9-]{1,150})(?:/[\w/-]*)?$~D', 'https://www.hackerrank.com/challenges/%s/problem'],
    ];

    /** What the page of a problem adds to it. */
    private const TEXT = ['statement', 'notes', 'testcases', 'timelimit', 'memorylimit'];

    public function __construct(private SourceApi $api, private StatementReader $reader) {}

    /** Reads the whole list of a site again. Returns how many problems it has. */
    public function refresh(string $website): int
    {
        $rows = match ($website) {
            'Codeforces' => $this->codeforces(),
            'AtCoder' => $this->atcoder(),
            'HackerEarth' => $this->hackerearth(),
        };
        if ($rows === []) {
            throw new RuntimeException("{$website} sent an empty list.");
        }

        DB::transaction(function () use ($rows, $website) {
            foreach (array_chunk($rows, 500) as $chunk) {
                ExternalProblem::upsert($chunk, ['website', 'code'], ['title', 'link', 'difficulty', 'rating', 'tags']);
            }
            if ($website === 'HackerEarth') {
                // Those that were added here by their links before the list was read
                ExternalProblem::where('website', $website)->whereNull('problem_id')
                    ->update(['problem_id' => Problem::select('id')->where('website', $website)->whereColumn('problem_handle', 'external_problems.code')]);
            }
        });
        Cache::forget("source-tags:{$website}");

        return count($rows);
    }

    /** @return list<string> */
    public function tags(string $website): array
    {
        return Cache::remember("source-tags:{$website}", now()->addDay(), fn () => ExternalProblem::where('website', $website)
            ->whereNotNull('tags')->toBase()->distinct()->pluck('tags')
            ->flatMap(fn ($tags) => json_decode($tags, true))->unique()->sort()->values()->all());
    }

    /** The site a link belongs to and the name of the problem there, or null when it is not a problem of a site we know. */
    public static function parse(string $url): ?array
    {
        $url = strtok($url, '?#') ?: '';

        if (preg_match('~^https://(?:www\.|m\d\.)?codeforces\.com/(?:problemset/problem/(\d{1,6})/([A-Z]\d?)|contest/(\d{1,6})/problem/([A-Z]\d?))/?$~iD', $url, $match, PREG_UNMATCHED_AS_NULL)) {
            return ['Codeforces', ($match[1] ?? $match[3]).strtoupper($match[2] ?? $match[4])];
        }
        if (preg_match('~^https://atcoder\.jp/contests/[\w-]+/tasks/(\w{1,100})/?$~D', $url, $match)) {
            return ['AtCoder', $match[1]];
        }
        if ($handle = HackerEarthImporter::handle($url)) {
            return ['HackerEarth', $handle];
        }
        foreach (self::LINK_ONLY as $website => [$pattern]) {
            if (preg_match($pattern, $url, $match)) {
                return [$website, $match[1]];
            }
        }

        return null;
    }

    /** Null when the site has a list, and this problem is not in it. */
    private function find(string $website, string $code): ?ExternalProblem
    {
        $known = ExternalProblem::firstWhere(['website' => $website, 'code' => $code]);

        return $known ?? (isset(self::LINK_ONLY[$website]) ? ExternalProblem::createOrFirst(['website' => $website, 'code' => $code], [
            'title' => Str::headline($code),
            'link' => sprintf(self::LINK_ONLY[$website][1], $code),
        ]) : null);
    }

    /** The problem that a link points to, with its text when its site gives it. Null when there is no such problem. */
    public function fromLink(string $url): ?Problem
    {
        [$website, $code] = self::parse($url) ?? throw new InvalidArgumentException('Not the link of a problem.');

        // Added before we had the list of its site
        if ($website === 'HackerEarth' && $known = Problem::firstWhere(['website' => $website, 'problem_handle' => $code])) {
            $this->complete($known);

            return $known;
        }
        $external = $this->find($website, $code);

        return $external ? $this->add($external) : $this->discover($website, $code, $url);
    }

    /**
     * The problem that a user has open in their browser. Null when its text is not in what they sent.
     * It is their word that this is the text, so it never replaces what we read ourselves, and we keep who it was.
     */
    public function fromBrowser(string $url, string $html, string $title, User $user): ?Problem
    {
        [$website, $code] = self::parse($url) ?? throw new InvalidArgumentException('Not the link of a problem.');
        if (! in_array($website, StatementReader::FROM_BROWSER, true)) {
            return $this->fromLink($url);
        }

        try {
            $page = $this->reader->fromBrowser($website, $html, $title);
        } catch (Exception $e) {
            Log::info('A page from a browser had no problem on it', ['website' => $website, 'code' => $code, 'error' => $e->getMessage()]);

            return null;
        }

        $external = $this->find($website, $code) ?? $this->remember($website, $code, $url, $page['title']);
        $problem = $external->problem;
        $judge = $problem?->judge ?? [];
        $by = $judge['brought_by'] ?? null;
        // The archive has no pictures, so staff can put the whole page in its place
        $canReplace = $by === $user->user_handle || (($by || isset($judge['archive'])) && $user->hasAuthority('manage_problems'));
        if ($problem && trim($problem->statement) !== '' && ! $canReplace) {
            return $problem;
        }
        $problem ? $this->fill($problem, $page) : $problem = $this->add($external, $page);
        $problem->update(['judge' => ['brought_by' => $user->user_handle] + Arr::except($problem->judge ?? [], 'archive')]);

        return $problem;
    }

    private function remember(string $website, string $code, string $url, string $title): ExternalProblem
    {
        return ExternalProblem::createOrFirst(compact('website', 'code'), ['title' => mb_substr($title, 0, 255), 'link' => $this->link($website, $code, $url)]);
    }

    /** A problem that is not in our list, when its page exists. */
    private function discover(string $website, string $code, string $url): ?Problem
    {
        $page = $this->read($website, $this->link($website, $code, $url));

        return $page ? $this->add($this->remember($website, $code, $url, $page['title']), $page) : null;
    }

    private function link(string $website, string $code, string $url): string
    {
        return match ($website) {
            'Codeforces' => preg_replace('/^(\d+)(\w+)$/', 'https://codeforces.com/problemset/problem/$1/$2', $code),
            'AtCoder' => rtrim(strtok($url, '?#'), '/'),
            'HackerEarth' => rtrim(strtok($url, '?#'), '/').'/',
        };
    }

    /** Gives it a page here with its text and samples. When its site does not answer it is added without them, and complete() can bring them later. */
    public function add(ExternalProblem $external, ?array $page = null): Problem
    {
        if ($external->problem) {
            $this->complete($external->problem);

            return $external->problem;
        }
        $page ??= $this->read($external->website, $external->link) ?? [];

        return DB::transaction(function () use ($external, $page) {
            $handle = $external->website === 'HackerEarth' ? $external->code : Str::lower("{$external->website}-{$external->code}");
            $problem = Problem::createOrFirst(['problem_handle' => $handle], [
                'link' => $external->link,
                'website' => $external->website,
                // A name made from the link is only a guess
                'title' => isset(self::LINK_ONLY[$external->website]) ? mb_substr($page['title'] ?? $external->title, 0, 255) : $external->title,
                'difficulty' => $page['difficulty'] ?? $external->difficulty,
                'judge' => Arr::only($page, 'archive') ?: null,
            ] + Arr::only($page, self::TEXT) + ['timelimit' => '', 'memorylimit' => '', 'statement' => '', 'testcases' => '[]']);
            if ($problem->wasRecentlyCreated) {
                $this->tag($problem, [...($page['tags'] ?? []), ...($external->tags ?? [])]);
            }
            $external->update(['problem_id' => $problem->id]);
            // Some users may have solved it there already
            Submission::countSolves($external->solves());

            return $problem;
        });
    }

    /** Whether the text of this problem is missing here and can be read from its site. */
    public static function canComplete(Problem $problem): bool
    {
        return trim($problem->statement) === '' && in_array($problem->website, StatementReader::SITES, true);
    }

    /** Brings the text and samples of a problem that was added without them. */
    public function complete(Problem $problem): bool
    {
        if (! self::canComplete($problem) || ! $page = $this->read($problem->website, $problem->link)) {
            return false;
        }

        $this->fill($problem, $page);

        return true;
    }

    /** What we have already is not lost when the page does not have it. */
    private function fill(Problem $problem, array $page): void
    {
        $new = array_filter(Arr::only($page, self::TEXT), fn ($value) => ! in_array($value, [null, '', '[]'], true));
        // A name made from the link is only a guess
        $title = isset(self::LINK_ONLY[$problem->website]) ? ['title' => mb_substr($page['title'], 0, 255)] : [];

        $judge = isset($page['archive']) ? ['judge' => ['archive' => $page['archive']] + ($problem->judge ?? [])] : [];

        $problem->update($new + $title + $judge + ['difficulty' => $problem->difficulty ?? $page['difficulty']]);
        if ($problem->tags()->doesntExist()) {
            $this->tag($problem, $page['tags']);
        }
    }

    /** @param list<string> $names */
    private function tag(Problem $problem, array $names): void
    {
        $problem->tags()->sync(array_unique(array_map(fn ($name) => Tag::named($name)->id, $names)));
    }

    private function read(string $website, string $link): ?array
    {
        if (! in_array($website, StatementReader::SITES, true)) {
            return null;
        }
        try {
            return $this->reader->read($website, $link);
        } catch (Exception $e) {
            Log::warning('Reading a problem failed', ['link' => $link, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** Every topic has a list of its own, and a problem can be in several. */
    private function hackerearth(): array
    {
        $rows = [];
        foreach (self::HACKEREARTH_TRACKS as $track) {
            foreach ($this->api->hackerearth("practice/tracks/{$track}/")->throw()->json('topics') ?? [] as $topic) {
                foreach ($topic['sub_topics'] ?? [] as $sub) {
                    if (! ($sub['has_problems'] ?? false)) {
                        continue;
                    }
                    $path = "{$track}/topics/{$topic['slug']}/sub-topics/{$sub['slug']}/problems/";
                    for ($page = 1, $pages = 1; $page <= $pages; $page++) {
                        $list = $this->api->hackerearth("practice/tracks/{$path}", ['page' => $page, 'size' => 100])->throw()->json();
                        $pages = min(20, (int) ($list['num_pages'] ?? 1));
                        foreach ($list['data'] ?? [] as $problem) {
                            // The others are games and projects
                            if (! in_array($problem['p_type_v'], ['algorithm', 'approximate'], true)) {
                                continue;
                            }
                            $rows[$problem['slug']] ??= [
                                'website' => 'HackerEarth',
                                'code' => $problem['slug'],
                                'title' => mb_substr(trim($problem['title']), 0, 255),
                                'link' => "https://www.hackerearth.com/practice/{$track}/{$topic['slug']}/{$sub['slug']}/practice-problems/{$problem['p_type_v']}/{$problem['slug']}/",
                                'rating' => null,
                                'difficulty' => in_array($level = strtolower($problem['difficulty'] ?? ''), Problem::DIFFICULTIES, true) ? $level : null,
                                'tags' => [],
                            ];
                            array_push($rows[$problem['slug']]['tags'], $topic['title'], $sub['title']);
                        }
                    }
                }
            }
        }

        return array_map(fn ($row) => ['tags' => json_encode(array_values(array_unique($row['tags'])))] + $row, array_values($rows));
    }

    private function codeforces(): array
    {
        $rows = array_map(function ($problem) {
            $rating = $problem['rating'] ?? null;

            return [
                'website' => 'Codeforces',
                'code' => $problem['contestId'].$problem['index'],
                'title' => mb_substr($problem['name'], 0, 255),
                'link' => "https://codeforces.com/problemset/problem/{$problem['contestId']}/{$problem['index']}",
                'rating' => $rating,
                'difficulty' => $this->level($rating, 1300, 1900),
                // "*special" only marks unusual contests
                'tags' => json_encode(array_values(array_filter($problem['tags'] ?? [], fn ($tag) => ! str_starts_with($tag, '*')))),
            ];
        }, array_filter(
            $this->api->codeforces('problemset.problems')->throw()->json('result.problems') ?? [],
            fn ($problem) => isset($problem['contestId'], $problem['index'], $problem['name']),
        ));

        return array_reverse(array_values($rows));
    }

    private function atcoder(): array
    {
        $problems = $this->api->atcoder('resources/problems.json')->throw()->json() ?? [];
        $models = $this->api->atcoder('resources/problem-models.json')->throw()->json() ?? [];

        return array_map(function ($problem) use ($models) {
            $rating = $models[$problem['id']]['difficulty'] ?? null;
            if ($rating !== null) {
                // The same curve their page uses, so that easy problems do not go below zero
                $rating = (int) round($rating >= 400 ? $rating : 400 / exp(1 - $rating / 400));
            }

            return [
                'website' => 'AtCoder',
                'code' => $problem['id'],
                'title' => mb_substr($problem['name'], 0, 255),
                'link' => "https://atcoder.jp/contests/{$problem['contest_id']}/tasks/{$problem['id']}",
                'rating' => $rating,
                'difficulty' => $this->level($rating, 400, 1200),
                'tags' => null,
            ];
        }, array_values($problems));
    }

    private function level(?int $rating, int $medium, int $hard): ?string
    {
        return match (true) {
            $rating === null => null,
            $rating < $medium => 'easy',
            $rating < $hard => 'medium',
            default => 'hard',
        };
    }
}
