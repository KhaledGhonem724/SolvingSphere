<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Problem;
use App\Models\User;
use Illuminate\Database\Seeder;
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
    }
}
