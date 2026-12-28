<?php

namespace App\Http\Controllers\Groups;

use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** What the forms of assignments, contests and training weeks have in common: times, and a list of problems. */
trait ReadsSchedules
{
    private const PROBLEM_MESSAGES = [
        'problems.*.exists' => 'Problem does not exist in the database.',
        'problems.*.distinct' => 'A problem is in the list twice.',
    ];

    /** The browser sends UTC; the database keeps the site's own time zone. */
    private function siteTime(string $time): Carbon
    {
        return Carbon::parse($time)->setTimezone(config('app.timezone'));
    }

    /**
     * Refuses problems whose result nobody would ever know. Only a contest takes secret problems: from those who prepare
     * them, and those that are in it already.
     *
     * @param  list<string>  $handles
     * @param  ?User  $coach  Who makes a contest
     * @param  ?GroupEvent  $contest  As it is now
     * @return array<int, array{position: int}> by problem id
     */
    private function problemOrder(array $handles, ?User $coach = null, ?GroupEvent $contest = null): array
    {
        $problems = Problem::whereIn('problem_handle', $handles)->get()->keyBy('problem_handle');
        $hidden = array_diff($handles, $problems->keys()->all());
        if ($coach && $hidden !== []) {
            $inside = $contest?->allProblems()->pluck('problems.id') ?? collect();
            $secret = Problem::withoutGlobalScope(Problem::VISIBLE)->whereIn('problem_handle', $hidden)->where(fn (Builder $either) => $either
                ->whereIn('id', $inside)->orWhereHas('draft', fn ($draft) => $draft->openTo($coach)))->with('draft.reviewers')->get();
            if ($secret->first(fn (Problem $problem) => ! $inside->contains($problem->id) && ! $problem->draft->isChecked())) {
                throw ValidationException::withMessages(['problems' => 'One of the secret problems did not pass its check yet. Run the check in the workshop first.']);
            }
            $problems = $problems->union($secret->keyBy('problem_handle'));
        }
        // The same words as for a handle that nobody has
        if ($problems->count() < count($handles)) {
            throw ValidationException::withMessages(['problems' => self::PROBLEM_MESSAGES['problems.*.exists']]);
        }
        if ($problems->first(fn (Problem $problem) => ! $problem->canBeJudged() && ! $problem->isJudgedThere())) {
            throw ValidationException::withMessages(['problems' => 'We cannot know the result of one of these problems, so it cannot be used here.']);
        }

        $order = [];
        foreach (array_values($handles) as $position => $handle) {
            $order[$problems[$handle]->id] = ['position' => $position];
        }

        return $order;
    }
}
