<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            // Laravel's own columns, but users have a text key and are the only ones notified
            $table->string('notifiable_type');
            $table->string('notifiable_id');
            $table->foreign('notifiable_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            // The kinds of notification the user turned off
            $table->json('muted_notifications')->nullable();
        });

        Schema::table('problems', function (Blueprint $table) {
            // easy, medium or hard. Null when the source does not say.
            $table->string('difficulty')->nullable()->index();
        });

        foreach (['hard', 'medium', 'easy'] as $level) {
            DB::table('problems')->whereNull('difficulty')->whereIn('id', DB::table('problem_tag')
                ->join('tags', 'tags.id', '=', 'problem_tag.tag_id')
                ->whereRaw('LOWER(tags.name) = ?', [$level])
                ->select('problem_tag.problem_id'))->update(['difficulty' => $level]);
        }
    }

    public function down(): void
    {
        Schema::table('problems', function (Blueprint $table) {
            $table->dropIndex(['difficulty']);
            $table->dropColumn('difficulty');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('muted_notifications'));
        Schema::dropIfExists('notifications');
    }
};
