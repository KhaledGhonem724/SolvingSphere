<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Different spellings of one tag. A copy is kept here: a migration must not change when the app does. */
    private const ALIASES = [
        'breadth-first search' => 'Breadth First Search',
        'depth-first search' => 'Depth First Search',
        'greedy algorithm' => 'Greedy Algorithms',
        'hashmap' => 'Hash Maps',
        'set' => 'Sets',
    ];

    public function up(): void
    {
        Schema::create('problem_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('user_id');
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('problem_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('step')->default(0);
            // Null when the reviews are finished or the user stopped them
            $table->date('due_on')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'problem_id']);
            $table->index(['user_id', 'due_on']);
        });

        // Problems solved before today are reviewed too
        DB::table('submissions')
            ->join('users', 'users.user_handle', '=', 'submissions.owner_id')
            ->join('problems', 'problems.id', '=', 'submissions.problem_id')
            ->where('submissions.status', 'done')->where('submissions.result', 'succeeded')
            ->groupBy('submissions.owner_id', 'submissions.problem_id')
            ->selectRaw('submissions.owner_id, submissions.problem_id, MAX(submissions.created_at) as solved_at')
            ->get()->chunk(200)->each(fn ($rows) => DB::table('problem_reviews')->insert($rows->map(fn ($row) => [
                'user_id' => $row->owner_id, 'problem_id' => $row->problem_id,
                'due_on' => Carbon::parse($row->solved_at)->addDays(3)->toDateString(),
                'created_at' => now(), 'updated_at' => now(),
            ])->values()->all()));

        $this->mergeTags();
    }

    /** Only drops the table: merged tags cannot be told apart again. */
    public function down(): void
    {
        Schema::dropIfExists('problem_reviews');
    }

    private function mergeTags(): void
    {
        $groups = DB::table('tags')->orderBy('id')->get(['id', 'name'])
            ->groupBy(fn ($tag) => strtolower(self::ALIASES[strtolower($tag->name)] ?? $tag->name));

        foreach ($groups as $key => $tags) {
            $name = collect(self::ALIASES)->first(fn ($alias) => strtolower($alias) === $key);
            // The spelling used most is kept when the list above does not name one
            $keep = $tags->firstWhere('name', $name)
                ?? $tags->sortByDesc(fn ($tag) => DB::table('problem_tag')->where('tag_id', $tag->id)->count())->first();

            foreach ($tags->where('id', '!=', $keep->id) as $tag) {
                foreach (['problem_tag' => 'problem_id', 'blog_tag' => 'blog_id'] as $table => $column) {
                    $rows = DB::table($table)->where('tag_id', $tag->id)->pluck($column)
                        ->map(fn ($id) => [$column => $id, 'tag_id' => $keep->id])->all();
                    DB::table($table)->insertOrIgnore($rows);
                    DB::table($table)->where('tag_id', $tag->id)->delete();
                }
                DB::table('tags')->where('id', $tag->id)->delete();
            }

            if ($name && $keep->name !== $name) {
                DB::table('tags')->where('id', $keep->id)->update(['name' => $name]);
            }
        }
    }
};
