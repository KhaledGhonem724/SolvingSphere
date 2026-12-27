<?php

namespace App\Http\Controllers\Contests;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Groups\WritesEvents;
use App\Models\Championship;
use App\Models\ContestTeam;
use App\Models\Group;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\User;
use App\Services\ChampionshipSeats;
use App\Services\ContestBoard;
use App\Support\Markdown;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The page of a championship, and its form, which also writes its two contests. */
class ChampionshipController extends Controller
{
    use WritesEvents;

    private const ROUNDS = ['qualifier', 'final'];

    /** Teams of each community on the page. The scoreboard has all of them. */
    private const LISTED = 5;

    public function __construct(private ChampionshipSeats $seats, private ContestBoard $board) {}

    /** Open to visitors who are not signed in, without the names of teams. */
    public function show(Request $request, Championship $championship): Response
    {
        $this->seats->settle($championship);
        $user = $request->user();
        [$qualifier, $final] = [$championship->qualifier, $championship->final];
        $isStaff = $qualifier->isRunBy($user);
        $mine = $qualifier->entryOf($user);
        $place = $final->entryOf($user);

        return Inertia::render('championships/Show', [
            'championship' => $championship->only(['id', 'title', 'places', 'wildcards']) + [
                'url' => $championship->url(), 'stage' => $championship->stage(), 'html' => Markdown::html($championship->description),
                'isSettled' => $championship->settled_at !== null, 'isStaff' => $isStaff,
            ],
            'rounds' => collect([$qualifier, $final])->mapWithKeys(fn (GroupEvent $event) => [$event->round => $event->only(['starts_at', 'ends_at']) + [
                'url' => $event->url(), 'state' => $event->state(), 'freezes_at' => $event->freezesAt(), 'teams' => $event->entries()->count(),
            ]]),
            'communities' => $qualifier->entries()->distinct()->count('group_id'),
            'mine' => $mine ? ['name' => $mine->name, 'declined' => $mine->declined_at !== null, 'qualified' => $place !== null] : null,
            'standings' => $user && $qualifier->state() !== 'upcoming' ? $this->standings($championship, $user) : [],
            'isFrozen' => $qualifier->isFrozen(),
            'finalists' => $user && $championship->settled_at ? $final->entries()->with(['players:user_handle,name', 'group'])->orderBy('id')->get()
                ->map(fn (ContestTeam $row) => $row->only(['id', 'name', 'seat']) + ['players' => $row->players->pluck('name'), 'community' => $row->communityName()]) : [],
            'winners' => $user && $final->state() === 'ended' && ! $final->isFrozen()
                ? collect($this->board->rows($final))->filter(fn ($row) => $row['rank'] <= 3 && $row['solved'] > 0)->map(fn ($row) => collect($row)->only(['key', 'rank', 'name', 'community', 'people', 'solved', 'penalty']))->values() : [],
            'missing' => $isStaff ? $this->missing($championship) : [],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('championships/Form', ['championship' => null, 'rounds' => null, 'secret' => [
            'qualifier' => $secret = $this->secret($request->user()), 'final' => $secret,
        ]]);
    }

    public function edit(Request $request, Championship $championship): Response
    {
        $events = ['qualifier' => $championship->qualifier, 'final' => $championship->final];

        return Inertia::render('championships/Form', [
            'championship' => $championship->only(['id', 'title', 'description', 'places', 'wildcards']) + ['isSettled' => $championship->settled_at !== null],
            'rounds' => array_map($this->fields(...), $events),
            'secret' => array_map(fn (GroupEvent $event) => $this->secret($request->user(), $event), $events),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$data, $rounds] = $this->read($request, new Championship);

        $championship = DB::transaction(function () use ($request, $data, $rounds) {
            $championship = Championship::create($data + ['user_id' => $request->user()->user_handle]);
            foreach ($rounds as $round => [$fields, $problems]) {
                $event = new GroupEvent(['type' => 'contest', 'for_teams' => true, 'user_id' => $request->user()->user_handle, 'title' => $championship->title]);
                $event->forceFill(['championship_id' => $championship->id, 'round' => $round]);
                $this->write($event, $fields, $problems);
            }

            return $championship;
        });

        return redirect($championship->url())->with('success', 'Championship created.');
    }

    public function update(Request $request, Championship $championship): RedirectResponse
    {
        [$data, $rounds] = $this->read($request, $championship);
        $starts = [];

        DB::transaction(function () use ($championship, $data, $rounds, &$starts) {
            $championship->update($data);
            $championship->events()->update(['title' => $championship->title]);
            foreach ($rounds as $round => [$fields, $problems]) {
                $event = $championship->{$round}->refresh();
                $starts[] = [$event, $event->starts_at];
                $this->write($event, $fields, $problems);
            }
        });
        foreach ($starts as [$event, $start]) {
            $this->tellNewTime($event, $start, $request->user());
        }

        return redirect($championship->url())->with('success', 'Changes saved.');
    }

    public function destroy(Championship $championship): RedirectResponse
    {
        $championship->delete();

        return to_route('contests.index')->with('success', 'Championship deleted.');
    }

    /**
     * After the finalists are chosen, what chose them does not change any more.
     *
     * @return array{0: array<string, mixed>, 1: array<string, array{0: array<string, mixed>, 1: array<int, array{position: int}>}>}
     */
    private function read(Request $request, Championship $championship): array
    {
        $rounds = $championship->settled_at ? ['final'] : self::ROUNDS;
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:5000',
            ...$championship->settled_at ? [] : ['places' => 'required|integer|min:1|max:20', 'wildcards' => 'required|integer|min:0|max:100'],
            ...collect($rounds)->flatMap(fn ($round) => [
                "{$round}.starts_at" => 'required|date',
                "{$round}.ends_at" => ['required', 'date', ...($championship->exists ? [] : ['after:now'])],
                "{$round}.freeze_minutes" => 'required|integer|min:0|max:600',
                // They are often written later. The page of the championship reminds the staff
                "{$round}.problems" => 'present|array|max:20',
                "{$round}.problems.*" => 'required|string|distinct',
            ])->all(),
        ], ['*.problems.*.distinct' => self::PROBLEM_MESSAGES['problems.*.distinct']]);

        $written = [];
        foreach ($rounds as $round) {
            $event = $championship->exists ? $championship->{$round} : null;
            $fields = ['starts_at' => $this->siteTime($data[$round]['starts_at']), 'ends_at' => $this->siteTime($data[$round]['ends_at']), 'freeze_minutes' => (int) $data[$round]['freeze_minutes']];
            $this->under($round, function () use ($fields) {
                $this->checkTimes($fields);
            });
            $written[$round] = [$fields, $this->under($round, function () use ($request, $data, $round, $event) {
                $problems = $this->problemOrder($data[$round]['problems'], $request->user(), $event);
                $this->mustBeJudgedHere(array_keys($problems));
                if ($round === 'final') {
                    $this->mustBeNew(array_keys($problems), $event);
                }

                return $problems;
            })];
        }

        if (array_intersect_key($written['qualifier'][1] ?? [], $written['final'][1]) !== []) {
            throw ValidationException::withMessages(['final.problems' => 'A problem of the qualifier cannot be in the final too.']);
        }
        /** @var Carbon $end */
        $end = $written['qualifier'][0]['ends_at'] ?? $championship->qualifier->ends_at;
        if ($written['final'][0]['starts_at']->lt($end->copy()->addMinutes(Championship::BREAK))) {
            throw ValidationException::withMessages(['final.starts_at' => 'The final starts at least an hour after the end of the qualifier.']);
        }

        return [array_diff_key($data, array_flip(self::ROUNDS)), $written];
    }

    /** The rules of one contest speak of "problems". In this form there are two of each. */
    private function under(string $round, callable $rule): mixed
    {
        try {
            return $rule();
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn ($messages, $field) => ["{$round}.{$field}" => $messages])->all());
        }
    }

    /** @param  list<int>  $ids */
    private function mustBeNew(array $ids, ?GroupEvent $final): void
    {
        foreach ($this->flaws($ids, $final) as $flaw) {
            throw ValidationException::withMessages(['problems' => [
                'known' => 'The final takes only new problems: from the workshop, and never used before.',
                'elsewhere' => 'One of these problems is in another contest too.',
                'review' => 'The final takes only ready problems: the check passed, and two reviewers approved.',
            ][$flaw]]);
        }
    }

    /**
     * What is wrong with the problems of a final. A problem that was good can be changed or used elsewhere afterwards.
     *
     * @param  list<int>  $ids
     * @return list<'known'|'elsewhere'|'review'>
     */
    private function flaws(array $ids, ?GroupEvent $final): array
    {
        $problems = Problem::withoutGlobalScope(Problem::VISIBLE)->with('draft.reviewers')->findMany($ids);
        // In its own running or finished final they are known, of course
        $isAhead = $final === null || $final->state() === 'upcoming';

        return array_keys(array_filter([
            'known' => $isAhead && Problem::whereKey($ids)->exists(),
            'elsewhere' => DB::table('group_event_problem')->whereIn('problem_id', $ids)
                ->when($final, fn ($rows) => $rows->whereNotIn('group_event_id', GroupEvent::where('championship_id', $final->championship_id)->select('id')))->exists(),
            'review' => $isAhead && $problems->contains(fn (Problem $problem) => ! $problem->draft?->isReady()),
        ]));
    }

    /**
     * What the staff still has to do.
     *
     * @return list<string>
     */
    private function missing(Championship $championship): array
    {
        [$qualifier, $final] = [$championship->qualifier, $championship->final];
        $new = $final->allProblems()->pluck('problems.id')->all();

        return array_keys(array_filter([
            'qualifier_problems' => $qualifier->state() === 'upcoming' && $qualifier->allProblems()->doesntExist(),
            'final_problems' => $final->state() === 'upcoming' && $new === [],
            ...collect($final->state() === 'upcoming' ? $this->flaws($new, $final) : [])->mapWithKeys(fn ($flaw) => ["final_{$flaw}" => true]),
            'final_insiders' => $final->state() !== 'ended' && DB::table('contest_players')->where('group_event_id', $final->id)
                ->whereIn('user_id', array_merge(...array_values(ProblemDraft::insiders($new, $final->id)) ?: [[]]))->exists(),
            'reveal' => $qualifier->state() === 'ended' && $qualifier->isFrozen(),
            'reveal_final' => $final->state() === 'ended' && $final->isFrozen(),
        ]));
    }

    /**
     * The first teams of each community, as everybody may know them now, and who would go to the final.
     *
     * @return list<array>
     */
    private function standings(Championship $championship, User $user): array
    {
        $entries = $championship->qualifier->entries()->with('group')->get()->keyBy(fn (ContestTeam $entry) => "team-{$entry->id}");
        $rows = $this->board->rows($championship->qualifier);
        $seats = $championship->settled_at
            ? $championship->final->entries()->pluck('seat', 'source_id')->mapWithKeys(fn ($seat, $id) => ["team-{$id}" => $seat])->all()
            : ChampionshipSeats::pick($rows, $entries->map->group_id->all(), $championship->places, $championship->wildcards);
        $mine = $user->belongsToMany(Group::class, 'group_members', 'user_id', 'group_id')->wherePivot('status', 'active')->pluck('groups.id');

        return collect($rows)->filter(fn ($row) => $entries->has($row['key']))->groupBy(fn ($row) => $entries[$row['key']]->group_id ?? 0)
            ->map(fn ($teams, $id) => [
                'id' => $id, 'name' => $teams[0]['community'], 'isMine' => $mine->contains($id), 'count' => $teams->count(),
                'teams' => $teams->filter(fn ($row, $index) => $index < self::LISTED || isset($seats[$row['key']]))->map(fn ($row) => [
                    'key' => $row['key'], 'name' => $row['name'], 'solved' => $row['solved'], 'penalty' => $row['penalty'],
                    'seat' => $seats[$row['key']] ?? null, 'declined' => $entries[$row['key']]->declined_at !== null,
                ])->values(),
            ])->sortBy(fn ($community) => [! $community['isMine'], $community['name'] === null, $community['name']])->values()->all();
    }
}
