<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveDraftRequest;
use App\Models\ContestTrial;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\ProblemTest;
use App\Models\Tag;
use App\Models\User;
use App\Services\Arena\Languages;
use App\Services\ProblemWriter;
use App\Services\Workshop\DraftCheck;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The workshop: problems that are written in secret, with their tests and the proof that these are good. */
class DraftController extends Controller implements HasMiddleware
{
    /** Who does not prepare the problem is not told that it exists. Only the author changes it. */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            if ($draft = $request->route('draft')) {
                abort_unless($draft->opensFor($request->user()), 404);
                // From now on this person knows it, whatever part of it they read
                $reviewer = $draft->reviewers->find($request->user()->user_handle)?->pivot;
                if ($reviewer && $reviewer->seen_at === null) {
                    $reviewer->update(['seen_at' => now()]);
                }
                $reads = $request->isMethod('GET') || $request->routeIs('workshop.review');
                abort_unless($reads || $draft->author_id === $request->user()->user_handle, 403);
            }

            return $next($request);
        }];
    }

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('workshop/Index', [
            'drafts' => ProblemDraft::openTo($user)->with(['problem', 'reviewers', 'author:user_handle,name'])->latest('updated_at')->get()->map(fn (ProblemDraft $draft) => [
                'id' => $draft->id, 'title' => $draft->problem->title, 'difficulty' => $draft->problem->difficulty,
                'state' => $draft->state(), 'is_secret' => $draft->problem->is_secret,
                'author' => $draft->author_id === $user->user_handle ? null : $draft->author?->name,
                'approvals' => $draft->approvals(), 'updated_at' => $draft->updated_at,
            ]),
            'mayWrite' => ProblemDraft::mayWrite($user),
            'needed' => ProblemDraft::APPROVALS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(ProblemDraft::mayWrite($request->user()), 403);
        $data = $request->validate(['title' => 'required|string|max:150'], ['title.required' => 'Write a title.']);

        $draft = DB::transaction(function () use ($request, $data) {
            $problem = Problem::create([
                // The title would say something in the address of a contest
                'problem_handle' => 'p-'.Str::lower(Str::random(10)),
                'title' => trim($data['title']), 'website' => Problem::OWN_SITE, 'link' => '', 'notes' => '', 'statement' => '', 'testcases' => '[]',
                'timelimit' => '2 Sec', 'memorylimit' => '256 MB', 'type' => 'code', 'details' => [], 'judge' => ['stored' => 0], 'is_secret' => true,
            ]);

            $draft = $problem->draft()->make()->forceFill(['author_id' => $request->user()->user_handle]);
            $draft->save();

            return $draft;
        });

        return to_route('workshop.show', $draft);
    }

    public function show(Request $request, ProblemDraft $draft): Response
    {
        $user = $request->user();
        $problem = $draft->problem;
        $hash = $draft->reviewHash();

        return Inertia::render('workshop/Show', [
            'draft' => fn () => [
                ...$draft->only(['id', 'samples', 'manual', 'script', 'stress', 'programs', 'solutions']),
                ...$problem->only(['title', 'difficulty', 'problem_handle', 'is_secret']),
                'statement' => $problem->statement,
                'tags' => $problem->tags()->pluck('name'),
                'explanation' => $problem->judge['explanation'] ?? '',
                'time_limit' => (string) (float) $problem->timelimit,
                'memory_limit' => (string) (int) $problem->memorylimit,
                'compare' => $problem->details['compare'] ?? 'lines',
            ],
            'author' => $draft->author?->only(['user_handle', 'name']),
            'isAuthor' => $draft->author_id === $user->user_handle,
            'canDelete' => $this->canDelete($draft),
            'state' => $draft->state(),
            'missing' => $draft->missing(),
            'cannotStart' => $draft->cannotStart(),
            'report' => $draft->report ? array_diff_key($draft->report, ['hash' => 0]) + ['old' => $draft->report['hash'] !== $draft->contentHash()] : null,
            'reviewers' => $draft->reviewers->map(fn (User $reviewer) => $reviewer->only(['user_handle', 'name']) + [
                'note' => $reviewer->pivot->note, 'approved' => $reviewer->pivot->approved_hash === $hash, 'approvedOld' => $reviewer->pivot->approved_hash !== null,
            ]),
            'needed' => ProblemDraft::APPROVALS,
            'testers' => ContestTrial::whereNotNull('started_at')->whereHas('event.allProblems', fn ($problems) => $problems->whereKey($problem->id))
                ->with(['user:user_handle,name', 'event', 'tries'])->oldest('started_at')->get()->map(fn (ContestTrial $trial) => [
                    'id' => $trial->id, 'name' => $trial->user->name, 'contest' => $trial->event->title,
                    'cell' => $trial->cells([$problem->id])[0], 'note' => $trial->notes[$problem->id] ?? null,
                ]),
            'contests' => GroupEvent::where('type', 'contest')->whereHas('allProblems', fn ($problems) => $problems->whereKey($problem->id))->with('group:id,name')->get()
                ->map(fn (GroupEvent $event) => $event->only(['id', 'title', 'starts_at']) + ['group' => $event->group?->name, 'url' => $event->url(), 'state' => $event->state()]),
            'languages' => Languages::available(),
            'allTags' => fn () => Tag::has('problems')->orderBy('name')->pluck('name'),
            'most' => ['tests' => DraftCheck::MOST_TESTS, 'least' => DraftCheck::LEAST_TESTS],
        ]);
    }

    public function update(SaveDraftRequest $request, ProblemDraft $draft): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $draft, $data) {
            $before = $draft->contentHash();
            $problem = $draft->problem;
            $problem->update([
                'title' => trim($data['title']), 'statement' => $data['statement'] ?? '', 'difficulty' => $data['difficulty'] ?? null,
                'timelimit' => (float) $data['time_limit'].' Sec', 'memorylimit' => (int) $data['memory_limit'].' MB',
                'details' => $data['compare'] === 'lines' ? [] : ['compare' => $data['compare']],
                // Answers are compared as before until a check of the new way passes
                'judge' => ['explanation' => $data['explanation'] ?? ''] + ($problem->judge ?? [])
                    + ($draft->passed_hash === null ? [] : ['compare' => $problem->details['compare'] ?? 'lines']),
            ]);
            $problem->tags()->sync(array_unique(array_map(fn ($name) => Tag::named($name)->id, $data['tags'] ?? [])));
            $draft->fill($request->draft());
            if ($draft->contentHash() !== $before) {
                // What runs now is about something else
                $draft->forceFill($draft->check_id ? ['check_id' => null, 'report' => null] : []);
            }
            $draft->save();
            $draft->touch();
        });

        return back()->with('success', 'Saved.');
    }

    public function destroy(ProblemDraft $draft): RedirectResponse
    {
        if (! $this->canDelete($draft)) {
            return back()->with('error', 'This problem is in use, so it cannot be deleted.');
        }
        $draft->problem->delete();

        return to_route('workshop.index')->with('success', 'Problem deleted.');
    }

    public function check(ProblemDraft $draft, DraftCheck $check): RedirectResponse
    {
        if ($draft->cannotStart() !== []) {
            throw ValidationException::withMessages(['check' => 'Something is missing before the check can start.']);
        }
        $check->start($draft);

        return back();
    }

    public function stop(ProblemDraft $draft): RedirectResponse
    {
        $draft->forceFill($draft->check_id ? ['check_id' => null, 'report' => null] : [])->save();

        return back();
    }

    /** The start of a test, which is enough to see what went wrong. */
    public function test(ProblemDraft $draft, int $number): JsonResponse
    {
        $samples = count($draft->problem->sampleTests());
        $test = ProblemTest::where('problem_id', $draft->problem_id)->where('position', $number - 1)->orderByDesc('is_new')->first(['input', 'output'])
            ?? ($number <= $samples ? new ProblemTest($draft->problem->sampleTests()[$number - 1]) : abort(404));

        return response()->json(array_map(fn (string $text) => ['text' => mb_substr($text, 0, 5000), 'cut' => mb_strlen($text) > 5000], $test->only(['input', 'output'])));
    }

    /** Puts it among the problems of the site for everybody, without a contest. */
    public function publish(ProblemDraft $draft): RedirectResponse
    {
        $problem = $draft->problem;
        if (! $draft->isChecked()) {
            throw ValidationException::withMessages(['publish' => 'The check must pass first.']);
        }
        if (GroupEvent::where('starts_at', '>', now())->whereHas('allProblems', fn ($problems) => $problems->whereKey($problem->id))->exists()) {
            throw ValidationException::withMessages(['publish' => 'It is in a contest that did not start yet.']);
        }
        // People may have the address already when a contest with it began
        $known = Problem::whereKey($problem->id)->exists();
        $problem->update(['is_secret' => false] + ($known ? [] : ['problem_handle' => ProblemWriter::handle($problem->title)]));

        return to_route('problems.show', $problem)->with('success', 'Everybody can solve it now.');
    }

    private function canDelete(ProblemDraft $draft): bool
    {
        return $draft->problem->submissions()->doesntExist() && DB::table('group_event_problem')->where('problem_id', $draft->problem_id)->doesntExist()
            && DB::table('training_week_problem')->where('problem_id', $draft->problem_id)->doesntExist();
    }
}
