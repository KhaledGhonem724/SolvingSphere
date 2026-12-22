<?php

namespace Database\Seeders;

use App\Models\PromptProblem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Loads the original Prompt Arena problems. Safe to run again after editing the data file. */
class PromptProblemSeeder extends Seeder
{
    public function run(): void
    {
        $problems = json_decode(file_get_contents(database_path('data/prompt_problems.json')), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($problems) {
            foreach ($problems as $position => $data) {
                $problem = PromptProblem::updateOrCreate(['slug' => $data['slug']], [
                    'title' => $data['title'],
                    'difficulty' => $data['difficulty'],
                    'statement' => $data['statement'],
                    'position' => $position,
                ]);

                $problem->tests()->delete();
                foreach (['samples' => true, 'hidden' => false] as $key => $isSample) {
                    foreach ($data[$key] as $test) {
                        $problem->tests()->create($test + ['is_sample' => $isSample]);
                    }
                }
            }
        });
    }
}
