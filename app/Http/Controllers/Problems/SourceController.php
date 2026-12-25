<?php

namespace App\Http\Controllers\Problems;

use App\Http\Controllers\Controller;
use App\Jobs\SyncLinkedAccount;
use App\Models\LinkedAccount;
use App\Models\ExternalProblem;
use App\Models\ExternalSolve;
use App\Models\Problem;
use App\Services\Sources\CodeforcesArchive;
use App\Services\Sources\ProblemCatalog;
use App\Support\Like;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Problems on other sites: search them, add them here, and mark the solved ones. */
class SourceController extends Controller
{
    public function index(Request $request, ProblemCatalog $catalog, CodeforcesArchive $archive)
    {
        $user = $request->user()->user_handle;
        $website = in_array($request->website, ProblemCatalog::SEARCHABLE, true) ? $request->website : ProblemCatalog::SEARCHABLE[0];
        $filters = ['website' => $website] + array_map(
            fn ($value) => is_string($value) ? mb_substr($value, 0, 100) : '',
            ['title' => $request->title, 'difficulty' => $request->difficulty, 'tag' => $request->tag, 'state' => $request->state],
        );
        $mine = fn ($solves) => $solves->where('user_id', $user);

        $problems = ExternalProblem::where('website', $website)
            ->when($filters['title'] !== '', fn ($query) => Like::any($query, ['title', 'code'], $filters['title']))
            ->when(in_array($filters['difficulty'], Problem::DIFFICULTIES, true), fn ($query) => $query->where('difficulty', $filters['difficulty']))
            ->when($filters['difficulty'] === 'unknown', fn ($query) => $query->whereNull('difficulty'))
            // As it is written in the JSON list, with its quotes, so "trees" does not find "binary trees"
            ->when($filters['tag'] !== '', fn ($query) => Like::any($query, ['tags'], json_encode($filters['tag'])))
            ->when($filters['state'] === 'solved', fn ($query) => $query->whereHas('solves', $mine))
            ->when($filters['state'] === 'todo', fn ($query) => $query->whereDoesntHave('solves', $mine))
            ->with(['problem:id,problem_handle', 'solves' => $mine])
            // The others give us the text when a problem is added
            ->when($website === 'Codeforces', fn ($query) => $query->readyFirst($archive->codes()))
            // The easiest first, and the newest of the same rating
            ->orderByRaw('rating IS NULL')->orderBy('rating')
            // HackerEarth has levels and no ratings
            ->when($website === 'HackerEarth', fn ($query) => $query->orderByRaw("CASE difficulty WHEN 'easy' THEN 1 WHEN 'medium' THEN 2 WHEN 'hard' THEN 3 ELSE 4 END"))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (ExternalProblem $problem) => $problem->only(['id', 'code', 'title', 'link', 'difficulty', 'rating']) + [
                'tags' => $problem->tags ?? [],
                'ready' => (bool) ($problem->ready ?? true),
                'handle' => $problem->problem?->problem_handle,
                'solved' => $problem->solves->isNotEmpty(),
            ]);

        return Inertia::render('problems/Sources', [
            'problems' => $problems,
            'filters' => $filters,
            'websites' => ProblemCatalog::SEARCHABLE,
            'tags' => fn () => $catalog->tags($website),
            'accounts' => fn () => LinkedAccount::overview($user),
        ]);
    }

    /** Adds a problem that was found in the search. */
    public function store(ExternalProblem $external, ProblemCatalog $catalog)
    {
        $problem = $catalog->add($external);

        return to_route('problems.show', $problem)->with(...ProblemController::added($problem));
    }

    /** Where the button in the browser of the user sends them, with the problem after the # of the address. */
    public function browser()
    {
        return Inertia::render('problems/FromBrowser');
    }

    /** Keeps a problem that the user has open on another site. */
    public function receive(Request $request, ProblemCatalog $catalog)
    {
        $data = $request->validate(['url' => 'required|string|url:http,https|max:500', 'title' => 'nullable|string|max:500', 'html' => 'nullable|string|max:1500000']);

        if (! ProblemCatalog::parse($data['url'])) {
            return back()->withErrors(['url' => 'Open the page of one problem, then press the button.']);
        }
        $problem = $catalog->fromBrowser($data['url'], $data['html'] ?? '', $data['title'] ?? '', $request->user());

        return $problem
            ? to_route('problems.show', $problem)->with(...ProblemController::added($problem))
            : back()->withErrors(['url' => 'The text of the problem was not on that page. Wait until it is shown there, then press the button again.']);
    }

    public function solve(Request $request, ExternalProblem $external)
    {
        // A verified one stays as it is
        ExternalSolve::insertOrIgnore(['user_id' => $request->user()->user_handle, 'external_problem_id' => $external->id, 'verified' => false, 'solved_at' => now()]);

        return back();
    }

    public function unsolve(Request $request, ExternalProblem $external)
    {
        ExternalSolve::where(['user_id' => $request->user()->user_handle, 'external_problem_id' => $external->id, 'verified' => false])->delete();

        return back();
    }

    /** Keeps the name of an account. The second time, it checks that the account belongs to the user and reads it. */
    public function link(Request $request)
    {
        $data = $request->validate(['website' => ['required', Rule::in(array_keys(LinkedAccount::HANDLES))], 'handle' => 'required|string|max:50']);
        if (! preg_match(LinkedAccount::HANDLES[$data['website']], $data['handle'])) {
            return back()->withErrors(['handle' => 'This is not a user name of that site.']);
        }

        $account = LinkedAccount::firstOrNew(['user_id' => $request->user()->user_handle, 'website' => $data['website']]);
        if ($account->handle !== $data['handle']) {
            if ($account->exists) {
                $account->solves()->delete();
            }
            // The page now shows the code that proves it
            $account->fill(['handle' => $data['handle'], 'status' => 'unproven', 'error' => null, 'cursor' => 0, 'synced_at' => null, 'profile' => null])->save();

            return back();
        }
        if ($account->status === 'waiting' && $account->updated_at?->gt(now()->subMinutes(10))) {
            return back();
        }
        $account->fill(['status' => 'waiting', 'error' => null])->save();
        $account->touch();
        SyncLinkedAccount::dispatch($account, $account->handle);

        return back();
    }

    public function unlink(Request $request, string $website)
    {
        $account = LinkedAccount::where(['user_id' => $request->user()->user_handle, 'website' => $website])->firstOrFail();
        $account->solves()->delete();
        $account->delete();

        return back()->with('success', 'Account removed.');
    }
}
