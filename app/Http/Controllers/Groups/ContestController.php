<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\ContestTeam;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use App\Services\ContestBoard;
use App\Support\Markdown;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The pages of a contest: its problems, the scoreboard, the solutions of one side, and the screen for the hall. */
class ContestController extends Controller implements HasMiddleware
{
    public function __construct(private ContestBoard $board) {}

    /** Assignments have one page only. */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless($request->route('event')->type === 'contest', 404);

            return $next($request);
        }];
    }

    public function show(Request $request, Group $group, GroupEvent $event): Response
    {
        $user = $request->user();
        $isCoach = $user->can('coach', $group);
        $entry = $event->entryOf($user);
        $team = $event->for_teams ? Team::of($group, $user->user_handle) : null;

        return Inertia::render('contests/Show', [
            'contest' => fn () => $this->frame($request, $event),
            'html' => Markdown::html($event->description),
            'teams' => $event->for_teams ? $event->entries()->with('players:user_handle,name')->orderBy('name')->get()->map(fn (ContestTeam $row) => [
                'id' => $row->id, 'team_id' => $row->team_id, 'name' => $row->name, 'players' => $row->players->map->only(['user_handle', 'name']),
            ]) : [],
            'entry' => $entry?->id,
            // The teams that this person may enter: a captain the own team, a coach all of them
            'choices' => $event->for_teams && $this->canEnter($event, $isCoach)
                ? ($isCoach ? $group->teams()->orderBy('name')->get() : collect([$team])->filter(fn ($mine) => $mine?->captain_id === $user->user_handle))
                    ->map(fn (Team $choice) => $choice->only(['id', 'name']) + ['people' => $choice->members->map(fn (User $person) => $person->only(['user_handle', 'name'])
                        + ['reserve' => (bool) $person->pivot->is_reserve])])->values() : [],
            'hasTeam' => $team !== null,
        ]);
    }

    public function scoreboard(Request $request, Group $group, GroupEvent $event): Response
    {
        // Coaches see what everybody sees until they ask for more: their screen may be on the wall
        $real = $event->isFrozen() && $request->boolean('real') && $request->user()->can('coach', $group);

        return Inertia::render('contests/Scoreboard', [
            'contest' => fn () => $this->frame($request, $event),
            'rows' => fn () => $event->state() === 'upcoming' ? [] : $this->board->rows($event, $real),
            'real' => $real,
        ]);
    }

    /** For the projector. It shows no more than the public scoreboard, and at the end a coach shows the hidden results one by one. */
    public function screen(Request $request, Group $group, GroupEvent $event): Response
    {
        return Inertia::render('contests/Screen', [
            'contest' => fn () => $this->frame($request, $event),
            'rows' => fn () => $event->state() === 'upcoming' ? [] : $this->board->rows($event),
            'steps' => $event->state() === 'ended' && $request->user()->can('coach', $group) ? $this->board->reveal($event) : [],
        ]);
    }

    public function problem(Request $request, Group $group, GroupEvent $event, Problem $problem): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $this->showsProblems($event, $user->can('coach', $group))) {
            return redirect($event->url());
        }
        // After the contest it is a problem like others, and problems of other sites need more than fits here
        if ($event->state() === 'ended' || ! $problem->isOwn()) {
            return to_route('problems.show', $problem);
        }

        $side = $event->side($user);
        $tries = fn () => $this->tries($event)->where('problem_id', $problem->id)->whereIn('owner_id', $side);

        return Inertia::render('contests/Problem', [
            'contest' => fn () => $this->frame($request, $event),
            'problem' => fn () => $problem->only(['problem_handle', 'title', 'type', 'details']) + [
                'html' => Markdown::html($problem->statement),
                'samples' => $problem->sampleTests(),
                'hiddenTests' => $problem->countHiddenTests(),
                'languages' => $problem->languages(),
                'limits' => $problem->isQuiz() ? null : array_map($problem->limits(...), array_combine($problem->languages(), $problem->languages())),
            ],
            // Somebody on my side knew it before the others
            'insider' => array_intersect($side, ProblemDraft::insiders([$problem->id])[$problem->id] ?? []) !== [],
            'last' => fn () => $tries()->where('owner_id', $user->user_handle)->latest('id')->first()
                ?->only(['id', 'status', 'result', 'oj_response', 'judge_results', 'language', 'code', 'hint_status']),
            'tries' => fn () => $tries()->with('owner:user_handle,name')->latest('id')->limit(20)->get()->map($this->row($event)),
        ]);
    }

    /** What my side sent. Coaches see all the solutions of the contest, the last ones first. */
    public function submissions(Request $request, Group $group, GroupEvent $event): Response
    {
        $isCoach = $request->user()->can('coach', $group);
        $people = $isCoach
            ? ($event->for_teams ? DB::table('contest_players')->where('group_event_id', $event->id)->select('user_id')
                : DB::table('group_members')->where('group_id', $group->id)->where('status', 'active')->select('user_id'))
            : $event->side($request->user());

        return Inertia::render('contests/Submissions', [
            'contest' => fn () => $this->frame($request, $event),
            'submissions' => fn () => $this->tries($event)->whereIn('owner_id', $people)->with('owner:user_handle,name')
                ->latest('id')->paginate(50)->withQueryString()->through($this->row($event)),
        ]);
    }

    /** Puts a team in the contest, or changes who plays for it. A captain does that until the start, a coach until the end. */
    public function enter(Request $request, Group $group, GroupEvent $event): RedirectResponse
    {
        $isCoach = $request->user()->can('coach', $group);
        $data = $request->validate([
            'team_id' => ['required', 'integer', Rule::exists('teams', 'id')->where('group_id', $group->id)],
            'players' => 'sometimes|array|min:1|max:'.Team::PLAYERS,
            'players.*' => 'string|distinct',
        ], ['players.max' => 'Three people play at most.']);
        $team = $group->teams()->findOrFail($data['team_id']);
        abort_unless($isCoach || $team->captain_id === $request->user()->user_handle, 403);
        abort_unless($event->for_teams, 422);
        if (! $this->canEnter($event, $isCoach)) {
            throw ValidationException::withMessages(['team_id' => 'It is too late to change the teams of this contest.']);
        }

        $members = $team->members()->get();
        $players = $data['players'] ?? $members->reject(fn (User $member) => $member->pivot->is_reserve)->modelKeys();
        if ($players === [] || array_diff($players, $members->modelKeys()) !== []) {
            throw ValidationException::withMessages(['players' => 'Only members of the team can play for it.']);
        }

        try {
            DB::transaction(fn () => $event->entries()->updateOrCreate(['team_id' => $team->id], ['name' => $team->name])->setPlayers($players));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['players' => 'One of these people plays for another team in this contest.']);
        }
        ContestBoard::forget($event->id);

        return back()->with('success', 'The team is in the contest.');
    }

    public function withdraw(Request $request, Group $group, GroupEvent $event, ContestTeam $entry): RedirectResponse
    {
        $isCoach = $request->user()->can('coach', $group);
        abort_unless($isCoach || ($entry->team && $entry->team->captain_id === $request->user()->user_handle), 403);
        abort_unless($this->canEnter($event, $isCoach), 422);
        $entry->delete();
        ContestBoard::forget($event->id);

        return back()->with('success', 'The team is no longer in the contest.');
    }

    /** Everybody sees the results that were hidden since the freeze. */
    public function reveal(Group $group, GroupEvent $event): RedirectResponse
    {
        abort_unless($event->state() === 'ended', 422);
        $event->update(['revealed_at' => $event->revealed_at ?? now()]);

        return to_route('groups.contest.scoreboard', [$group, $event])->with('success', 'Everybody sees the final results now.');
    }

    /** What the top of every page of a contest shows, and open pages ask for again. */
    public static function frame(Request $request, GroupEvent $event): array
    {
        $user = $request->user();
        $board = app(ContestBoard::class);
        $isCoach = $user->can('coach', $event->group);
        $started = $event->state() !== 'upcoming';
        $entry = $event->entryOf($user);
        $side = $entry?->players->modelKeys() ?? [$user->user_handle];
        $row = fn (array $rows) => collect($rows)->first(fn ($row) => in_array($user->user_handle, $row['handles'], true));
        // My own results are never hidden from me, but my place is the one that everybody sees
        [$public, $real] = $started ? [$row($board->rows($event)), $row($board->rows($event, real: true))] : [null, null];

        return $event->only(['id', 'title', 'starts_at', 'ends_at', 'for_teams']) + [
            'url' => $event->url(),
            'state' => $event->state(),
            // The clocks of computers are often wrong
            'now' => now(),
            'freezes_at' => $event->freezesAt(),
            'frozen' => $event->isFrozen(),
            'community' => $event->group->card(),
            'isCoach' => $isCoach,
            'plays' => $entry !== null || (! $event->for_teams && $event->group->roleOf($user) !== null),
            'problems' => self::showsProblems($event, $isCoach) ? self::problems($event, $user) : [],
            'me' => $real ? ['name' => $real['name'], 'rank' => $public['rank'] ?? null, 'solved' => $real['solved'], 'cells' => $real['cells'], 'key' => $real['key']]
                : ($entry ? ['name' => $entry->name, 'rank' => null, 'solved' => 0, 'cells' => [], 'key' => "team-{$entry->id}"] : null),
            // Coaches are told how many wait, the others when the last answer came
            'waiting' => $isCoach ? $event->questions()->whereNull('answered_at')->count() : 0,
            'answered_at' => $event->questions()->visibleTo($side)->whereNotNull('answered_at')->latest('answered_at')->first()?->answered_at,
        ];
    }

    /**
     * Before the start a secret problem has a title only for those who prepare it, and its page is in the workshop.
     *
     * @return Collection<int, array{problem_handle: string, title: ?string, workshop?: ?int}>
     */
    private static function problems(GroupEvent $event, User $user): Collection
    {
        if ($event->state() !== 'upcoming') {
            return $event->problems->toBase()->map->only(['problem_handle', 'title']);
        }
        $all = $event->allProblems->toBase();
        $public = $event->problems->pluck('id')->flip();
        $mine = $public->count() === $all->count() ? collect() : ProblemDraft::openTo($user)->whereIn('problem_id', $all->pluck('id'))->pluck('id', 'problem_id');

        return $all->map(fn (Problem $problem) => match (true) {
            $public->has($problem->id) => $problem->only(['problem_handle', 'title']),
            $mine->has($problem->id) => $problem->only(['problem_handle', 'title']) + ['workshop' => $mine[$problem->id]],
            default => ['problem_handle' => $problem->problem_handle, 'title' => null, 'workshop' => null],
        });
    }

    /** The problems of a contest are a surprise. */
    private static function showsProblems(GroupEvent $event, bool $isCoach): bool
    {
        return $isCoach || $event->state() !== 'upcoming';
    }

    private function canEnter(GroupEvent $event, bool $isCoach): bool
    {
        return $event->state() === 'upcoming' || ($isCoach && $event->state() === 'running');
    }

    private function tries(GroupEvent $event)
    {
        return Submission::whereIn('problem_id', $event->problems->modelKeys())->whereBetween('created_at', [$event->starts_at, $event->ends_at]);
    }

    private function row(GroupEvent $event): Closure
    {
        $places = $event->problems->modelKeys();

        return fn (Submission $submission) => $submission->only(['id', 'status', 'result', 'oj_response', 'language']) + [
            'by' => $submission->owner->name,
            'minutes' => (int) $event->starts_at->diffInMinutes($submission->created_at),
            'problem' => array_search($submission->problem_id, $places, true),
        ];
    }
}
