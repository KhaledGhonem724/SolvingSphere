<?php

namespace App\Http\Controllers\Groups;

use App\Enums\VisibilityStatus;
use App\Http\Controllers\Controller;
use App\Models\ContestTeam;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\Submission;
use App\Models\Team;
use App\Models\User;
use App\Services\ChampionshipSeats;
use App\Services\ContestBoard;
use App\Support\Markdown;
use Closure;
use Illuminate\Database\Eloquent\Builder;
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

/** The pages of a contest of a community or of the whole site: problems, scoreboard, the solutions of one side, and the screen for the hall. */
class ContestController extends Controller implements HasMiddleware
{
    /** How many teams or people the page of a contest names. */
    private const LISTED = 100;

    public function __construct(private ContestBoard $board) {}

    /** Assignments have one page only, and a contest of a community is opened there, where it is known who may read it. */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            [$route, $event] = [$request->route(), $request->route('event')];
            abort_unless($event->type === 'contest' && $event->isSiteWide() !== $route->hasParameter('group'), 404);
            // The contest knows its community, so the methods here take only the contest
            $route->forgetParameter('group');
            if ($event->championship_id) {
                app(ChampionshipSeats::class)->settle($event->championship);
            }

            return $next($request);
        }];
    }

    public function show(Request $request, GroupEvent $event): Response
    {
        $user = $request->user();
        if ($event->isSiteWide()) {
            return $this->open($request, $event);
        }
        $group = $event->group;
        $isCoach = $event->isRunBy($user);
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
                    ->map($this->choice(...))->values() : [],
            'hasTeam' => $team !== null,
        ]);
    }

    /** The page of a contest of the whole site, which visitors see too. */
    private function open(Request $request, GroupEvent $event): Response
    {
        $user = $request->user();
        $entry = $event->entryOf($user)?->load(['team', 'group']);
        $canChange = $event->state() === 'upcoming';
        $entries = $event->entries()->when(! $event->for_teams, fn ($query) => $query->has('players'));

        return Inertia::render('contests/Open', [
            'contest' => fn () => $this->frame($request, $event),
            'html' => Markdown::html($event->description),
            'count' => $entries->count(),
            // Names are for people who have an account
            'entries' => $user ? $entries->with(['players:user_handle,name', 'group'])->latest('id')->limit(self::LISTED)->get()->map(fn (ContestTeam $row) => [
                'id' => $row->id, 'name' => $row->name, 'players' => $row->players->pluck('name'), 'community' => $row->communityName(),
            ]) : [],
            'entry' => $entry ? $entry->only(['id', 'name', 'team_id']) + [
                'players' => $entry->players->map->only(['user_handle', 'name']),
                'community' => $entry->communityName(),
                'isMine' => $entry->isRunBy($user),
                'code' => $entry->players->count() < Team::PLAYERS && $event->state() !== 'ended' ? $entry->code : null,
                'canChange' => $canChange,
            ] : null,
            // The teams of communities that this person is captain of
            'choices' => $user && $event->for_teams && ($entry ? $canChange && $entry->team_id && $entry->isRunBy($user) : $event->state() !== 'ended')
                && ($event->round !== 'final' || $entry) ? $this->teamsOf($user, $event)->when($entry, fn ($teams) => $teams->whereKey($entry->team_id))->orderBy('name')->get()->map($this->choice(...)) : [],
        ]);
    }

    /**
     * The teams that somebody may enter in a contest of the whole site. A championship names the community of each team, so
     * those that are not for everybody are not in it.
     *
     * @return Builder<Team>
     */
    protected function teamsOf(User $captain, GroupEvent $event): Builder
    {
        return Team::where('captain_id', $captain->user_handle)->whereHas('group', fn ($group) => $group->where('status', VisibilityStatus::Visible)
            ->when($event->championship_id, fn ($public) => $public->where('membership', '!=', 'invite')));
    }

    private function choice(Team $team): array
    {
        return $team->only(['id', 'name']) + ['people' => $team->members->map(fn (User $person) => $person->only(['user_handle', 'name'])
            + ['reserve' => (bool) $person->pivot->is_reserve])];
    }

    public function scoreboard(Request $request, GroupEvent $event): Response
    {
        // Coaches see what everybody sees until they ask for more: their screen may be on the wall
        $real = $event->isFrozen() && $request->boolean('real') && $event->isRunBy($request->user());

        return Inertia::render('contests/Scoreboard', [
            'contest' => fn () => $this->frame($request, $event),
            'rows' => fn () => $event->state() === 'upcoming' ? [] : $this->board->rows($event, $real),
            'real' => $real,
        ]);
    }

    /** For the projector. It shows no more than the public scoreboard, and at the end a coach shows the hidden results one by one. */
    public function screen(Request $request, GroupEvent $event): Response
    {
        return Inertia::render('contests/Screen', [
            'contest' => fn () => $this->frame($request, $event),
            'rows' => fn () => $event->state() === 'upcoming' ? [] : $this->board->rows($event),
            'steps' => $event->state() === 'ended' && $event->isRunBy($request->user()) ? $this->board->reveal($event) : [],
        ]);
    }

    public function problem(Request $request, GroupEvent $event, Problem $problem): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $this->showsProblems($event, $event->isRunBy($user))) {
            return redirect($event->url());
        }
        // After the contest it is a problem like others, and problems of other sites need more than fits here
        if ($event->state() === 'ended' || ! $problem->isOwn()) {
            return to_route('problems.show', $problem);
        }

        $side = $event->side($user);
        $tries = fn () => $this->mine($event, $user)->where('problem_id', $problem->id);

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
            'insider' => array_intersect($side, ProblemDraft::insiders([$problem->id], $event->id)[$problem->id] ?? []) !== [],
            'last' => fn () => $tries()->where('owner_id', $user->user_handle)->latest('id')->first()
                ?->only(['id', 'status', 'result', 'oj_response', 'judge_results', 'language', 'code', 'hint_status']),
            'tries' => fn () => $tries()->with('owner:user_handle,name')->latest('id')->limit(20)->get()->map($this->row($event)),
        ]);
    }

    /** What my side sent. Coaches see all the solutions of the contest, the last ones first. */
    public function submissions(Request $request, GroupEvent $event): Response
    {
        $people = $event->hasEntries() ? DB::table('contest_players')->where('group_event_id', $event->id)->select('user_id')
            : DB::table('group_members')->where('group_id', $event->group_id)->where('status', 'active')->select('user_id');
        $sent = fn () => $event->isRunBy($request->user()) ? $event->solutions()->whereIn('owner_id', $people) : $this->mine($event, $request->user());

        return Inertia::render('contests/Submissions', [
            'contest' => fn () => $this->frame($request, $event),
            'submissions' => fn () => $sent()->with('owner:user_handle,name')
                ->latest('id')->paginate(50)->withQueryString()->through($this->row($event)),
        ]);
    }

    /** Puts a team in the contest, or changes who plays for it. A captain does that until the start, a coach until the end. */
    public function enter(Request $request, GroupEvent $event): RedirectResponse
    {
        $group = $event->group;
        $isCoach = $event->isRunBy($request->user());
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

        $this->put($event, $team, $data['players'] ?? null);

        return back()->with('success', 'The team is in the contest.');
    }

    /** @return list<string> who plays for a team when nobody was chosen: all but the reserve */
    protected function usual(Team $team): array
    {
        return $team->members()->get()->reject(fn (User $member) => $member->pivot->is_reserve)->modelKeys();
    }

    /** @param  ?list<string>  $players */
    protected function put(GroupEvent $event, Team $team, ?array $players): ContestTeam
    {
        $players ??= $this->usual($team);
        $event->refuseTesters($players);
        if ($players === [] || array_diff($players, $team->members()->get()->modelKeys()) !== []) {
            throw ValidationException::withMessages(['players' => 'Only members of the team can play for it.']);
        }

        try {
            $entry = DB::transaction(function () use ($event, $team, $players) {
                $entry = $event->entries()->updateOrCreate(['team_id' => $team->id], ['name' => $team->name, 'captain_id' => $team->captain_id, 'group_id' => $team->group_id]);
                $entry->setPlayers($players);

                return $entry;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['players' => 'One of these people plays for another team in this contest.']);
        }
        ContestBoard::forget($event->id);

        return $entry;
    }

    public function withdraw(Request $request, GroupEvent $event, ContestTeam $entry): RedirectResponse
    {
        $isCoach = $event->isRunBy($request->user());
        abort_unless($isCoach || $entry->isRunBy($request->user()), 403);
        abort_unless($this->canEnter($event, $isCoach), 422);
        $this->takeOut($event, $entry, $request->user());
        ContestBoard::forget($event->id);

        return back()->with('success', $event->for_teams ? 'The team is no longer in the contest.' : 'The registration is cancelled.');
    }

    /** In the final of a championship the next team gets the place. */
    protected function takeOut(GroupEvent $event, ContestTeam $entry, User $by): void
    {
        $event->round === 'final' ? app(ChampionshipSeats::class)->decline($entry, $by) : $entry->delete();
    }

    /** Everybody sees the results that were hidden since the freeze. */
    public function reveal(GroupEvent $event): RedirectResponse
    {
        abort_unless($event->state() === 'ended', 422);
        $event->update(['revealed_at' => $event->revealed_at ?? now()]);
        if ($event->championship_id) {
            app(ChampionshipSeats::class)->settle($event->championship->refresh());
        }

        return redirect("{$event->url()}/scoreboard")->with('success', 'Everybody sees the final results now.');
    }

    /** What the top of every page of a contest shows, and open pages ask for again. */
    public static function frame(Request $request, GroupEvent $event): array
    {
        $user = $request->user();
        $board = app(ContestBoard::class);
        $isCoach = $event->isRunBy($user);
        $started = $event->state() !== 'upcoming';
        $entry = $event->entryOf($user);
        $side = $entry?->players->modelKeys() ?? ($user ? [$user->user_handle] : []);
        $row = fn (array $rows) => collect($rows)->first(fn ($row) => in_array($user->user_handle, $row['handles'], true));
        // My own results are never hidden from me, but my place is the one that everybody sees
        [$public, $real] = $started && $user ? [$row($board->rows($event)), $row($board->rows($event, real: true))] : [null, null];

        return $event->only(['id', 'title', 'starts_at', 'ends_at', 'for_teams', 'championship_id', 'round']) + [
            'url' => $event->url(),
            'state' => $event->state(),
            // The clocks of computers are often wrong
            'now' => now(),
            'freezes_at' => $event->freezesAt(),
            'frozen' => $event->isFrozen(),
            // Null when it is for the whole site
            'community' => $event->group?->card(),
            'isCoach' => $isCoach,
            'plays' => $event->hasEntries() ? $entry !== null : $event->isPlayer($user),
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
    private static function problems(GroupEvent $event, ?User $user): Collection
    {
        // Open pages ask for this all the time, and the tests of a problem can be very big
        $event->loadMissing(['problems' => fn ($problems) => $problems->select(['problems.id', 'problem_handle', 'title'])]);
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

    /** @return Builder<Submission> what my side sent. Somebody who does not play sees the own solutions too, which count nowhere. */
    private function mine(GroupEvent $event, User $user): Builder
    {
        return ($event->isPlayer($user) ? $event->solutions() : $event->sentMeanwhile())->whereIn('owner_id', $event->side($user));
    }

    protected function row(GroupEvent $event): Closure
    {
        $places = $event->problems->modelKeys();

        return fn (Submission $submission) => $submission->only(['id', 'status', 'result', 'oj_response', 'language']) + [
            'by' => $submission->owner->name,
            'voided' => $submission->voided_at !== null,
            'minutes' => (int) $event->starts_at->diffInMinutes($submission->created_at),
            'problem' => array_search($submission->problem_id, $places, true),
        ];
    }
}
