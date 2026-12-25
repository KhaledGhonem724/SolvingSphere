<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\Group;
use App\Models\Problem;
use App\Models\PromptAttempt;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class StatisticsController extends Controller
{
    private const DAYS = 14;

    public function __invoke(): Response
    {
        $judged = Submission::where('status', 'done');

        return Inertia::render('staff/Statistics', [
            'totals' => [
                'Users' => User::count(),
                'Active in the last 7 days' => User::where('last_active_at', '>=', now()->subDays(7))->count(),
                'New users in the last 7 days' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'Problems' => Problem::count(),
                'Groups' => Group::count(),
                'Blogs' => Blog::count(),
            ],
            'submissions' => [
                'total' => Submission::count(),
                'judged' => (clone $judged)->count(),
                'passed' => (clone $judged)->where('result', 'succeeded')->count(),
                'days' => $this->perDay(Submission::query()),
            ],
            'attempts' => [
                'total' => PromptAttempt::count(),
                'judged' => PromptAttempt::where('status', 'done')->count(),
                'passed' => PromptAttempt::where('status', 'done')->where('total', '>', 0)->whereColumn('passed', 'total')->count(),
                'days' => $this->perDay(PromptAttempt::query()),
            ],
            'topProblems' => Problem::has('submissions')
                ->withCount(['submissions', 'submissions as passed_count' => fn ($query) => $query->where('status', 'done')->where('result', 'succeeded')])
                ->orderByDesc('submissions_count')->take(10)->get(['id', 'problem_handle', 'title']),
        ]);
    }

    /** @return list<array{date: string, count: int}> every day, including the empty ones */
    private function perDay(Builder $query): array
    {
        $first = now()->subDays(self::DAYS - 1)->startOfDay();
        $counts = $query->where('created_at', '>=', $first)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as amount')
            ->groupBy('day')->toBase()->pluck('amount', 'day');

        return array_map(function (int $offset) use ($first, $counts) {
            $date = $first->copy()->addDays($offset)->toDateString();

            return ['date' => $date, 'count' => (int) ($counts[$date] ?? 0)];
        }, range(0, self::DAYS - 1));
    }
}
