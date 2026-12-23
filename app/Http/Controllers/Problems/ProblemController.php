<?php

namespace App\Http\Controllers\Problems;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

use App\Services\HackerEarthImporter;
use App\Services\Sources\ProblemCatalog;
use App\Support\HtmlSanitizer;
use App\Support\Like;
use App\Support\Markdown;

use App\Models\LinkedAccount;
use App\Models\ExternalProblem;
use App\Models\Problem;
use App\Models\ProblemReview;
use App\Models\Tag;
use App\Models\Submission;

class ProblemController extends Controller
{
    public function index(Request $request)
    {
        $problems = Problem::query();

        if ($request->filled('title')) {
            Like::any($problems, ['title', 'problem_handle'], $request->string('title'));
        }

        if ($request->has('website') && $request->website !== '') {
            $problems->where('website', $request->website);
        }

        if (in_array($request->difficulty, Problem::DIFFICULTIES, true)) {
            $problems->where('difficulty', $request->difficulty);
        } elseif ($request->difficulty === 'unknown') {
            $problems->whereNull('difficulty');
        }

        if ($request->filled('tags')) {
            $tags = array_map('intval', (array) $request->input('tags'));
            $matchAll = $request->boolean('match_all_tags');

            if ($matchAll) {
                // Match all selected tags (AND)
                $problems->whereHas('tags', function ($query) use ($tags) {
                    $query->whereIn('tags.id', $tags);
                }, '=', count($tags));
            } else {
                // Match any selected tag (OR)
                $problems->whereHas('tags', function ($query) use ($tags) {
                    $query->whereIn('tags.id', $tags);
                });
            }
        }

        if (in_array($request->type, Problem::TYPES, true)) {
            $problems->where('type', $request->type);
        }

        $allTags = Tag::orderBy('name')->get();
        $user = Auth::user();

        // Filter by the user's status in SQL, so pagination counts stay correct
        if ($user && in_array($request->state, ['solved', 'attempted', 'todo'], true)) {
            $mine = fn ($query) => $query->where('owner_id', $user->user_handle);
            $succeeded = fn ($query) => $mine($query)->where('result', 'succeeded');

            $elsewhere = fn ($query) => $query->where('user_id', $user->user_handle);

            match ($request->state) {
                'solved' => $problems->where(fn ($either) => $either->whereHas('submissions', $succeeded)->orWhereHas('external.solves', $elsewhere)),
                'attempted' => $problems->whereHas('submissions', $mine)->whereDoesntHave('submissions', $succeeded),
                'todo' => $problems->whereDoesntHave('submissions', $mine)->whereDoesntHave('external.solves', $elsewhere),
            };
        }

        // The list does not show statements or test cases, so they are not loaded
        $problems = $problems
            ->select(['id', 'problem_handle', 'title', 'website', 'link', 'difficulty', 'type', 'created_at'])
            // The text of these is on their own site, so the ones that are complete here come first
            ->selectRaw("coalesce(statement, '') = '' as read_elsewhere")->withCasts(['read_elsewhere' => 'boolean'])
            ->with('tags')->orderBy('read_elsewhere')->latest()->latest('id')->paginate(20)->withQueryString();

        return Inertia::render('problems/Index', [
            'problems' => $problems,
            'allTags' => $allTags,
            'websites' => Problem::distinct()->orderBy('website')->pluck('website'),
            'filters' => [
                'title' => $request->string('title'),
                'website' => $request->string('website'),
                'difficulty' => $request->string('difficulty'),
                'state' => $request->string('state'),
                'type' => $request->string('type'),
                'tags' => array_map('intval', (array) $request->input('tags', [])),
                'match_all_tags' => $request->boolean('match_all_tags'),
            ],
            'userSubmissions' => $user ? $this->statusByHandle($problems->getCollection(), $user->user_handle) : [],
        ]);
    }

    /**
     * Best status of each problem for one user, keyed by problem handle.
     * Problems without submissions are left out (the page shows them as "todo").
     */
    private function statusByHandle($problems, string $userHandle): array
    {
        $results = Submission::where('owner_id', $userHandle)
            ->whereIn('problem_id', $problems->pluck('id'))
            ->get(['problem_id', 'result'])
            ->groupBy('problem_id');

        $elsewhere = ExternalProblem::whereIn('problem_id', $problems->pluck('id'))
            ->whereHas('solves', fn ($solves) => $solves->where('user_id', $userHandle))->pluck('problem_id')->flip();

        return $problems
            ->filter(fn ($problem) => $results->has($problem->id) || $elsewhere->has($problem->id))
            ->mapWithKeys(fn ($problem) => [$problem->problem_handle => [
                'result' => $elsewhere->has($problem->id) || $results[$problem->id]->contains('result', 'succeeded') ? 'solved' : 'attempted',
            ]])
            ->all();
    }


    /**
     * Suggestions for the "add problem" forms.
     */
    public function search(Request $request)
    {
        $term = trim($request->string('q'));

        if ($term === '') {
            return response()->json([]);
        }

        return response()->json(
            Like::any(Problem::query(), ['problem_handle', 'title'], $term)
                ->orderBy('title')
                ->limit(10)
                ->get(['problem_handle', 'title'])
        );
    }

    /** Adds a problem from its link on another site. */
    public function store(Request $request, HackerEarthImporter $importer, ProblemCatalog $catalog)
    {
        $url = $request->validate(['problem-url' => 'required|url'])['problem-url'];

        if ($known = ProblemCatalog::parse($url)) {
            $external = $catalog->find(...$known);

            return $external
                ? redirect()->route('problems.show', $catalog->add($external))->with('success', 'Problem added.')
                : back()->withErrors(['problem-url' => 'This problem is not in our list of that site yet.']);
        }

        $handle = HackerEarthImporter::handle($url);

        if ($handle === null) {
            return back()->withErrors(['problem-url' => 'Enter the link of a problem on one of these sites.']);
        }

        if (Problem::where('problem_handle', $handle)->exists()) {
            return back()->withErrors(['problem-url' => 'Problem already exists in the database.']);
        }

        try {
            $imported = $importer->fetch($url);
        } catch (\Exception $e) {
            Log::warning('Problem import failed', ['url' => $url, 'error' => $e->getMessage()]);

            return back()->withErrors(['problem-url' => 'Could not read this problem from HackerEarth. Check the link and try again.']);
        }

        $problem = Problem::create($imported['problem']);
        $problem->tags()->sync(array_unique(array_map(fn ($name) => Tag::named($name)->id, $imported['tags'])));

        ExternalProblem::where(['website' => 'HackerEarth', 'code' => $handle])->update(['problem_id' => $problem->id]);

        return redirect()->route('problems.show', $handle)->with('success', 'Problem created successfully.');
    }

    /** For staff, when the source does not say how hard a problem is or says it wrong. */
    public function setDifficulty(Request $request, Problem $problem)
    {
        $problem->update($request->validate(['difficulty' => ['present', 'nullable', Rule::in(Problem::DIFFICULTIES)]]));

        return back()->with('success', 'Difficulty saved.');
    }

    public function show(Problem $problem, HtmlSanitizer $sanitizer)
    {

        // Explicitly find the problem by problem_handle
        $problem = Problem::where('problem_handle', $problem->problem_handle)
            ->with([
                'tags',
                'submissions' => fn ($query) => $query
                    ->select(['id', 'problem_id', 'owner_id', 'status', 'result', 'language', 'created_at'])
                    ->latest('id')->limit(5),
                'submissions.owner:user_handle,name',
            ])
            ->withCount('submissions')
            ->firstOrFail();

        // Rendered as-is by the page, so it must be made safe here. Ours is Markdown, the rest is scraped HTML.
        $problem->statement = $problem->isOwn() ? Markdown::html($problem->statement) : $sanitizer->clean($problem->statement);
        $problem->notes = $sanitizer->clean($problem->notes);


        $user = Auth::user();

        $mine = $user
            ? Submission::where('owner_id', $user->user_handle)->where('problem_id', $problem->id)->latest('id')->limit(10)->get()
            : collect();
        $last = $mine->first();
        $solved = $user && Submission::where('owner_id', $user->user_handle)->where('problem_id', $problem->id)
            ->where('status', 'done')->where('result', 'succeeded')->exists();
        $review = $solved ? ProblemReview::firstWhere(['user_id' => $user->user_handle, 'problem_id' => $problem->id]) : null;

        $external = $problem->external;
        $elsewhere = $external && $user ? $external->solves()->where('user_id', $user->user_handle)->first() : null;

        // Its sync can show that this problem was solved
        $canSync = in_array($external?->website, LinkedAccount::LISTS_SOLVED, true);
        $account = $canSync && $user ? LinkedAccount::firstWhere(['user_id' => $user->user_handle, 'website' => $external->website]) : null;
        $account = $account?->proven() ? $account : null;

        return Inertia::render('problems/Show', [
            'problem' => $problem,
            'samples' => $problem->sampleTests(),
            'hiddenTests' => count($problem->hiddenTests()),
            'judgeable' => $problem->canBeJudged(),
            'languages' => $problem->languages(),
            'limits' => $problem->isQuiz() ? null : array_map($problem->limits(...), array_combine($problem->languages(), $problem->languages())),
            'own' => $problem->isOwn(),
            // Read and solved on another site
            'external' => $external ? [
                'id' => $external->id,
                'rating' => $external->rating,
                'solved' => (bool) $elsewhere,
                'verified' => (bool) $elsewhere?->verified,
                'canSync' => $canSync,
                'submitUrl' => $external->submitUrl(),
                'account' => $account?->only(['handle', 'status']),
            ] : null,
            // It would give the answer away
            'explanation' => $solved && ($problem->judge['explanation'] ?? '') !== '' ? Markdown::html($problem->judge['explanation']) : null,
            'userSubmission' => $last ? $last->only([
                'id', 'status', 'result', 'oj_response', 'judge_results', 'language', 'code', 'hint_status',
            ]) + ['hint' => $last->ai_response, 'standing' => $last->standing()] : null,
            // Null until the user has solved the problem
            'review' => $solved ? ['due_on' => $review?->due_on?->toDateString(), 'is_due' => (bool) $review?->isDue()] : null,
            'mySubmissions' => $mine->map->only(['id', 'status', 'result', 'created_at']),
        ]);
    }
}
