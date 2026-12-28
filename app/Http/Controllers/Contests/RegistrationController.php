<?php

namespace App\Http\Controllers\Contests;

use App\Http\Controllers\Groups\ContestController;
use App\Models\ContestTeam;
use App\Models\GroupEvent;
use App\Models\Team;
use App\Models\User;
use App\Notifications\SiteNotification;
use App\Services\ChampionshipSeats;
use App\Services\ContestBoard;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Who plays a contest of the whole site: people alone, teams of communities, and teams that are made for this contest only.
 * People come in until it ends, and what they sent before does not count. After the start nobody leaves: the results stay.
 */
class RegistrationController extends ContestController
{
    /** Without letters and digits that look alike. */
    private const LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** Alone, or with a new team that others join with its code. */
    public function store(Request $request, GroupEvent $event): RedirectResponse
    {
        $this->mustBeOpen($event);
        $this->mustTakeAnybody($event);
        $user = $request->user();
        $event->refuseTesters([$user->user_handle]);
        $name = $event->for_teams ? $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('contest_teams', 'name')->where('group_event_id', $event->id)],
        ], ['name.unique' => 'Another team in this contest has this name.'])['name'] : mb_substr($user->name, 0, 60);

        $this->once(fn () => $event->entries()->create([
            'name' => $name, 'captain_id' => $user->user_handle, 'code' => $event->for_teams ? $this->code() : null,
        ])->setPlayers([$user->user_handle]));
        ContestBoard::forget($event->id);

        return redirect($event->url())->with('success', $event->for_teams ? 'Your team is in the contest. Send its link to the others.' : 'You are registered.');
    }

    /** A captain brings a team of a community. */
    public function enter(Request $request, GroupEvent $event): RedirectResponse
    {
        $this->mustBeOpen($event);
        abort_unless($event->for_teams, 422);
        $data = $request->validate([
            'team_id' => 'required|integer', 'players' => 'sometimes|array|min:1|max:'.Team::PLAYERS, 'players.*' => 'string|distinct',
        ], ['players.max' => 'Three people play at most.']);
        $team = $this->teamsOf($request->user(), $event)->find($data['team_id']) ?? abort(403);
        $before = $event->entries()->where('team_id', $team->id)->with('players')->first();
        if ($before && $event->state() !== 'upcoming') {
            throw ValidationException::withMessages(['team_id' => 'It is too late to change the teams of this contest.']);
        }
        $chosen = $data['players'] ?? $this->usual($team);
        if ($event->round === 'final') {
            if (! $before) {
                throw ValidationException::withMessages(['team_id' => 'Only teams that came through the qualifier play in the final.']);
            }
            if (ChampionshipSeats::playedForOthers($event, $before->source_id, $chosen)) {
                throw ValidationException::withMessages(['players' => 'One of these people played for another team in the qualifier.']);
            }
        }

        $players = $this->put($event, $team, $chosen)->players()->get();
        Notification::send(
            $players->reject(fn (User $player) => $player->is($request->user()) || $before?->players->contains($player)),
            new SiteNotification('contest_entered', $event->title, $event->url(), $request->user()),
        );

        return redirect($event->url())->with('success', 'The team is in the contest.');
    }

    /** Whoever has the code of a team plays in it, while there is a place. */
    public function join(Request $request, GroupEvent $event): RedirectResponse
    {
        $this->mustBeOpen($event);
        $this->mustTakeAnybody($event);
        $code = strtoupper(trim($request->validate(['code' => 'required|string|max:20'])['code']));
        $user = $request->user();
        $event->refuseTesters([$user->user_handle]);

        $entry = $this->once(function () use ($event, $code, $user) {
            // One after the other, so no team gets four people
            $entry = $event->entries()->where('code', $code)->lockForUpdate()->first()
                ?? throw ValidationException::withMessages(['code' => 'No team in this contest has this code.']);
            if ($entry->players()->count() >= Team::PLAYERS) {
                throw ValidationException::withMessages(['code' => 'The team is full.']);
            }
            $entry->players()->attach($user->user_handle, ['group_event_id' => $event->id]);

            return $entry;
        });
        ContestBoard::forget($event->id);
        User::find($entry->captain_id)?->notify(new SiteNotification('contest_joined', $event->title, $event->url(), $user));

        return redirect($event->url())->with('success', 'You joined the team.');
    }

    /** Somebody leaves, or the captain takes them out. The next one becomes captain, and a team with nobody in it goes. */
    public function leave(Request $request, GroupEvent $event, ContestTeam $entry, string $player): RedirectResponse
    {
        $itself = $player === $request->user()->user_handle;
        abort_unless($itself || $entry->isRunBy($request->user()), 403);
        abort_unless($event->state() === 'upcoming', 422);
        abort_unless($entry->players()->detach($player), 404);

        $left = $entry->players()->pluck('users.user_handle');
        if ($left->isEmpty()) {
            $this->takeOut($event, $entry, $request->user());
        } elseif ($entry->captain_id === $player) {
            $entry->update(['captain_id' => $left->first()]);
        }
        ContestBoard::forget($event->id);

        return redirect($event->url())->with('success', $itself ? 'You are no longer in the contest.' : 'Removed from the team.');
    }

    /** A championship is for teams of communities, whose captains enter them. */
    private function mustTakeAnybody(GroupEvent $event): void
    {
        if ($event->championship_id) {
            throw ValidationException::withMessages(['entry' => 'Only teams of communities play in a championship.']);
        }
    }

    private function mustBeOpen(GroupEvent $event): void
    {
        if ($event->state() === 'ended') {
            throw ValidationException::withMessages(['entry' => 'This contest is over.']);
        }
    }

    /** The database keeps everybody out of two teams of one contest. */
    private function once(Closure $enter): mixed
    {
        try {
            return DB::transaction($enter);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['entry' => 'You are in this contest already.']);
        }
    }

    private function code(): string
    {
        return implode('', array_map(fn () => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, 8)));
    }
}
