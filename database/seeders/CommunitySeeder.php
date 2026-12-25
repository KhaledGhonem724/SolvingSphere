<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Problem;
use App\Models\Submission;
use App\Models\Training;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** Sample communities, the first of them ICPC Pharos with its logo. Needs users; uses problems when there are some. */
class CommunitySeeder extends Seeder
{
    private const COMMUNITIES = [
        ['name' => 'ICPC Pharos', 'type' => 'university', 'city' => 'Alexandria', 'color' => '#A5152A', 'art' => 'lighthouse', 'membership' => 'apply',
            'tagline' => 'Train for the ICPC with Pharos University',
            'description' => 'Weekly sheets, live contests and coaches who follow your progress, all in one place.'],
        ['name' => 'Delta Coders', 'type' => 'university', 'city' => 'Mansoura', 'color' => '#1D5FAE', 'membership' => 'apply'],
        ['name' => 'Night Owls', 'type' => 'study_group', 'city' => null, 'color' => '#4B3F92', 'membership' => 'open'],
        ['name' => 'Nile Girls Code', 'type' => 'club', 'city' => 'Cairo', 'color' => '#0F766E', 'membership' => 'open'],
    ];

    public function run(): void
    {
        $users = User::orderBy('created_at')->orderBy('user_handle')->limit(24)->get();
        if ($users->count() < 8) {
            $users = $users->concat(User::factory()->count(12)->create());
        }

        foreach (self::COMMUNITIES as $index => $fields) {
            $slug = str($fields['name'])->slug()->toString();
            if (Group::where('slug', $slug)->exists()) {
                continue;
            }

            $owner = $users[$index];
            $group = Group::create($fields + ['slug' => $slug, 'is_public' => true, 'owner_id' => $owner->user_handle]);
            $number = fn () => $group->asksUniversityNumber() ? (string) fake()->unique()->numberBetween(202200000, 202699999) : null;

            foreach ($users->reject(fn ($user) => $user->is($owner))->values()->take($index === 0 ? 20 : 6) as $place => $user) {
                $group->people()->attach($user->user_handle, [
                    'role' => $place === 0 ? 'admin' : ($place <= 2 ? 'coach' : 'member'),
                    'status' => $place > 3 && $group->membership === 'apply' && $place % 4 === 0 ? 'requested' : 'active',
                    'university_number' => $number(),
                ]);
            }
            $group->people()->attach($owner->user_handle, ['role' => 'admin', 'status' => 'active', 'university_number' => $number()]);

            $problems = Problem::orderBy('id')->limit(8 - $index)->pluck('id')->mapWithKeys(fn ($id, $position) => [$id => ['position' => $position]]);
            foreach ($problems->isEmpty() ? [] : [['Weekly round 7', now()->subHour()], ['Weekly round 8', now()->addWeek()->setTime(18, 0)]] as [$title, $start]) {
                $group->events()->create([
                    'type' => 'contest', 'title' => $title, 'user_id' => $owner->user_handle,
                    'starts_at' => $start, 'ends_at' => $start->copy()->addHours(3),
                ])->problems()->sync($problems);
            }
        }

        $pharos = Group::firstWhere('slug', 'icpc-pharos');
        if ($pharos && ! $pharos->logo) {
            Storage::disk('local')->put($path = 'community-logos/icpc-pharos.png', file_get_contents(__DIR__.'/files/icpc-pharos.png'));
            $pharos->update(['logo' => $path]);
        }
        if ($pharos && $pharos->trainings()->doesntExist()) {
            $this->trainings($pharos);
        }
        if ($pharos && $pharos->teams()->doesntExist()) {
            $this->teams($pharos);
        }
    }

    /** Teams, a finished contest that gave them points, one that runs with its scoreboard frozen, and two people without a team. */
    private function teams(Group $group): void
    {
        $people = $group->members()->wherePivot('role', '!=', 'coach')->where('users.user_handle', '!=', $group->owner_id)->pluck('users.user_handle');
        $coach = $group->members()->wherePivot('role', 'coach')->first()?->user_handle ?? $group->owner_id;
        $teams = collect(['Off By One', 'Lighthouse', 'Null Pointers', 'Two Pointers'])->zip($people->chunk(3)->map->values())
            ->filter(fn ($pair) => $pair[1]?->count() === 3)
            ->map(function ($pair) use ($group, $coach) {
                $team = $group->teams()->create(['name' => $pair[0], 'captain_id' => $pair[1][0], 'coach_id' => $coach]);
                $team->people()->attach($pair[1]->all(), ['status' => 'active']);

                return $team;
            });
        foreach ($people->slice($teams->count() * 3)->take(2) as $handle) {
            $group->people()->updateExistingPivot($handle, ['seeking_team_at' => now(), 'seeking_note' => 'Free on Saturdays']);
        }

        $problems = Problem::orderBy('id')->where('website', Problem::OWN_SITE)->limit(8)->pluck('id');
        if ($problems->count() < 4 || $teams->isEmpty()) {
            return;
        }
        $contest = function (string $title, Carbon $start, array $more) use ($group, $coach, $problems, $teams) {
            $event = $group->events()->create($more + [
                'type' => 'contest', 'title' => $title, 'user_id' => $coach, 'for_teams' => true, 'freeze_minutes' => 60,
                'starts_at' => $start, 'ends_at' => $start->copy()->addHours(3),
            ]);
            $event->problems()->sync($problems->mapWithKeys(fn ($id, $place) => [$id => ['position' => $place]]));
            foreach ($teams as $number => $team) {
                $players = $team->members()->pluck('users.user_handle')->all();
                $event->entries()->create(['team_id' => $team->id, 'name' => $team->name])->setPlayers($players);
                // The first teams are faster and solve more
                foreach ($problems->take(7 - $number) as $place => $problem) {
                    $solved = $start->copy()->addMinutes(8 + $place * (18 + 4 * $number) + $number * 3);
                    foreach (range(0, ($place + $number) % 3) as $left) {
                        $at = $solved->copy()->subMinutes(5 * $left);
                        if ($at->lt(now())) {
                            Submission::forceCreate([
                                'owner_id' => $players[$place % 3], 'problem_id' => $problem, 'code' => '', 'language' => 'other', 'status' => 'done',
                                'result' => $left === 0 && $place < 6 - $number ? 'succeeded' : 'failed',
                                'oj_response' => $left === 0 && $place < 6 - $number ? 'Accepted' : 'Wrong answer', 'created_at' => $at,
                            ]);
                        }
                    }
                }
            }

            return $event;
        };
        $contest('Team round 1', now()->subWeek()->setTime(18, 0), ['revealed_at' => now()->subWeek()->setTime(21, 30)]);
        $running = $contest('Team round 2', now()->subMinutes(135)->startOfMinute(), []);
        $running->questions()->create(['user_id' => $people[0], 'problem_id' => $problems[1], 'question' => 'Can the numbers be negative?', 'answer' => 'Yes, see the limits.', 'answered_at' => now()->subHour(), 'is_public' => true]);
        $running->questions()->create(['user_id' => $people[3] ?? $people[0], 'question' => 'Is the order of the output important?']);
    }

    /** Three levels: one to join, one in its fourth week with students, and one that a coach fills. */
    private function trainings(Group $group): void
    {
        $coach = $group->members()->wherePivot('role', 'coach')->first() ?? $group->owner;
        $problems = Problem::orderBy('id')->limit(40)->pluck('id');
        $level = fn (int $number, string $title, string $status, array $topics, Carbon $start) => tap(
            $group->trainings()->create(['level' => $number, 'title' => $title, 'status' => $status, 'coach_id' => $coach->user_handle, 'min_attended' => intdiv(count($topics) * 2, 3)]),
            function (Training $training) use ($topics, $start, $problems) {
                foreach ($topics as $index => $topic) {
                    $opens = $start->copy()->addWeeks($index);
                    $training->weeks()->create([
                        'title' => $topic, 'opens_at' => $opens, 'session_at' => $opens->copy()->addDays(2)->setTime(19, 0), 'place' => 'Lab 3',
                    ])->problems()->sync($problems->slice($index * 5 % max(1, $problems->count()), 5)->values()
                        ->mapWithKeys(fn ($id, $position) => [$id => ['position' => $position]]));
                }
            },
        );
        $level(0, 'Foundations', 'open', ['C++ basics', 'Loops', 'Arrays', 'Strings', 'Functions', 'Final contest'], today()->addDays(3));
        $running = $level(1, 'Problem solving', 'open', ['Time complexity', 'Sorting', 'Two pointers', 'Binary search', 'Prefix sums', 'Greedy', 'Recursion', 'Bitmasks'], today()->subWeeks(3)->subDays(3));
        $level(2, 'Contest ready', 'coach', ['Graphs', 'Dynamic programming', 'Number theory', 'Segment trees'], today()->addWeeks(6));

        // Some students keep up, some fall behind
        $students = $group->members()->wherePivot('role', 'member')->limit(8)->get();
        $running->enrolled()->attach($students->modelKeys());
        foreach ($running->weeks()->with('problems')->get() as $index => $week) {
            if (! $week->isOpen()) {
                break;
            }
            foreach ($students as $place => $student) {
                foreach ($week->problems->take(max(0, 5 - intdiv($index * $place, 4))) as $problem) {
                    Submission::forceCreate([
                        'owner_id' => $student->user_handle, 'problem_id' => $problem->id, 'code' => '', 'language' => 'other', 'oj_response' => 'Accepted', 'status' => 'done',
                        'result' => 'succeeded', 'created_at' => $week->opens_at->copy()->addHours(20 + $place),
                    ]);
                }
            }
            if ($index < 3) {
                $week->attendees()->attach($students->filter(fn ($student, $place) => ($place + $index) % 4 !== 3)->modelKeys());
                $week->update(['attendance_at' => $week->session_at]);
            }
        }
    }
}
