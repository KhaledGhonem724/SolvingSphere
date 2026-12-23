<?php

namespace App\Http\Controllers\Problems;

use App\Http\Controllers\Controller;
use App\Jobs\SyncLinkedAccount;
use App\Models\LinkedAccount;
use App\Models\ExternalProblem;
use App\Models\ExternalSolve;
use App\Models\Problem;
use App\Services\Sources\ProblemCatalog;
use App\Support\Like;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use RuntimeException;

/** Problems on other sites: search them, add them here, and mark the solved ones. */
class SourceController extends Controller
{
    public function index(Request $request, ProblemCatalog $catalog)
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
            // The easiest first, and the newest of the same rating
            ->orderByRaw('rating IS NULL')->orderBy('rating')
            // HackerEarth has levels and no ratings
            ->when($website === 'HackerEarth', fn ($query) => $query->orderByRaw("CASE difficulty WHEN 'easy' THEN 1 WHEN 'medium' THEN 2 WHEN 'hard' THEN 3 ELSE 4 END"))
            ->orderByDesc('id')
            ->paginate(20)->withQueryString()
            ->through(fn (ExternalProblem $problem) => $problem->only(['id', 'code', 'title', 'link', 'difficulty', 'rating']) + [
                'tags' => $problem->tags ?? [],
                'handle' => $problem->problem?->problem_handle,
                'solved' => $problem->solves->isNotEmpty(),
            ]);

        return Inertia::render('problems/Sources', [
            'problems' => $problems,
            'filters' => $filters,
            'websites' => ProblemCatalog::SEARCHABLE,
            'tags' => fn () => $catalog->tags($website),
            'accounts' => fn () => $this->accounts($user),
        ]);
    }

    /** Adds a problem that was found in the search. */
    public function store(ExternalProblem $external, ProblemCatalog $catalog)
    {
        try {
            return to_route('problems.show', $catalog->add($external))->with('success', 'Problem added.');
        } catch (RuntimeException|HttpClientException $e) {
            Log::warning('Problem import failed', ['url' => $external->link, 'error' => $e->getMessage()]);

            return back()->with('error', 'The other site did not answer. Try again later.');
        }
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

    /** Links an account, or reads a linked one again. */
    public function link(Request $request)
    {
        $data = $request->validate(['website' => ['required', Rule::in(array_keys(LinkedAccount::HANDLES))], 'handle' => 'required|string|max:50']);
        if (! preg_match(LinkedAccount::HANDLES[$data['website']], $data['handle'])) {
            return back()->withErrors(['handle' => 'This is not a user name of that site.']);
        }

        $account = LinkedAccount::firstOrNew(['user_id' => $request->user()->user_handle, 'website' => $data['website']]);
        if ($account->exists && $account->handle !== $data['handle']) {
            $account->solves()->delete();
            $account->fill(['cursor' => 0, 'synced_at' => null]);
        } elseif ($account->status === 'waiting' && $account->updated_at?->gt(now()->subMinutes(10))) {
            return back();
        }
        $account->fill(['handle' => $data['handle'], 'status' => 'waiting', 'error' => null])->save();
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

    private function accounts(string $user): array
    {
        $linked = LinkedAccount::where('user_id', $user)->get()->keyBy('website');

        return array_map(function ($website) use ($linked) {
            $account = $linked->get($website);

            return ['website' => $website] + ($account
                ? $account->only(['handle', 'status', 'error', 'synced_at']) + ['solved' => $account->solves()->count()]
                : ['handle' => null, 'status' => null, 'error' => null, 'synced_at' => null, 'solved' => 0]);
        }, array_keys(LinkedAccount::HANDLES));
    }
}
