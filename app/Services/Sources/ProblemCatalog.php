<?php

namespace App\Services\Sources;

use App\Models\ExternalProblem;
use App\Models\Problem;
use App\Models\Tag;
use App\Services\HackerEarthImporter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Names and links of problems on other sites. Their statements and tests are not ours, so they are never copied. */
class ProblemCatalog
{
    /** Sites whose list of problems can be searched here. */
    public const SEARCHABLE = ['Codeforces', 'AtCoder', 'HackerEarth'];

    /** The practice sections of HackerEarth that hold programming problems. */
    private const HACKEREARTH_TRACKS = ['basic-programming', 'data-structures', 'algorithms', 'math'];

    /** Sites that do not offer their list, so a problem is known only from a link that a user pastes. Nothing is read from them. */
    private const LINK_ONLY = [
        'LeetCode' => ['~^https://(?:www\.)?leetcode\.com/problems/([a-z0-9-]{1,150})(?:/[\w/-]*)?$~D', 'https://leetcode.com/problems/%s/'],
        'HackerRank' => ['~^https://(?:www\.)?hackerrank\.com/(?:contests/[\w-]+/)?challenges/([a-z0-9-]{1,150})(?:/[\w/-]*)?$~D', 'https://www.hackerrank.com/challenges/%s/problem'],
    ];

    public function __construct(private SourceApi $api, private HackerEarthImporter $importer) {}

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
        foreach (self::LINK_ONLY as $website => [$pattern]) {
            if (preg_match($pattern, $url, $match)) {
                return [$website, $match[1]];
            }
        }

        return null;
    }

    /** Null when the site has a list, and this problem is not in it. */
    public function find(string $website, string $code): ?ExternalProblem
    {
        $known = ExternalProblem::firstWhere(['website' => $website, 'code' => $code]);

        return $known ?? (isset(self::LINK_ONLY[$website]) ? ExternalProblem::createOrFirst(['website' => $website, 'code' => $code], [
            'title' => Str::headline($code),
            'link' => sprintf(self::LINK_ONLY[$website][1], $code),
        ]) : null);
    }

    /** Gives it a page here, so it can go into sheets and topics. */
    public function add(ExternalProblem $external): Problem
    {
        if ($external->website === 'HackerEarth' && ! $external->problem) {
            return $this->import($external);
        }

        return $external->problem ?? DB::transaction(function () use ($external) {
            $problem = Problem::createOrFirst(['problem_handle' => Str::lower("{$external->website}-{$external->code}")], [
                'link' => $external->link,
                'website' => $external->website,
                'title' => $external->title,
                'timelimit' => '',
                'memorylimit' => '',
                'difficulty' => $external->difficulty,
                'statement' => '',
                'testcases' => '[]',
            ]);
            if ($problem->wasRecentlyCreated) {
                $problem->tags()->sync(array_unique(array_map(fn ($name) => Tag::named($name)->id, $external->tags ?? [])));
            }
            $external->update(['problem_id' => $problem->id]);

            return $problem;
        });
    }

    /** The page of the problem has its samples and limits too, so it can be solved here. */
    private function import(ExternalProblem $external): Problem
    {
        $page = $this->importer->fetch($external->link);

        return DB::transaction(function () use ($external, $page) {
            $problem = Problem::createOrFirst(['problem_handle' => $external->code], ['difficulty' => $page['problem']['difficulty'] ?? $external->difficulty] + $page['problem']);
            if ($problem->wasRecentlyCreated) {
                $names = [...$page['tags'], ...($external->tags ?? [])];
                $problem->tags()->sync(array_unique(array_map(fn ($name) => Tag::named($name)->id, $names)));
            }
            $external->update(['problem_id' => $problem->id]);

            return $problem;
        });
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
