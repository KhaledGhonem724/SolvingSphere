<?php

namespace App\Services;

use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** How much of each skill a user has practised, read from the tags of the problems. */
class SkillMap
{
    /** Tags in lower case. A tag that says little about a skill, such as "Algorithms", is left out. */
    public const SKILLS = [
        'Basics and math' => ['basic programming', 'basics of implementation', 'basics of input/output', 'brute force', 'implementation', 'input/output', 'math', 'mathematics', 'number theory', 'simulation'],
        'Arrays and strings' => ['1-d', '2-d', 'arrays', 'basics of string manipulation', 'multi-dimensional', 'string algorithms', 'string manipulation', 'strings', 'string', 'two pointer', 'two pointers', 'sliding window'],
        'Search algorithms' => ['binary search', 'linear search', 'searching', 'ternary search'],
        'Sorting' => ['bubble sort', 'counting sort', 'heap sort', 'insertion sort', 'merge sort', 'quick sort', 'selection sort', 'sorting'],
        'Data structures' => ['basics of stacks', 'basics of queues', 'data structures', 'disjoint set', 'hash maps', 'hash tables', 'hashing', 'heap', 'heaps', 'linked list', 'priority queue', 'queue', 'queues', 'segment trees', 'sets', 'stack', 'stacks', 'trees', 'trie'],
        'Greedy' => ['basics of greedy algorithms', 'greedy', 'greedy algorithms'],
        'Graphs' => ['breadth first search', 'depth first search', 'graph', 'graphs', 'minimum spanning tree', 'shortest path', 'shortest path algorithms', 'topological sort'],
        'Dynamic programming' => ['bit masking', 'dynamic programming', 'dp', 'introduction to dynamic programming 1'],
        'Databases' => ['databases', 'sql'],
    ];

    /** @return list<array{name: string, solved: int, total: int, next: ?string}> skills that have problems here */
    public function for(User $user): array
    {
        $rows = $this->problems(Problem::withResult()->select('problems.id'));

        $solved = Submission::where('owner_id', $user->user_handle)->where('status', 'done')->where('result', 'succeeded')
            ->distinct()->pluck('problem_id')->flip();

        // Easy first; problems of unknown difficulty come last
        $order = array_flip(Problem::DIFFICULTIES);

        return collect(self::SKILLS)->map(function (array $tags, string $name) use ($rows, $solved, $order) {
            $problems = $rows->whereIn('tag', $tags)->unique('id');
            [$done, $open] = $problems->partition(fn ($problem) => $solved->has($problem->id));

            return [
                'name' => $name,
                'solved' => $done->count(),
                'total' => $problems->count(),
                'next' => $open->sortBy([
                    fn ($a, $b) => ($order[$a->difficulty] ?? 9) <=> ($order[$b->difficulty] ?? 9),
                    fn ($a, $b) => $a->id <=> $b->id,
                ])->first()?->problem_handle,
            ];
        })->where('total', '>', 0)->values()->all();
    }

    /**
     * How much of each skill some people solved together, of these problems only.
     *
     * @param  Collection<int, int>  $problems  ids
     * @param  list<string>  $people
     * @return list<array{name: string, solved: int, total: int, percent: int, next: ?string}> the strongest first
     */
    public function together(Collection $problems, array $people): array
    {
        $rows = $this->problems($problems);
        $solved = $this->solved($problems, $people)->flatten()->flip();

        return collect(self::SKILLS)->map(function (array $tags, string $name) use ($rows, $solved) {
            $mine = $rows->whereIn('tag', $tags)->unique('id');
            [$done, $open] = $mine->partition(fn ($problem) => $solved->has($problem->id));

            return [
                'name' => $name, 'solved' => $done->count(), 'total' => $mine->count(),
                'percent' => $mine->isEmpty() ? 0 : (int) round(100 * $done->count() / $mine->count()),
                'next' => $open->first()?->problem_handle,
            ];
        })->where('total', '>', 0)->sortBy([['percent', 'desc'], ['solved', 'desc'], ['name', 'asc']])->values()->all();
    }

    /**
     * The skill in which each person solved the most of these problems.
     *
     * @param  Collection<int, int>  $problems  ids
     * @param  list<string>  $people
     * @return Collection<string, string> by handle, without those who solved nothing
     */
    public function strongest(Collection $problems, array $people): Collection
    {
        $rows = $this->problems($problems);

        return $this->solved($problems, $people)->map(function ($ids) use ($rows) {
            $tags = $rows->whereIn('id', $ids)->groupBy('tag');

            return collect(self::SKILLS)->map(fn ($names) => $tags->only($names)->flatten(1)->unique('id')->count())->filter()->sortDesc()->keys()->first();
        })->filter();
    }

    /** @return Collection<string, Collection<int, int>> ids of the problems that each person solved */
    private function solved(Collection $problems, array $people): Collection
    {
        return Submission::whereIn('owner_id', $people)->whereIn('problem_id', $problems)->where('status', 'done')->where('result', 'succeeded')
            ->distinct()->toBase()->get(['owner_id', 'problem_id'])->groupBy('owner_id')->map->pluck('problem_id');
    }

    /** One row for each problem and tag that says something about a skill. */
    private function problems(mixed $ids): Collection
    {
        return DB::table('problem_tag')
            ->join('tags', 'tags.id', '=', 'problem_tag.tag_id')
            ->join('problems', 'problems.id', '=', 'problem_tag.problem_id')
            ->whereIn('problems.id', $ids)
            ->whereIn(DB::raw('LOWER(tags.name)'), array_merge(...array_values(self::SKILLS)))
            ->orderBy('problems.id')
            ->get(['problems.id', 'problems.problem_handle', 'problems.difficulty', DB::raw('LOWER(tags.name) as tag')]);
    }
}
