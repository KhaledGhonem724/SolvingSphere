<?php

namespace App\Services;

use App\Models\Problem;
use App\Models\Submission;
use App\Models\User;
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
        $rows = DB::table('problem_tag')
            ->join('tags', 'tags.id', '=', 'problem_tag.tag_id')
            ->join('problems', 'problems.id', '=', 'problem_tag.problem_id')
            ->whereIn('problems.id', Problem::withResult()->select('problems.id'))
            ->whereIn(DB::raw('LOWER(tags.name)'), array_merge(...array_values(self::SKILLS)))
            ->get(['problems.id', 'problems.problem_handle', 'problems.difficulty', DB::raw('LOWER(tags.name) as tag')]);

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
}
