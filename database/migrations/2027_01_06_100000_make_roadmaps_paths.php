<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every addition used to count from 1 again, so several topics had the same place
        $seen = [];
        foreach (DB::table('roadmap_topic')->orderBy('order')->orderBy('id')->get(['id', 'roadmap_id', 'topic_id']) as $row) {
            if (isset($seen[$row->roadmap_id][$row->topic_id])) {
                DB::table('roadmap_topic')->where('id', $row->id)->delete();

                continue;
            }
            $seen[$row->roadmap_id][$row->topic_id] = true;
            DB::table('roadmap_topic')->where('id', $row->id)->update(['order' => count($seen[$row->roadmap_id])]);
        }
        Schema::table('roadmap_topic', fn (Blueprint $table) => $table->unique(['roadmap_id', 'topic_id']));

        Schema::create('roadmap_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roadmap_id')->constrained()->cascadeOnDelete();
            $this->user($table);
            // The link that a private roadmap was opened with. It stops working when the roadmap gets a new one.
            $table->string('token', 64)->nullable();
            $table->timestamps();
            $table->unique(['roadmap_id', 'user_id']);
        });

        // Topics that a user says are done, whatever is solved in them
        Schema::create('finished_topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $this->user($table);
            $table->timestamps();
            $table->unique(['topic_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finished_topics');
        Schema::dropIfExists('roadmap_user');
        Schema::table('roadmap_topic', fn (Blueprint $table) => $table->dropUnique(['roadmap_id', 'topic_id']));
    }

    private function user(Blueprint $table): void
    {
        $table->string('user_id');
        $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
    }
};
