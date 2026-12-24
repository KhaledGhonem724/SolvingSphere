<?php

namespace App\Http\Controllers\Groups;

use App\Models\Problem;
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
     * Refuses problems whose result nobody would ever know.
     *
     * @param  list<string>  $handles
     * @return array<int, array{position: int}> by problem id
     */
    private function problemOrder(array $handles): array
    {
        $problems = Problem::whereIn('problem_handle', $handles)->get()->keyBy('problem_handle');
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
