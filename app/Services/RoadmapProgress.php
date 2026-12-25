<?php

namespace App\Services;

use App\Models\Problem;
use App\Models\Roadmap;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** How far a user is on roadmaps, and where to go on. */
class RoadmapProgress
{
    /** Most that are looked at for one user. The home page shows fewer. */
    private const MOST = 20;

    /**
     * The roadmaps that the user started and may still open, the last started first.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(User $user, ?Topic $through = null): array
    {
        $roadmaps = Roadmap::join('roadmap_user', 'roadmap_user.roadmap_id', '=', 'roadmaps.id')->where('roadmap_user.user_id', $user->user_handle)
            ->when($through, fn ($query) => $query->whereHas('topics', fn ($topics) => $topics->whereKey($through->id)))
            ->orderByDesc('roadmap_user.updated_at')->orderByDesc('roadmap_user.id')->limit(self::MOST)
            ->get(['roadmaps.*', 'roadmap_user.token as opened_with'])
            ->filter(fn (Roadmap $roadmap) => $roadmap->isVisibleTo($user) || $roadmap->opensWith($roadmap->opened_with))->values();
        $progress = $this->for($roadmaps, $user);

        return $roadmaps->map(fn (Roadmap $roadmap) => $roadmap->only(['id', 'title']) + ['url' => $roadmap->urlFor($user)] + $progress[$roadmap->id])->all();
    }

    /**
     * The roadmaps the user is on that go through this topic, and which station it is.
     *
     * @return list<array<string, mixed>>
     */
    public function through(Topic $topic, User $user): array
    {
        return collect($this->mine($user, $topic))->flatMap(function (array $path) use ($topic) {
            $stations = array_values(array_filter($path['stations'], fn (array $station) => $station['open']));
            $index = array_search($topic->id, array_column($stations, 'id'), true);
            $after = $index === false ? null : ($stations[$index + 1] ?? null);

            return $index === false ? [] : [[
                'title' => $path['title'], 'url' => $path['url'], 'number' => $index + 1, 'total' => count($stations),
                'after' => $after ? ['title' => $after['title'], 'url' => $after['url']] : null,
            ]];
        })->all();
    }

    /**
     * The stations of each roadmap by its id, with how many are done, the part that is done and the next step.
     *
     * @param  Collection<int, Roadmap>  $roadmaps
     * @return array<int, array{stations: list<array<string, mixed>>, done: int, total: int, percent: int, next: array{number: int, id: int, station: string, title: string, url: string}|null}>
     */
    public function for(Collection $roadmaps, ?User $user): array
    {
        $roadmaps->load(['topics' => fn ($topics) => $topics
            ->select(['topics.id', 'topics.title', 'topics.description', 'topics.visibility', 'topics.owner_id', 'topics.share_token', 'topics.resources'])
            // The text can be long, and only whether there is one matters
            ->selectRaw("CASE WHEN topics.lesson IS NULL OR topics.lesson = '' THEN 0 ELSE 1 END as has_lesson"),
            'topics.problems:id,problem_handle,title,difficulty']);
        $topics = $roadmaps->flatMap->topics;
        $states = $user ? Problem::statesFor($user, $topics->flatMap->problems->unique('id')) : [];
        $finished = $user ? DB::table('finished_topics')->where('user_id', $user->user_handle)
            ->whereIn('topic_id', $topics->pluck('id')->unique())->pluck('topic_id')->flip()->all() : [];

        return $roadmaps->mapWithKeys(fn (Roadmap $roadmap) => [$roadmap->id => $this->path($roadmap, $user, $states, $finished)])->all();
    }

    private function path(Roadmap $roadmap, ?User $user, array $states, array $finished): array
    {
        $stations = [];
        $next = null;
        $parts = [];
        foreach ($roadmap->topics as $topic) {
            if (! $roadmap->shows($topic)) {
                // Its owner made it private. Only the owner of the roadmap is told, to take it out.
                if ($roadmap->isOwnedBy($user)) {
                    $stations[] = ['id' => $topic->id, 'open' => false];
                }

                continue;
            }
            $problems = $topic->problemsByLevel();
            $solved = $problems->filter(fn (Problem $problem) => ($states[$problem->problem_handle] ?? null) === 'solved')->count();
            $marked = isset($finished[$topic->id]);
            $all = $solved > 0 && $solved === $problems->count();
            $begun = $problems->contains(fn (Problem $problem) => isset($states[$problem->problem_handle]));
            $parts[] = $marked || $all ? 1 : ($problems->isEmpty() ? 0 : $solved / $problems->count());
            $url = $topic->urlFor($user);

            if (! $next && ! $marked && ! $all) {
                // A new station begins with its lesson, and then the problems follow
                $problem = $begun ? $problems->first(fn (Problem $problem) => ($states[$problem->problem_handle] ?? null) !== 'solved') : null;
                $next = ['number' => count($parts), 'id' => $topic->id, 'station' => $topic->title, 'title' => $problem->title ?? $topic->title,
                    'url' => $problem ? "/problems/{$problem->problem_handle}" : $url];
            }
            $stations[] = [
                'id' => $topic->id, 'open' => true, 'title' => $topic->title, 'description' => $topic->description, 'url' => $url,
                'has_lesson' => (bool) $topic->has_lesson, 'resources' => count($topic->resources ?? []),
                'problems' => $problems->count(), 'solved' => $solved, 'done' => $marked || $all, 'marked' => $marked,
            ];
        }

        return [
            'stations' => $stations, 'done' => count(array_filter($parts, fn ($part) => $part === 1)), 'total' => count($parts),
            'percent' => $parts ? (int) floor(array_sum($parts) / count($parts) * 100) : 0, 'next' => $next,
        ];
    }
}
