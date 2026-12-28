<?php

namespace App\Http\Controllers;

use App\Enums\VisibilityStatus;
use App\Models\Announcement;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemReview;
use App\Models\PromptAttempt;
use App\Models\Submission;
use App\Models\User;
use App\Services\RoadmapProgress;
use App\Services\TrainingProgress;
use App\Services\UserStats;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request, UserStats $stats, TrainingProgress $progress, RoadmapProgress $paths): Response
    {
        $user = $request->user();

        return Inertia::render('Home', [
            'unfinished' => $this->unfinished($user),
            'reviews' => $this->reviews($user),
            'daily' => $this->daily($user),
            'week' => $this->week($user),
            'stats' => $stats->for($user) + ['current_streak' => (int) $user->current_streak],
            'events' => $this->events($user),
            'trainings' => $progress->mine($user),
            'paths' => array_slice(array_values(array_filter($paths->mine($user), fn (array $path) => $path['next'] !== null)), 0, 3),
            'groupNews' => $this->groupNews($user),
            'announcements' => Announcement::forEveryone()->latest('id')->take(3)->get(['id', 'title', 'content', 'created_at']),
        ]);
    }

    /** Problems the user tried but has not solved, last tried first. */
    private function unfinished(User $user): Collection
    {
        $handle = $user->user_handle;

        $problems = Submission::where('owner_id', $handle)
            ->whereNotIn('problem_id', Submission::where('owner_id', $handle)->where('result', 'succeeded')->select('problem_id'))
            ->groupBy('problem_id')->selectRaw('problem_id, MAX(created_at) as tried_at')
            ->with('problem:id,problem_handle,title')->latest('tried_at')->limit(4)->get()
            ->map(fn ($row) => ['title' => $row->problem->title, 'url' => "/problems/{$row->problem->problem_handle}", 'type' => 'problem', 'tried_at' => Carbon::parse($row->tried_at)]);

        $arena = PromptAttempt::where('owner_id', $handle)->where('status', 'done')
            ->groupBy('prompt_problem_id')->selectRaw('prompt_problem_id, MAX(created_at) as tried_at')
            ->havingRaw('MAX(CASE WHEN total > 0 AND passed = total THEN 1 ELSE 0 END) = 0')
            ->with('problem:id,slug,title')->latest('tried_at')->limit(4)->get()
            ->map(fn ($row) => ['title' => $row->problem->title, 'url' => "/arena/{$row->problem->slug}", 'type' => 'arena', 'tried_at' => Carbon::parse($row->tried_at)]);

        return $problems->toBase()->merge($arena)->sortByDesc('tried_at')->take(4)->values();
    }

    /** Solved problems to solve again today, a few each day. */
    private function reviews(User $user): Collection
    {
        $mine = fn () => ProblemReview::where('user_id', $user->user_handle);
        $left = ProblemReview::PER_DAY - $mine()->whereDate('reviewed_on', today())->count();

        return $left < 1 ? collect() : $mine()->due()->with('problem:id,problem_handle,title,difficulty')
            ->orderBy('due_on')->orderBy('id')->limit($left)->get()
            ->map(fn (ProblemReview $review) => $review->problem->only(['problem_handle', 'title', 'difficulty']));
    }

    /** The same problem for everyone, all day. */
    private function daily(User $user): ?array
    {
        $today = today()->toDateString();
        $id = Cache::remember("daily-problem:{$today}", now()->endOfDay(), function () use ($today) {
            $ids = Problem::judgeable()->orderBy('id')->pluck('id');

            return $ids->isEmpty() ? null : $ids[crc32($today) % $ids->count()];
        });
        $problem = $id ? Problem::with('tags:id,name')->find($id) : null;

        return $problem ? $problem->only(['problem_handle', 'title', 'difficulty']) + [
            'tags' => $problem->tags->take(3)->pluck('name'),
            'solved' => $problem->submissions()->where('owner_id', $user->user_handle)->where('result', 'succeeded')->exists(),
        ] : null;
    }

    /** @return list<array{date: string, count: int}> What the user tried in each of the last 7 days */
    private function week(User $user): array
    {
        $from = now()->subDays(6)->startOfDay();
        $count = fn ($query) => $query->where('owner_id', $user->user_handle)->where('created_at', '>=', $from)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')->groupBy('day')->pluck('total', 'day');
        [$submissions, $attempts] = [$count(Submission::query()), $count(PromptAttempt::query())];

        return collect(range(0, 6))->map(function ($offset) use ($from, $submissions, $attempts) {
            $date = $from->copy()->addDays($offset)->toDateString();

            return ['date' => $date, 'count' => ($submissions[$date] ?? 0) + ($attempts[$date] ?? 0)];
        })->all();
    }

    /** Assignments and contests of the user's groups and contests of the whole site that have not ended, the nearest end first. */
    private function events(User $user): Collection
    {
        $solved = fn ($problems) => $problems->whereHas('submissions', fn ($tries) => $tries
            ->where('owner_id', $user->user_handle)->where('status', 'done')->where('result', 'succeeded'));

        return GroupEvent::ruling($user)->where('ends_at', '>', now())->with('group:id,name')
            ->withCount(['allProblems as problems_count', 'problems as solved_count' => $solved])->orderBy('ends_at')->limit(4)->get()
            ->map(fn (GroupEvent $event) => $event->only(['id', 'type', 'title', 'round', 'starts_at', 'ends_at', 'problems_count'])
                // The problems of a contest are a surprise, and this number would tell who solved one of them before
                + ['solved_count' => $event->type === 'contest' ? null : $event->solved_count]
                + ['state' => $event->state(), 'group' => $event->group?->name, 'url' => $event->url(), 'plays' => $event->isPlayer($user)]);
    }

    /** What members shared lately in the user's groups. */
    private function groupNews(User $user): Collection
    {
        $groups = Group::where('status', VisibilityStatus::Visible)
            ->whereHas('members', fn ($members) => $members->where('users.user_handle', $user->user_handle))->pluck('name', 'id');

        return collect(['sheets' => 'sheet', 'topics' => 'topic', 'blogs' => 'blog'])->flatMap(function ($type, $relation) use ($groups) {
            $model = (new Group)->{$relation}()->getRelated();

            return $model->newQuery()
                ->join("group_{$type}", "group_{$type}.{$type}_id", '=', "{$model->getTable()}.id")
                ->whereIn("group_{$type}.group_id", $groups->keys())
                ->when($type === 'blog', fn ($query) => $query->published())
                ->orderByDesc("group_{$type}.created_at")->limit(5)->toBase()
                ->get(["{$model->getTable()}.title", "group_{$type}.group_id", "group_{$type}.created_at"])
                ->map(fn ($row) => [
                    'type' => $type, 'title' => $row->title, 'group' => $groups[$row->group_id],
                    'url' => "/groups/{$row->group_id}", 'created_at' => Carbon::parse($row->created_at),
                ]);
        })->sortByDesc('created_at')->take(5)->values();
    }
}
