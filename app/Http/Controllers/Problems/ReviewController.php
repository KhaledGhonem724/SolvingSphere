<?php

namespace App\Http\Controllers\Problems;

use App\Http\Controllers\Controller;
use App\Models\Problem;
use App\Models\ProblemReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function store(Request $request, Problem $problem): RedirectResponse
    {
        $handle = $request->user()->user_handle;
        abort_unless($problem->submissions()->where('owner_id', $handle)->where('status', 'done')->where('result', 'succeeded')->exists(), 403);

        // A problem already waiting for its review keeps its date
        if (! ProblemReview::where(['user_id' => $handle, 'problem_id' => $problem->id])->whereNotNull('due_on')->exists()) {
            ProblemReview::start($handle, $problem->id);
        }

        return back()->with('success', 'This problem will come back for review.');
    }

    public function destroy(Request $request, Problem $problem): RedirectResponse
    {
        ProblemReview::where(['user_id' => $request->user()->user_handle, 'problem_id' => $problem->id])->update(['due_on' => null]);

        return back()->with('success', 'You will not be asked to review this problem.');
    }
}
