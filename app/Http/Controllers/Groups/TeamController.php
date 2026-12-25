<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\ContestTeam;
use App\Models\Group;
use App\Models\Team;
use App\Models\User;
use App\Notifications\SiteNotification;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Teams of a community. Its captain and the coaches run a team; the tab that shows them is made by App\Services\TeamPages. */
class TeamController extends Controller
{
    /** Members make a team of their own. A coach may make one for somebody else, who is its captain then. */
    public function store(Request $request, Group $group): RedirectResponse
    {
        $data = $request->validate([
            'name' => $this->nameRules($group),
            'captain_id' => [$request->user()->can('coach', $group) ? 'nullable' : 'exclude', 'string'],
        ]);
        $captain = $data['captain_id'] ?? $request->user()->user_handle;

        $team = $this->alone($group, function () use ($group, $data, $captain) {
            $this->mustBeFree($group, $captain, 'captain_id');
            $team = $group->teams()->create(['name' => $data['name'], 'captain_id' => $captain]);
            $this->seat($group, $team, $captain);

            return $team;
        });

        return $this->page($group, $team)->with('success', 'Team created.');
    }

    public function update(Request $request, Group $group, Team $team): RedirectResponse
    {
        $this->mustRun($request, $group, $team);
        $member = Rule::exists('team_members', 'user_id')->where('team_id', $team->id)->where('status', 'active');
        $data = $request->validate([
            'name' => ['sometimes', ...$this->nameRules($group, $team)],
            'captain_id' => ['sometimes', 'required', 'string', $member],
            'reserve_id' => ['sometimes', 'nullable', 'string', $member],
            'coach_id' => [$request->user()->can('coach', $group) ? 'sometimes' : 'exclude', 'nullable', 'string',
                Rule::exists('group_members', 'user_id')->where('group_id', $group->id)->where('status', 'active')->whereIn('role', ['admin', 'coach'])],
        ]);

        $this->alone($group, function () use ($team, $data) {
            $team->update(collect($data)->except('reserve_id')->all());
            if (isset($data['name'])) {
                // The results of old contests keep the old name
                ContestTeam::where('team_id', $team->id)->whereHas('event', fn ($event) => $event->where('starts_at', '>', now()))->update(['name' => $data['name']]);
            }
            if (array_key_exists('reserve_id', $data)) {
                $this->setReserve($team, $data['reserve_id']);
            }
        });

        return back()->with('success', 'Changes saved.');
    }

    public function destroy(Request $request, Group $group, Team $team): RedirectResponse
    {
        $this->mustRun($request, $group, $team);
        $team->delete();

        return to_route('groups.show', [$group, 'tab' => 'teams'])->with('success', 'Team deleted.');
    }

    public function invite(Request $request, Group $group, Team $team): RedirectResponse
    {
        $this->mustRun($request, $group, $team);
        $handle = $request->validate(['user_handle' => 'required|string'])['user_handle'];

        $this->alone($group, function () use ($group, $team, $handle) {
            $this->mustBeFree($group, $handle, 'user_handle');
            $places = $team->people()->pluck('team_members.is_reserve', 'users.user_handle');
            if ($places->has($handle)) {
                throw ValidationException::withMessages(['user_handle' => 'This person is invited already.']);
            }
            if ($places->count() >= Team::PLACES) {
                throw ValidationException::withMessages(['user_handle' => 'The team is full.']);
            }
            // The last place is the reserve
            $team->people()->attach($handle, ['status' => 'invited', 'is_reserve' => $places->reject(fn ($reserve) => $reserve)->count() >= Team::PLAYERS]);
        });
        User::findOrFail($handle)->notify(new SiteNotification('team_invite', $team->name, "/groups/{$group->id}?tab=teams", $request->user()));

        return back()->with('success', 'Invitation sent.');
    }

    public function accept(Request $request, Group $group, Team $team): RedirectResponse
    {
        $user = $request->user();
        abort_unless($team->people()->wherePivot('status', 'invited')->whereKey($user->user_handle)->exists(), 403);

        $this->alone($group, function () use ($group, $team, $user) {
            $this->mustBeFree($group, $user->user_handle, 'team');
            $this->seat($group, $team, $user->user_handle);
        });
        User::find($team->captain_id)?->notify(new SiteNotification('team_joined', $team->name, "/groups/{$group->id}?tab=teams&team={$team->id}", $user));

        return $this->page($group, $team)->with('success', 'You joined the team.');
    }

    /** Leave, decline or take somebody out. */
    public function remove(Request $request, Group $group, Team $team, string $member): RedirectResponse
    {
        $itself = $member === $request->user()->user_handle;
        if (! $itself) {
            $this->mustRun($request, $group, $team);
        }
        abort_unless($team->people()->whereKey($member)->exists(), $itself ? 403 : 404);
        $this->alone($group, fn () => $team->remove($member));

        return to_route('groups.show', [$group, 'tab' => 'teams'])->with('success', $itself ? 'You are no longer in the team.' : 'Removed from the team.');
    }

    /** "I look for a team": the others see it with a short note, until the person is in one. */
    public function seek(Request $request, Group $group): RedirectResponse
    {
        $data = $request->validate(['looking' => 'required|boolean', 'note' => 'nullable|string|max:150']);
        $handle = $request->user()->user_handle;
        if ($data['looking']) {
            $this->mustBeFree($group, $handle, 'looking');
        }
        $group->people()->updateExistingPivot($handle, [
            'seeking_team_at' => $data['looking'] ? now() : null, 'seeking_note' => $data['looking'] ? $data['note'] ?? null : null,
        ]);

        return back()->with('success', $data['looking'] ? 'The others see now that you look for a team.' : 'You are no longer on the list.');
    }

    private function mustRun(Request $request, Group $group, Team $team): void
    {
        abort_unless($team->captain_id === $request->user()->user_handle || $request->user()->can('coach', $group), 403);
    }

    /** One change of the teams of a community at a time, so nobody gets into two teams and no team gets five people. */
    private function alone(Group $group, Closure $change): mixed
    {
        return DB::transaction(function () use ($group, $change) {
            Group::whereKey($group->id)->lockForUpdate()->first();

            return $change();
        });
    }

    private function mustBeFree(Group $group, string $handle, string $field): void
    {
        $problem = match (true) {
            $group->members()->whereKey($handle)->doesntExist() => 'This person is not a member of the community.',
            Team::of($group, $handle) !== null => 'This person has a team already.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages([$field => $problem]);
        }
    }

    /** From now on the person plays in this team, and all their other invitations are gone. */
    private function seat(Group $group, Team $team, string $handle): void
    {
        $team->people()->syncWithoutDetaching([$handle => ['status' => 'active']]);
        $group->teams()->whereKeyNot($team->id)->get()->each(fn (Team $other) => $other->people()->wherePivot('status', 'invited')->detach($handle));
        $group->people()->updateExistingPivot($handle, ['seeking_team_at' => null, 'seeking_note' => null]);
    }

    private function setReserve(Team $team, ?string $handle): void
    {
        $players = $team->people()->pluck('users.user_handle');
        if ($handle === null && $players->count() > Team::PLAYERS) {
            throw ValidationException::withMessages(['reserve_id' => 'One of four people must be the reserve.']);
        }
        $team->people()->newPivotStatement()->where('team_id', $team->id)->update(['is_reserve' => false]);
        if ($handle !== null) {
            $team->people()->updateExistingPivot($handle, ['is_reserve' => true]);
        }
    }

    private function nameRules(Group $group, ?Team $team = null): array
    {
        return ['required', 'string', 'max:60', Rule::unique('teams', 'name')->where('group_id', $group->id)->ignore($team)];
    }

    private function page(Group $group, Team $team): RedirectResponse
    {
        return to_route('groups.show', [$group, 'tab' => 'teams', 'team' => $team->id]);
    }
}
