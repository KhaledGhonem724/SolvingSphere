<?php

namespace App\Http\Controllers\Contests;

use App\Http\Controllers\Groups\ContestController;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\Submission;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Services\CodeSimilarity;
use App\Services\ContestBoard;
use App\Support\Markdown;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** What a contest leaves: how its problems are solved, what is left to practise, and solutions that look alike. */
class AfterContestController extends ContestController
{
    /** For everybody when the contest is over. Who runs it can write the explanations before. */
    public function explanations(Request $request, GroupEvent $event, ContestBoard $board): Response|RedirectResponse
    {
        $user = $request->user();
        $isOver = $event->state() === 'ended';
        $isRunner = $event->isRunBy($user);
        if (! $isOver && ! $isRunner) {
            return redirect($event->url());
        }

        $problems = $event->allProblems;
        $ids = $problems->modelKeys();
        $written = DB::table('group_event_problem')->where('group_event_id', $event->id)->pluck('editorial', 'problem_id');
        $drafts = ProblemDraft::whereIn('problem_id', $ids)->get()->keyBy('problem_id');
        $known = $event->problems->modelKeys();
        $rows = $isOver && ! $event->isFrozen() ? collect($board->rows($event)) : null;
        $side = $event->side($user);
        $mine = $isOver ? collect($board->rows($event, real: true))->first(fn ($row) => array_intersect($side, $row['handles']) !== []) : null;
        $solved = Submission::where('owner_id', $user->user_handle)->whereIn('problem_id', $ids)->where('status', 'done')->where('result', 'succeeded')->pluck('problem_id')->flip();
        $places = array_flip($known);

        return Inertia::render('contests/Explanations', [
            'contest' => fn () => $this->frame($request, $event),
            'problems' => $problems->values()->map(function (Problem $problem) use ($isOver, $isRunner, $written, $drafts, $places, $rows, $mine, $solved) {
                $place = $places[$problem->id] ?? null;
                // A secret problem before the contest. Its author writes in the workshop
                if ($place === null) {
                    return ['problem_handle' => $problem->problem_handle, 'title' => null];
                }
                $text = $written[$problem->id] ?: ($problem->judge['explanation'] ?? '');
                // Others are solving it in another contest now
                $isLocked = ! $isRunner && GroupEvent::runningWith($problem->id)->exists();
                $main = $isOver && ! $isLocked ? collect($drafts->get($problem->id)?->solutions)->firstWhere('kind', 'main') : null;
                $cells = $rows?->map(fn ($row) => $row['cells'][$place]['state']);

                return $problem->only(['problem_handle', 'title']) + [
                    'html' => $isLocked ? '' : Markdown::html($text),
                    'isLocked' => $isLocked,
                    // What the coach wrote here, and not the author of the problem
                    'text' => $isRunner ? $written[$problem->id] ?? '' : null,
                    'main' => $main ? ['language' => $main['language'], 'code' => $main['code']] : null,
                    'solvers' => $cells?->filter(fn ($state) => $state === 'solved')->count(),
                    'tried' => $cells?->filter(fn ($state) => $state !== 'none')->count(),
                    'mine' => match (true) {
                        ($mine['cells'][$place]['state'] ?? null) === 'solved' => 'contest',
                        $solved->has($problem->id) => 'practice',
                        default => null,
                    },
                ];
            }),
        ]);
    }

    /** A text for this contest only, which goes before that of the problem. */
    public function explain(Request $request, GroupEvent $event, Problem $problem): RedirectResponse
    {
        $text = $request->validate(['text' => 'nullable|string|max:10000'])['text'] ?? null;
        $event->allProblems()->updateExistingPivot($problem->id, ['editorial' => trim((string) $text) === '' ? null : $text]);

        return back()->with('success', 'Saved.');
    }

    /** Only for those who run the contest: it accuses nobody, it says where to look. */
    public function similar(Request $request, GroupEvent $event, CodeSimilarity $similarity): Response|RedirectResponse
    {
        if ($event->state() === 'upcoming') {
            return redirect($event->url());
        }
        $pairs = collect($similarity->pairs($event));
        $voided = $event->solutions()->whereNotNull('voided_at')->pluck('id')->flip();

        return Inertia::render('contests/Similar', [
            'contest' => fn () => $this->frame($request, $event),
            'pairs' => $pairs->map(fn (array $pair) => ['solutions' => array_map(fn ($one) => $one + ['voided' => $voided->has($one['id'])], $pair['solutions'])] + $pair),
            'from' => (int) (100 * CodeSimilarity::SHOWN),
        ]);
    }

    public function pair(Request $request, GroupEvent $event, Submission $first, Submission $second, ContestBoard $board): Response
    {
        $both = [$first, $second];
        abort_unless($first->isNot($second) && $first->problem_id === $second->problem_id && $this->of($event)->whereKey([$first->id, $second->id])->count() === 2, 404);
        $sides = collect($board->sides($event));
        $lines = CodeSimilarity::sharedLines($first->code, $second->code, $first->language);

        return Inertia::render('contests/Pair', [
            'contest' => fn () => $this->frame($request, $event),
            'place' => $event->problems->search(fn (Problem $problem) => $problem->id === $first->problem_id),
            'solutions' => array_map(function (Submission $one, array $shared) use ($event, $sides) {
                $side = $sides->first(fn ($row) => in_array($one->owner_id, $row['handles'], true));

                return $one->only(['id', 'language', 'code', 'result', 'created_at']) + [
                    'by' => $one->owner->name, 'name' => $side['name'] ?? $one->owner->name, 'community' => $side['community'] ?? null,
                    'minutes' => (int) $event->starts_at->diffInMinutes($one->created_at), 'voided' => $one->voided_at !== null, 'shared' => $shared,
                ];
            }, $both, $lines),
        ]);
    }

    /** A solution stops counting in the contest, or counts again. It stays among the solutions of its owner. */
    public function void(Request $request, GroupEvent $event, Submission $submission): RedirectResponse
    {
        abort_unless($this->of($event)->whereKey($submission->id)->exists(), 404);
        $request->validate(['voided' => 'required|boolean']);
        $isVoid = $request->boolean('voided');

        if ($isVoid !== ($submission->voided_at !== null)) {
            $submission->forceFill(['voided_at' => $isVoid ? now() : null])->save();
            // The places are counted again
            $event->update(['settled_at' => null]);
            ContestBoard::forget($event->id);
            if ($isVoid) {
                User::find($submission->owner_id)?->notify(new SiteNotification('contest_void', $event->title, "{$event->url()}/submissions", $request->user()));
            }
        }
        if ($event->round === 'qualifier' && $event->championship->settled_at) {
            return back()->with('success', 'Saved. The teams of the final were chosen already: take a team out on the page of the final.');
        }

        return back()->with('success', $isVoid ? 'This solution does not count any more.' : 'This solution counts again.');
    }

    /**
     * What the players of this contest sent in it. A contest of a community also reads what was sent from the page of the
     * problem, and there others solve the same problem at the same time.
     *
     * @return Builder<Submission>
     */
    private function of(GroupEvent $event): Builder
    {
        $players = array_merge(...array_column(app(ContestBoard::class)->sides($event), 'handles'));

        return $event->solutions()->whereIn('owner_id', array_map('strval', $players));
    }
}
