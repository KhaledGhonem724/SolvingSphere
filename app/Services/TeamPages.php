<?php

namespace App\Services;

use App\Models\Group;
use App\Models\Team;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the tab of the teams shows: one team in detail, all of them by points, and who looks for a team. */
class TeamPages
{
    public function __construct(private TeamRatings $ratings, private SkillMap $skills) {}

    public function for(Group $group, User $user, bool $isMember, bool $isCoach, ?int $open): array
    {
        $ratings = $this->ratings->of($group);
        $teams = $group->teams()->with(['people', 'coach:user_handle,name'])->get();
        $problems = $this->problems($group);

        $mine = $teams->first(fn (Team $team) => $this->people($team, 'active')->contains($user));
        $shown = ($open ? $teams->find($open) : null) ?? $mine;
        $rows = $teams->map(fn (Team $team) => [
            'id' => $team->id,
            'name' => $team->name,
            'people' => $this->people($team, 'active')->pluck('name'),
            'free' => Team::PLACES - $team->people->count(),
            'rating' => $ratings[$team->id]['rating'] ?? TeamRatings::START,
            'contests' => count($ratings[$team->id]['contests'] ?? []),
            'last' => collect($ratings[$team->id]['contests'] ?? [])->last(),
        ])->sortBy([['rating', 'desc'], ['contests', 'desc'], ['name', 'asc']])->values();

        return [
            'mine' => $mine?->id,
            'shown' => $shown ? $this->detail($shown, $ratings, $problems, $user, $isCoach) : null,
            'teams' => GroupScores::rank($rows, fn ($row) => $row['rating']),
            'invitations' => $isMember ? $teams->filter(fn (Team $team) => $this->people($team, 'invited')->contains($user))
                ->map(fn (Team $team) => $team->only(['id', 'name']) + ['people' => $this->people($team, 'active')->pluck('name')])->values() : [],
            'seeking' => $this->seeking($group, $problems, $shown),
            'looking' => $isMember ? $this->looking($group, $user) : null,
            // For a coach who makes a team or runs one
            'free' => $isCoach ? $this->free($group, $teams) : [],
            'coaches' => $isCoach ? $group->members()->wherePivotIn('role', ['admin', 'coach'])->orderBy('users.name')->get(['users.user_handle', 'users.name'])
                ->map->only(['user_handle', 'name']) : [],
        ];
    }

    private function detail(Team $team, Collection $ratings, Collection $problems, User $user, bool $isCoach): array
    {
        return $team->only(['id', 'name', 'captain_id']) + [
            'coach' => $team->coach?->only(['user_handle', 'name']),
            'canRun' => $isCoach || $team->captain_id === $user->user_handle,
            'people' => $team->people->map(fn (User $person) => $person->only(['user_handle', 'name']) + [
                'status' => $person->pivot->status, 'reserve' => (bool) $person->pivot->is_reserve,
            ]),
            'rating' => $ratings[$team->id]['rating'] ?? null,
            'contests' => array_slice(array_reverse($ratings[$team->id]['contests'] ?? []), 0, 5),
            'skills' => $this->skills->together($problems, $this->people($team, 'active')->modelKeys()),
        ];
    }

    private function people(Team $team, string $status): Collection
    {
        return $team->people->where('pivot.status', $status)->values();
    }

    /** The open sheets and the contests that began: what a team of this community trains with. */
    private function problems(Group $group): Collection
    {
        $sheets = DB::table('training_week_problem')->join('training_weeks', 'training_weeks.id', '=', 'training_week_id')
            ->join('trainings', 'trainings.id', '=', 'training_id')->where('trainings.group_id', $group->id)
            ->where('trainings.status', '!=', 'draft')->where('opens_at', '<=', now())->distinct()->pluck('problem_id');
        $events = DB::table('group_event_problem')->join('group_events', 'group_events.id', '=', 'group_event_id')
            ->where('group_id', $group->id)->where('starts_at', '<=', now())->distinct()->pluck('problem_id');

        return $sheets->merge($events)->unique()->values();
    }

    private function seeking(Group $group, Collection $problems, ?Team $shown): Collection
    {
        $people = $group->members()->wherePivotNotNull('seeking_team_at')->orderByPivot('seeking_team_at', 'desc')->limit(30)->get(['users.user_handle', 'users.name']);
        $levels = $people->isEmpty() ? collect() : Training::levels($group->id);
        $strong = $people->isEmpty() ? collect() : $this->skills->strongest($problems, $people->modelKeys());

        return $people->map(fn (User $person) => $person->only(['user_handle', 'name']) + [
            'note' => $person->pivot->seeking_note,
            'level' => $levels[$person->user_handle] ?? null,
            'strong' => $strong[$person->user_handle] ?? null,
            'invited' => (bool) $shown?->people->contains($person),
        ])->values();
    }

    private function looking(Group $group, User $user): array
    {
        $me = $group->people()->find($user->user_handle)->pivot;

        return ['on' => $me->seeking_team_at !== null, 'note' => $me->seeking_note];
    }

    /** Members without a team. */
    private function free(Group $group, Collection $teams): Collection
    {
        $taken = $teams->flatMap(fn (Team $team) => $this->people($team, 'active')->modelKeys());

        return $group->members()->whereNotIn('users.user_handle', $taken)->orderBy('users.name')->get(['users.user_handle', 'users.name'])->map->only(['user_handle', 'name']);
    }
}
