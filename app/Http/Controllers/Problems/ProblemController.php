<?php

namespace App\Http\Controllers\Problems;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

use App\Services\ProblemScraperService;
use App\Support\HtmlSanitizer;

use App\Models\Problem;
use App\Models\Tag;
use App\Models\Submission;

class ProblemController extends Controller
{
    public function index(Request $request)
    {
        $problems = Problem::query();

        if ($request->filled('title')) {
            $problems->where('title', 'like', '%' . $request->title . '%');
        }

        if ($request->has('website') && $request->website !== '') {
            $problems->where('website', $request->website);
        }

        if ($request->filled('tags')) {
            $tags = $request->input('tags', []);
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

        $allTags = Tag::orderBy('name')->get();
        $user = Auth::user();

        // Filter by the user's status in SQL, so pagination counts stay correct
        if ($user && in_array($request->state, ['solved', 'attempted', 'todo'], true)) {
            $mine = fn ($query) => $query->where('owner_id', $user->user_handle);
            $succeeded = fn ($query) => $mine($query)->where('result', 'succeeded');

            match ($request->state) {
                'solved' => $problems->whereHas('submissions', $succeeded),
                'attempted' => $problems->whereHas('submissions', $mine)->whereDoesntHave('submissions', $succeeded),
                'todo' => $problems->whereDoesntHave('submissions', $mine),
            };
        }

        // The list does not show statements or test cases, so they are not loaded
        $problems = $problems
            ->select(['id', 'problem_handle', 'title', 'website', 'link', 'timelimit', 'memorylimit', 'created_at'])
            ->with('tags')->latest()->paginate(10)->withQueryString();

        return Inertia::render('problems/Index', [
            'title' => 'Problems',
            'problems' => $problems,
            'allTags' => $allTags,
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

        return $problems
            ->filter(fn ($problem) => $results->has($problem->id))
            ->mapWithKeys(fn ($problem) => [$problem->problem_handle => [
                'result' => $results[$problem->id]->contains('result', 'succeeded') ? 'solved' : 'attempted',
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

        // "!" escapes LIKE wildcards typed by the user
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return response()->json(
            Problem::whereRaw("(problem_handle LIKE ? ESCAPE '!' OR title LIKE ? ESCAPE '!')", [$like, $like])
                ->orderBy('title')
                ->limit(10)
                ->get(['problem_handle', 'title'])
        );
    }

    public function create()
    {
        return Inertia::render('problems/Create');
    }

    public function store(Request $request, ProblemScraperService $scraper)
    {
        // Validate the input
        $validated = $request->validate([
            'problem-url' => 'required|url',
        ]);

        $url = $validated['problem-url'];
        if (Problem::where('link', $url)->exists()) {
            return back()->withErrors(['problem-url' => 'Problem already exists in the database.']);
        }
        // Scrape the problem
        $scraped = $scraper->fetchProblemData($url);

        // Check structure
        if (
            !$scraped ||
            ($scraped['status'] ?? null) !== 'scraped' ||
            !isset($scraped['problem']['problem_handle'])
        ) {
            return back()->withErrors(['problem-url' => 'Failed to fetch problem data.']);
        }
        /*
        Scrapper response
        {
            'status': 'scraped',
            'problem': 
                {
                    'problem_handle': string,
                    'link': string url ,
                    'website': 'HackerEarth',
                    'title': string,
                    'timelimit': string(number + " Sec"),
                    'memorylimit':  string(number + " MB"),
                    'statement': string,
                    'testcases': string,
                    'notes': string
                },
            'tags': [tag1, tag2, tag3]
        }
        */

        // Store scraped data
        $problemData = $scraped['problem'];
        $problemHandle = $problemData['problem_handle'];
        $tagsArray = $scraped['tags'];

        // Check for duplicates
        if (Problem::where('problem_handle', $problemHandle)->exists()) {
            return back()->withErrors(['problem-url' => 'Problem already exists in the database.']);
        }

        // Save the new problem
        $problem = Problem::create([
            'problem_handle' => $problemHandle,
            'link'           => $problemData['link'],
            'website'        => $problemData['website'] ?? null,
            'title'          => $problemData['title'],
            'timelimit'      => $problemData['timelimit'],
            'memorylimit'    => $problemData['memorylimit'],
            'statement'      => $problemData['statement'],
            'testcases'      => json_encode($problemData['testcases']), // NEEDED // review this 
            'notes'          => $problemData['notes'] ?? null,
        ]);

        // Create or get tags
        $tags = collect($tagsArray)->map(function ($name) {
            return Tag::firstOrCreate(['name' => $name])->id;
        });

        // Sync with problem
        $problem->tags()->sync($tags);



        // NEEDED // Save tags if your model supports it (e.g., via taggable or pivot table)
        // Example: $problem->tags()->createMany($scraped['tags']);

        return redirect()->route('problems.show', $problemHandle)
            ->with('success', 'Problem created successfully.');

        // return redirect()->route('problems.index')->with('success', 'Problem created successfully.');

    }

    public function show(Problem $problem, HtmlSanitizer $sanitizer)
    {

        // Explicitly find the problem by problem_handle
        $problem = Problem::where('problem_handle', $problem->problem_handle)
            ->with([
                'tags',
                'submissions' => fn ($query) => $query
                    ->select(['id', 'problem_id', 'owner_id', 'result', 'language', 'created_at'])
                    ->latest('id')->limit(5),
                'submissions.owner:user_handle,name',
            ])
            ->withCount('submissions')
            ->firstOrFail();

        // Scraped HTML is rendered as-is by the page, so it must be made safe here
        $problem->statement = $sanitizer->clean($problem->statement);
        $problem->notes = $sanitizer->clean($problem->notes);


        $user = Auth::user();

        // Get user's submission status for this problem
        $userSubmission = null;
        if ($user) {
            $userSubmission = Submission::where('owner_id', $user->user_handle)
                ->where('problem_id', $problem->problem_handle)
                ->with('owner')
                ->latest()
                ->first();
        }

        return Inertia::render('problems/Show', [
            'problem' => $problem,
            'userSubmission' => $userSubmission,
        ]);



    }
}
