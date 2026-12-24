<?php

namespace App\Services;

use App\Models\Group;
use App\Models\Submission;
use App\Models\Training;
use App\Models\TrainingWeek;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** How far each student of a training is, who falls behind and who may go on to the next level. */
class TrainingProgress
{
    /** What pages show of a problem, without its text and never its hidden tests. */
    private const PROBLEMS = 'weeks.problems:id,problem_handle,title,difficulty,website';

    /**
     * One row for each student, or only for one of them. What they solved before the training counts too.
     *
     * The state is finished (a coach said so), ready (did all that is asked), behind (missed a part of it) or null.
     *
     * @return Collection<int, array>
     */
    public function rows(Training $training, ?User $only = null): Collection
    {
        $training->loadMissing([self::PROBLEMS, 'finalEvent.problems:id']);
        $students = $training->students()->when($only, fn ($query) => $query->whereKey($only->user_handle))
            ->orderBy('users.name')->get(['users.user_handle', 'users.name']);
        if ($students->isEmpty()) {
            return collect();
        }
        $handles = $students->modelKeys();
        $weeks = $this->weeks($training);
        $asked = $this->asked($training);
        $final = $training->finalEvent;

        $tries = fn (Collection $problems) => Submission::whereIn('owner_id', $handles)->whereIn('problem_id', $problems)->where('status', 'done');
        $sheets = $training->weeks->flatMap->problems->pluck('id')->unique();
        $solved = $tries($sheets)->where('result', 'succeeded')->distinct()->toBase()->get(['owner_id', 'problem_id'])
            ->groupBy('owner_id')->map(fn ($rows) => $rows->pluck('problem_id', 'problem_id'));
        $last = $tries($sheets)->groupBy('owner_id')->selectRaw('owner_id, MAX(created_at) as at')->toBase()->pluck('at', 'owner_id');
        $came = DB::table('training_attendances')->whereIn('training_week_id', $weeks->pluck('id'))->whereIn('user_id', $handles)
            ->get(['training_week_id', 'user_id'])->groupBy('user_id')->map(fn ($rows) => $rows->pluck('training_week_id', 'training_week_id'));
        $took = $final ? $tries($final->problems->pluck('id'))->whereBetween('created_at', [$final->starts_at, $final->ends_at])
            ->distinct()->toBase()->pluck('owner_id', 'owner_id') : collect();

        return $students->map(function (User $student) use ($weeks, $asked, $final, $solved, $last, $came, $took) {
            $handle = $student->user_handle;
            $mine = $weeks->map(function (array $week) use ($handle, $solved, $came) {
                $count = $week['problems']->filter(fn ($id) => isset($solved[$handle][$id]))->count();
                $enough = $count >= $week['needed'];

                return [
                    'id' => $week['id'],
                    'solved' => $count,
                    'total' => $week['problems']->count(),
                    'state' => match (true) {
                        ! $week['open'] => 'locked',
                        $enough => 'done',
                        $week['over'] => 'behind',
                        default => 'current',
                    },
                    'attended' => $week['marked'] ? isset($came[$handle][$week['id']]) : null,
                ];
            });
            $attended = $mine->where('attended', true)->count();
            $missed = $mine->whereStrict('attended', false)->count();
            $finalTaken = $final ? isset($took[$handle]) : null;

            return [
                'user_handle' => $handle,
                'name' => $student->name,
                'finished_at' => $this->time($student->pivot->finished_at),
                'state' => match (true) {
                    $student->pivot->finished_at !== null => 'finished',
                    $mine->isNotEmpty() && $mine->every(fn ($week) => $week['state'] === 'done')
                        && $attended >= $asked['attended'] && $finalTaken !== false => 'ready',
                    $mine->contains('state', 'behind') || $asked['attended'] > $asked['sessions'] - $missed
                        || ($finalTaken === false && $final->ends_at->isPast()) => 'behind',
                    default => null,
                },
                'weeks' => $mine->all(),
                'attended' => $attended,
                'held' => $attended + $missed,
                'final' => $finalTaken,
                'last_try' => $this->time($last[$handle] ?? null),
            ];
        });
    }

    /**
     * What a student has to do to finish. There may be fewer sessions than the coach first asked for.
     *
     * @return array{solved: int, attended: int, sessions: int}
     */
    public function asked(Training $training): array
    {
        $sessions = $training->weeks->whereNotNull('session_at')->count();

        return ['solved' => $training->min_solved, 'attended' => min($training->min_attended, $sessions), 'sessions' => $sessions];
    }

    /** The week that opened last, or null before the first one opens. */
    public function current(Training $training): ?TrainingWeek
    {
        return $training->weeks->last(fn (TrainingWeek $week) => $week->isOpen());
    }

    /**
     * What one person did with some problems: solved, tried or none, and the wrong tries before it was solved.
     *
     * @param  Collection<int, int>  $problems  ids
     * @return Collection<int, array{state: string, wrong: int}> by problem id
     */
    public function problems(User $user, Collection $problems): Collection
    {
        $tries = Submission::where('owner_id', $user->user_handle)->whereIn('problem_id', $problems)->where('status', 'done')
            ->orderBy('id')->toBase()->get(['problem_id', 'result'])->groupBy('problem_id');

        return $problems->mapWithKeys(function (int $id) use ($tries) {
            $mine = ($tries[$id] ?? collect())->pluck('result');
            $solved = $mine->search('succeeded');

            return [$id => [
                'state' => $solved !== false ? 'solved' : ($mine->isEmpty() ? 'none' : 'tried'),
                'wrong' => $solved !== false ? $solved : $mine->count(),
            ]];
        });
    }

    /** What the person takes now, with the sheet of this week and the next session: for the home pages. */
    public function mine(User $user, ?Group $group = null): Collection
    {
        return Training::takenBy($user)->when($group, fn ($query) => $query->whereBelongsTo($group))
            ->with(['group:id,name', 'coach:user_handle,name', self::PROBLEMS])->orderBy('group_id')->orderBy('level')->limit(6)->get()
            ->map(function (Training $training) use ($user) {
                $row = $this->rows($training, $user)->first();
                $number = fn (?TrainingWeek $week) => $week ? $training->weeks->search(fn ($other) => $other->is($week)) + 1 : null;
                $current = $this->current($training);
                $session = $training->weeks->filter(fn (TrainingWeek $week) => $week->sessionEnd()?->isFuture())->sortBy('session_at')->first();
                $states = $current ? $this->problems($user, $current->problems->pluck('id')) : null;

                return $training->card() + [
                    'community' => $training->group->name,
                    'coach' => $training->coach?->name,
                    'state' => $row['state'],
                    'weeks' => array_column($row['weeks'], 'state'),
                    'week' => $current ? [
                        'number' => $number($current),
                        'title' => $current->title,
                        'problems' => $current->problems->map(fn ($problem) => $problem->only(['problem_handle', 'title', 'difficulty']) + $states[$problem->id]),
                    ] : null,
                    'opens_at' => $current ? null : $training->weeks->first()?->opens_at,
                    'session' => $session ? $session->session() + ['number' => $number($session), 'title' => $session->title] : null,
                ];
            });
    }

    /** Read from the database as text, without the time zone that browsers need. */
    private function time(?string $text): ?Carbon
    {
        return $text ? Carbon::parse($text) : null;
    }

    /** @return Collection<int, array> what the rows need to know of each week */
    private function weeks(Training $training): Collection
    {
        return $training->weeks->map(function (TrainingWeek $week, int $index) use ($training) {
            // A week lasts until the next one opens, and the last one for seven days
            $end = $training->weeks[$index + 1]->opens_at ?? $week->opens_at->copy()->addWeek();
            $problems = $week->problems->pluck('id');

            return [
                'id' => $week->id,
                'open' => $week->isOpen(),
                'over' => $end->isPast(),
                'marked' => $week->attendance_at !== null,
                'problems' => $problems,
                'needed' => (int) ceil($problems->count() * $training->min_solved / 100),
            ];
        })->values();
    }
}
