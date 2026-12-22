<?php

namespace Database\Seeders;

use App\Models\Badge;
use Illuminate\Database\Seeder;

class BadgeSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['First Solve', 'Solve your first problem', 'solved_problems', 1],
            ['Problem Solver', 'Solve 10 problems', 'solved_problems', 10],
            ['Prompt Rookie', 'Solve a Prompt Arena problem', 'arena_solved', 1],
            ['Prompt Engineer', 'Solve 10 Prompt Arena problems', 'arena_solved', 10],
            ['Consistency King', 'Come back 7 days in a row', 'max_streak', 7],
            ['Rising Voice', 'Reach a social score of 10 with your blogs', 'social_score', 10],
        ] as [$title, $goal, $metric, $threshold]) {
            Badge::firstOrCreate(['title' => $title], compact('goal', 'metric', 'threshold'));
        }
    }
}
