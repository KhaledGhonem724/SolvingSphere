<?php

namespace App\Http\Controllers;

use App\Enums\VisibilityStatus;
use App\Models\Blog;
use App\Models\Group;
use App\Models\Problem;
use App\Models\PromptProblem;
use App\Models\Roadmap;
use App\Models\Sheet;
use App\Models\Topic;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The site-wide search box. Returns only what the visitor could open. */
class SearchController extends Controller
{
    private const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $term = trim($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');
        $user = $request->user();
        if (mb_strlen($term) < 2) {
            return response()->json([]);
        }

        $results = [
            ...$this->find('problem', Problem::query(), ['title', 'problem_handle'], $term, fn ($problem) => "/problems/{$problem->problem_handle}"),
            ...$this->find('blog', Blog::where('status', VisibilityStatus::Visible), ['title'], $term, fn ($blog) => "/blogs/{$blog->id}"),
        ];

        if ($user) {
            $readable = fn ($query) => $query->where(fn ($q) => $q->where('visibility', 'public')->orWhere('owner_id', $user->user_handle));
            $results = [
                ...$results,
                ...$this->find('arena', PromptProblem::query(), ['title'], $term, fn ($problem) => "/arena/{$problem->slug}"),
                ...$this->find('group', Group::listedFor($user), ['name'], $term, fn ($group) => "/groups/{$group->id}"),
                ...$this->find('sheet', $readable(Sheet::query()), ['title'], $term, fn ($sheet) => "/sheet/{$sheet->id}"),
                ...$this->find('topic', $readable(Topic::query()), ['title'], $term, fn ($topic) => "/topics/{$topic->id}"),
                ...$this->find('roadmap', $readable(Roadmap::query()), ['title'], $term, fn ($roadmap) => "/roadmaps/{$roadmap->id}"),
            ];
        }

        return response()->json($results);
    }

    private function find(string $type, $query, array $columns, string $term, callable $url): array
    {
        return Like::any($query, $columns, $term)->orderBy($columns[0])->limit(self::LIMIT)->get()
            ->map(fn ($item) => ['type' => $type, 'title' => $item->{$columns[0]}, 'url' => $url($item)])->all();
    }
}
