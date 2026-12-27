<?php

namespace App\Http\Controllers\Contests;

use App\Http\Controllers\Controller;
use App\Models\ContestTrial;
use App\Models\GroupEvent;
use App\Models\Problem;
use App\Models\ProblemDraft;
use App\Models\User;
use App\Notifications\SiteNotification;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Who tries a contest in secret, and how it went. For those who run the contest. */
class TrialManageController extends Controller implements HasMiddleware
{
    /** The more people know the problems, the less secret they are. */
    private const MOST = 20;

    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            $event = $request->route('event');
            abort_unless($event->type === 'contest' && $event->isRunBy($request->user()), 404);

            return $next($request);
        }];
    }

    public function index(Request $request, GroupEvent $event): Response
    {
        $problems = $event->allProblems;
        // Who runs the contest does not always know its secret problems, and notes say a lot about them
        $open = $this->open($event, $request->user());

        return Inertia::render('trials/Manage', [
            'contest' => $event->only(['id', 'title', 'round', 'starts_at', 'ends_at']) + ['url' => $event->url(), 'state' => $event->state()],
            'problems' => $problems->map(fn (Problem $problem) => ['problem_handle' => $problem->problem_handle, 'title' => in_array($problem->id, $open, true) ? $problem->title : null]),
            'trials' => $event->trials()->with(['user:user_handle,name', 'tries', 'event'])->oldest('id')->get()->map(fn (ContestTrial $trial) => [
                'id' => $trial->id, 'user' => $trial->user->only(['user_handle', 'name']), 'started_at' => $trial->started_at, 'state' => $trial->state(),
                'cells' => $trial->started_at ? $trial->cells($problems->modelKeys()) : [],
                'notes' => $problems->map(fn (Problem $problem) => $this->note($trial, $problem->id, in_array($problem->id, $open, true))),
            ]),
            'most' => self::MOST,
        ]);
    }

    public function store(Request $request, GroupEvent $event): RedirectResponse
    {
        $handle = $request->validate(['user' => 'required|string|max:255'], ['user.required' => 'Write a username.'])['user'];
        $refuse = fn (string $why) => throw ValidationException::withMessages(['user' => $why]);
        $user = User::find(ltrim(trim($handle), '@')) ?? $refuse('Nobody has this username.');
        match (true) {
            $event->state() !== 'upcoming' => $refuse('The contest began already.'),
            // It would open problems that others keep secret from them
            $user->is($request->user()) => $refuse('Somebody else has to try it.'),
            $event->trials()->where('user_id', $user->user_handle)->exists() => $refuse('This person is a tester already.'),
            $event->trials()->count() >= self::MOST => $refuse('This contest has enough testers. The more people know it, the less secret it is.'),
            $this->plays($event, $user) => $refuse('This person plays in the contest, so they cannot try it before.'),
            default => null,
        };

        $trial = $event->trials()->create(['user_id' => $user->user_handle]);
        $user->notify(new SiteNotification('trial_invite', $event->title, "/trials/{$trial->id}", $request->user()));
        // The authors should know who reads their secret problems
        $authors = ProblemDraft::whereIn('problem_id', $event->allProblems()->where('is_secret', true)->pluck('problems.id'))->pluck('author_id')->unique()
            ->reject(fn (?string $author) => in_array($author, [null, $user->user_handle, $request->user()->user_handle], true));
        Notification::send(User::findMany($authors), new SiteNotification('trial_opened', $event->title, '/workshop', $user));

        return back()->with('success', 'The invitation is sent.');
    }

    public function destroy(GroupEvent $event, ContestTrial $trial): RedirectResponse
    {
        if ($trial->started_at) {
            throw ValidationException::withMessages(['trial' => 'This person has seen the problems already, so they stay a tester.']);
        }
        $trial->delete();

        return back()->with('success', 'Removed.');
    }

    /** In a championship also who plays only the qualifier: they can reach the final. */
    private function plays(GroupEvent $event, User $user): bool
    {
        $events = $event->championship_id ? GroupEvent::where('championship_id', $event->championship_id)->pluck('id') : [$event->id];

        return DB::table('contest_players')->whereIn('group_event_id', $events)->where('user_id', $user->user_handle)->exists();
    }

    /** @return list<int> the problems whose content this person may know now */
    private function open(GroupEvent $event, User $user): array
    {
        return [
            ...$event->problems->modelKeys(),
            ...ProblemDraft::openTo($user)->whereIn('problem_id', $event->allProblems->modelKeys())->pluck('problem_id'),
        ];
    }

    private function note(ContestTrial $trial, int $problem, bool $isOpen): ?array
    {
        $note = $trial->notes[$problem] ?? null;

        return $note && ! $isOpen ? ['level' => $note['level'], 'text' => ''] : $note;
    }
}
