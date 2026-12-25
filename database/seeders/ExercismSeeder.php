<?php

namespace Database\Seeders;

use App\Models\Problem;
use App\Services\ProblemWriter;
use Illuminate\Database\Seeder;

/**
 * Problems based on Exercism's exercises. The tests are theirs, under the MIT license in database/data/EXERCISM_LICENSE.
 * The statements, solutions and explanations are ours. Safe to run again.
 */
class ExercismSeeder extends Seeder
{
    private const LINK = 'https://github.com/exercism/problem-specifications/tree/main/exercises/';

    public function run(ProblemWriter $writer, ?int $limit = null): void
    {
        foreach (array_slice(self::problems(), 0, $limit) as $data) {
            $link = self::LINK.$data['slug'];
            if (Problem::where('website', Problem::EXERCISM)->where('link', $link)->exists()) {
                continue;
            }

            // The writer runs the solution on every test before it saves
            $writer->save(new Problem(['website' => Problem::EXERCISM, 'link' => $link]), $data + ['type' => 'code', 'language' => 'python']);
        }
    }

    public static function problems(): array
    {
        return json_decode(file_get_contents(database_path('data/exercism_problems.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
