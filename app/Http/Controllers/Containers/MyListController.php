<?php

namespace App\Http\Controllers\Containers;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Models\Sheet;
use App\Models\Topic;
use App\Services\Sources\ProblemCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Adds problems to the user's sheets and topics from any page. The answers are JSON, so the page stays as it is. */
class MyListController extends Controller
{
    private const TYPES = ['sheet' => Sheet::class, 'topic' => Topic::class];

    /** The user's lists, the one used last first, with how many of the given problems each has. */
    public function index(Request $request): JsonResponse
    {
        $ids = $this->problems($request)->modelKeys();

        return response()->json(collect(self::TYPES)->flatMap(fn (string $model, string $type) => $model::where('owner_id', $request->user()->user_handle)
            ->withCount(['problems', 'problems as has' => fn ($query) => $query->whereIn('problems.id', $ids)])
            ->latest('updated_at')->latest('id')->limit(200)->get()
            ->map(fn (Sheet|Topic $list) => $this->card($type, $list)))->values());
    }

    /** A new list with these problems in it. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => 'required|in:sheet,topic',
            'title' => 'required|string|max:255',
            'public' => 'required|boolean',
        ]);
        $problems = $this->problems($request);

        $list = self::TYPES[$data['type']]::create([
            'title' => $data['title'],
            'description' => '',
            'visibility' => $data['public'] ? 'public' : 'private',
            'owner_id' => $request->user()->user_handle,
            'share_token' => $data['public'] ? null : (string) Str::uuid(),
        ]);
        $list->addProblems(collect($problems->modelKeys()));

        return response()->json($this->fresh($data['type'], $list, $problems), 201);
    }

    public function add(Request $request, string $type, int $id): JsonResponse
    {
        $list = $this->mine($request, $type, $id);
        $problems = $this->problems($request, required: true);
        $list->addProblems(collect($problems->modelKeys()), $this->place($request, $list));

        return response()->json($this->fresh($type, $list, $problems));
    }

    public function remove(Request $request, string $type, int $id): JsonResponse
    {
        $list = $this->mine($request, $type, $id);
        $problems = $this->problems($request, required: true);
        $list->problems()->detach($problems->modelKeys());
        $list->touch();

        return response()->json($this->fresh($type, $list, $problems));
    }

    /** Puts one problem back where it was, after it was removed by mistake. */
    public function restore(Request $request, string $type, int $id): JsonResponse
    {
        $list = $this->mine($request, $type, $id);
        $data = $request->validate(['position' => 'required|integer|min:0|max:65535', 'note' => 'nullable|string|max:1000', 'level' => ['nullable', Rule::in(Problem::DIFFICULTIES)], ...$this->linkRules()]);
        $problems = $this->problems($request, required: true);
        $list->addProblems(collect($problems->modelKeys()));
        $list->problems()->updateExistingPivot($problems->sole()->id, ['position' => $data['position']]
            + ($type === 'topic'
                ? ['external_link' => $data['external_link'] ?? null, 'level' => $data['level'] ?? null]
                : ['note' => $data['note'] ?? null] + ($this->place($request, $list) ?? ['section_id' => null])));

        return response()->json($this->fresh($type, $list, $problems));
    }

    /** Another page about a problem of a topic, such as an explanation. */
    public function link(Request $request, int $id): JsonResponse
    {
        $topic = $this->mine($request, 'topic', $id);
        $data = $request->validate($this->linkRules(), ['external_link.url' => 'Write the full link, starting with https://']);
        $problems = $this->problems($request, required: true);
        $topic->problems()->updateExistingPivot($problems->modelKeys(), ['external_link' => $data['external_link'] ?? null]);

        return response()->json($this->fresh('topic', $topic, $problems));
    }

    /**
     * One line of what a user pasted: a link here or on another site, or a handle. The page sends the lines one by one,
     * because a site may need some seconds for its problem.
     */
    public function paste(Request $request, ProblemCatalog $catalog, string $type, int $id): JsonResponse
    {
        $list = $this->mine($request, $type, $id);
        $line = trim($request->validate(['line' => 'required|string|max:500'])['line']);

        $problem = $this->fromLine($line, $request, $catalog);
        if (! $problem) {
            return response()->json(['message' => match (true) {
                ProblemCatalog::parse($line) !== null => 'Could not read this problem from its site. Check the link and try again.',
                Str::startsWith($line, ['http://', 'https://']) => 'This is not the link of a problem on a site we know.',
                default => 'There is no such problem.',
            }], 422);
        }

        return response()->json($problem->only(['problem_handle', 'title']) + ['added' => $list->addProblems(collect([$problem->id]), $this->place($request, $list)) === 1]);
    }

    private function fromLine(string $line, Request $request, ProblemCatalog $catalog): ?Problem
    {
        $here = $request->getSchemeAndHttpHost().'/problems/';
        if (Str::startsWith($line, $here)) {
            $line = rawurldecode(Str::before(strtok(Str::after($line, $here), '?#') ?: '', '/'));
        }

        return ProblemCatalog::parse($line) ? $catalog->fromLink($line) : Problem::firstWhere('problem_handle', $line);
    }

    /** The section that was asked for. Null when there is none, or when it was deleted in the meantime. */
    private function place(Request $request, Sheet|Topic $list): ?array
    {
        $id = $request->validate(['section' => 'nullable|integer'])['section'] ?? null;

        return $id && $list instanceof Sheet && $list->sections()->whereKey($id)->exists() ? ['section_id' => (int) $id] : null;
    }

    private function mine(Request $request, string $type, int $id): Sheet|Topic
    {
        $list = self::TYPES[$type]::findOrFail($id);
        abort_unless($list->isOwnedBy($request->user()), 403);

        return $list;
    }

    /** The problems of the request, in its order. */
    private function problems(Request $request, bool $required = false): Collection
    {
        $handles = $request->validate([
            'problems' => [$required ? 'required' : 'nullable', 'array', 'max:100'],
            'problems.*' => 'required|string|distinct|max:255',
        ])['problems'] ?? [];
        $problems = Problem::whereIn('problem_handle', $handles)->get(['id', 'problem_handle', 'title']);
        abort_if($problems->count() !== count($handles), 422, 'There is no such problem.');

        return $problems->sortBy(fn (Problem $problem) => array_search($problem->problem_handle, $handles, true))->values();
    }

    private function linkRules(): array
    {
        return ['external_link' => 'nullable|string|url:http,https|max:2048'];
    }

    private function fresh(string $type, Sheet|Topic $list, Collection $problems): array
    {
        return $this->card($type, $list->loadCount(['problems', 'problems as has' => fn ($query) => $query->whereIn('problems.id', $problems->modelKeys())]));
    }

    private function card(string $type, Sheet|Topic $list): array
    {
        return ['type' => $type] + $list->only(['id', 'title', 'visibility', 'problems_count', 'has']);
    }
}
