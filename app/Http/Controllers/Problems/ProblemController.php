<?php

namespace App\Http\Controllers\Problems;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

use App\Services\Sources\ProblemCatalog;
use App\Services\Sources\StatementReader;
use App\Support\HtmlSanitizer;
use App\Support\Like;
use App\Support\Markdown;

use App\Models\LinkedAccount;
use App\Models\ExternalProblem;
use App\Models\Problem;
use App\Models\ProblemReview;
use App\Models\Tag;
use App\Models\Submission;
use App\Models\User;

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
            $problems->inState($user, $request->state);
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
    /** Problems to choose from for a sheet, a week or a contest. With "handles" it gives just those, for a list that is there already. */
    public function pick(Request $request)
    {
        $data = $request->validate([
            'q' => 'nullable|string|max:200',
            'difficulty' => ['nullable', Rule::in(Problem::DIFFICULTIES)],
            'tag' => 'nullable|integer',
            'todo' => 'nullable|boolean',
            'judged' => 'nullable|boolean',
            'handles' => 'nullable|array|max:100',
            'handles.*' => 'string|max:255',
        ]);
        $user = $request->user();

        $problems = Problem::query()->select(['id', 'problem_handle', 'title', 'website', 'difficulty'])
            ->when($data['handles'] ?? null, fn ($query, $handles) => $query->whereIn('problem_handle', $handles))
            ->when(trim($data['q'] ?? ''), fn ($query, $term) => Like::any($query, ['title', 'problem_handle'], $term))
            ->when($data['difficulty'] ?? null, fn ($query, $difficulty) => $query->where('difficulty', $difficulty))
            ->when($data['tag'] ?? null, fn ($query, $tag) => $query->whereHas('tags', fn ($tags) => $tags->where('tags.id', $tag)))
            ->when($data['todo'] ?? false, fn ($query) => $query->inState($user, 'todo'))
            ->when($data['judged'] ?? false, fn ($query) => $query->withResult())
            ->orderBy('title')->orderBy('id')->simplePaginate(isset($data['handles']) ? 100 : 12);
        $states = $this->statusByHandle($problems->getCollection(), $user->user_handle);

        return response()->json([
            'problems' => $problems->getCollection()->map(fn (Problem $problem) => $problem->only(['problem_handle', 'title', 'website', 'difficulty'])
                + ['state' => $states[$problem->problem_handle]['result'] ?? null]),
            'more' => $problems->hasMorePages(),
        ]);
    }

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
    public function store(Request $request, ProblemCatalog $catalog)
    {
        $url = $request->validate(['problem-url' => 'required|string|url:http,https|max:500'])['problem-url'];

        if (! ProblemCatalog::parse($url)) {
            return back()->withErrors(['problem-url' => 'Enter the link of a problem on one of these sites.']);
        }
        $problem = $catalog->fromLink($url);

        return $problem
            ? to_route('problems.show', $problem)->with(...self::added($problem))
            : back()->withErrors(['problem-url' => 'Could not read this problem from its site. Check the link and try again.']);
    }

    /** @return array{string, string} What to tell the user about a problem that was just added */
    public static function added(Problem $problem): array
    {
        if (self::needsBrowser($problem)) {
            // Not a failure: the page of the problem shows how to go on
            return ['success', 'Problem added. The steps below bring its text.'];
        }

        return ProblemCatalog::canComplete($problem) ? ['error', 'The problem was added with its link only, because its site did not let us read the text.'] : ['success', 'Problem added.'];
    }

    /** Its text is missing, and only a person can open its page. */
    private static function needsBrowser(Problem $problem): bool
    {
        return trim($problem->statement) === '' && in_array($problem->website, StatementReader::FROM_BROWSER, true);
    }

    /** Brings the text of a problem that was added without it. */
    public function complete(Problem $problem, ProblemCatalog $catalog)
    {
        return $catalog->complete($problem)
            ? back()->with('success', 'The problem is complete now.')
            : back()->with('error', self::needsBrowser($problem) ? 'The other site still does not let us read it. The steps below bring its text.' : 'The other site did not let us read the problem. Try again later.');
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
                    ->withoutHidden(Auth::user())->latest('id')->limit(5),
                'submissions.owner:user_handle,name',
            ])
            ->withCount('submissions')
            ->firstOrFail();

        $canComplete = ProblemCatalog::canComplete($problem);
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

        // Its list of solved problems can show that this one was solved
        $canSync = in_array($external?->website, LinkedAccount::LISTS_SOLVED, true);
        $account = $external && $user && $problem->isJudgedThere() ? LinkedAccount::firstWhere(['user_id' => $user->user_handle, 'website' => $external->website]) : null;
        $account = $account?->proven() ? $account : null;

        return Inertia::render('problems/Show', [
            'problem' => $problem,
            'samples' => $problem->sampleTests(),
            'hiddenTests' => count($problem->hiddenTests()),
            'judgeable' => $problem->canBeJudged(),
            'languages' => $problem->languages(),
            'fromBrowser' => self::needsBrowser($problem),
            'limits' => $problem->isQuiz() || ! $problem->isOwn() ? null : array_map($problem->limits(...), array_combine($problem->languages(), $problem->languages())),
            'own' => $problem->isOwn(),
            'canComplete' => $canComplete,
            // Whose browser the text came from, when we could not read it ourselves
            'broughtBy' => ($by = $problem->judge['brought_by'] ?? null) ? User::find($by)?->name ?? $by : null,
            // How the text was written in the archive that it came from
            'archive' => $problem->judge['archive'] ?? null,
            // Judged on another site
            'external' => $external ? [
                'id' => $external->id,
                'rating' => $external->rating,
                'solved' => (bool) $elsewhere,
                'verified' => (bool) $elsewhere?->verified,
                'canSync' => $canSync,
                'givesResult' => $problem->isJudgedThere(),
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
