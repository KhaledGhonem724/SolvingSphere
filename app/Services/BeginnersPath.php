<?php

namespace App\Services;

use App\Models\Problem;
use App\Models\Roadmap;
use App\Models\Tag;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\ExercismSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** The ready roadmap for beginners in database/data/beginners_path, made only of problems that are judged here. */
class BeginnersPath
{
    /**
     * Makes it as a private draft of this user, who can then change it like any other roadmap.
     *
     * @throws RuntimeException When the user has it already, or some of its problems are not on this site
     */
    public function createFor(User $user): Roadmap
    {
        $path = self::content();

        return DB::transaction(function () use ($user, $path) {
            // One at a time, so that running it twice does not make two
            User::whereKey($user->user_handle)->lockForUpdate()->first();
            if (Roadmap::where('owner_id', $user->user_handle)->where('title', $path['title'])->exists()) {
                throw new RuntimeException("{$user->user_handle} already has this roadmap.");
            }
            $ids = $this->problemIds(array_merge(...array_column($path['stations'], 'problems')));

            $roadmap = $this->draft(new Roadmap, $user, $path);
            foreach ($path['stations'] as $station) {
                $topic = $this->draft(new Topic, $user, [
                    'lesson' => self::lesson($station['lesson']),
                    'tag_id' => Tag::where('name', $station['tag'])->value('id'),
                ] + $station);
                $topic->addProblems(collect($station['problems'])->map(fn (string $name) => $ids[$name]));
                $roadmap->addTopic($topic);
            }

            return $roadmap;
        });
    }

    /** @return array{title: string, description: string, stations: list<array<string, mixed>>} */
    public static function content(): array
    {
        return json_decode(file_get_contents(database_path('data/beginners_path/path.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function lesson(string $name): string
    {
        return str_replace("\r\n", "\n", file_get_contents(database_path("data/beginners_path/{$name}.md")));
    }

    /**
     * @template T of Roadmap|Topic
     *
     * @param  T  $list
     * @return T
     */
    private function draft(Roadmap|Topic $list, User $user, array $data): Roadmap|Topic
    {
        $list->fill(array_intersect_key($data, array_flip(['title', 'description', 'lesson', 'resources', 'tag_id'])) + ['owner_id' => $user->user_handle]);
        $list->setVisibility('private');
        $list->save();

        return $list;
    }

    /**
     * Problems from Exercism are named by their exercise, and those of this site by their title.
     *
     * @param  list<string>  $names
     * @return array<string, int>
     */
    private function problemIds(array $names): array
    {
        $links = array_map(fn (string $name) => ExercismSeeder::LINK.$name, $names);
        $ids = Problem::where('website', Problem::EXERCISM)->whereIn('link', $links)->get(['id', 'link'])
            ->mapWithKeys(fn (Problem $problem) => [substr($problem->link, strlen(ExercismSeeder::LINK)) => $problem->id])->all()
            + Problem::where('website', Problem::OWN_SITE)->whereIn('title', $names)->pluck('id', 'title')->all();

        if ($missing = array_diff($names, array_keys($ids))) {
            throw new RuntimeException('These problems are not on this site: '.implode(', ', $missing));
        }

        return $ids;
    }
}
