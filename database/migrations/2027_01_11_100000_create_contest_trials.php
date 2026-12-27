<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who tries a contest in secret before it starts
        Schema::create('contest_trials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_event_id')->constrained()->cascadeOnDelete();
            $table->string('user_id');
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            // From then on the person knows the problems
            $table->timestamp('started_at')->nullable();
            // By the id of the problem: how hard it was, and what the author should know
            $table->json('notes')->nullable();
            $table->timestamps();
            $table->unique(['group_event_id', 'user_id']);
        });

        // Apart from the other solutions, so that no list, ranking or profile says anything about a secret problem
        Schema::create('trial_tries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contest_trial_id')->constrained()->cascadeOnDelete();
            $table->foreignId('problem_id')->constrained()->cascadeOnDelete();
            $table->mediumText('code');
            $table->string('language', 20);
            $table->string('status', 20)->default('queued');
            $table->string('result', 20)->default('');
            $table->string('oj_response')->nullable();
            $table->json('judge_results')->nullable();
            $table->timestamps();
        });

        // What the coach or the staff writes about a problem of this contest
        Schema::table('group_event_problem', fn (Blueprint $table) => $table->text('editorial')->nullable());

        // The staff said that it does not count in its contest
        Schema::table('submissions', fn (Blueprint $table) => $table->timestamp('voided_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('submissions', fn (Blueprint $table) => $table->dropColumn('voided_at'));
        Schema::table('group_event_problem', fn (Blueprint $table) => $table->dropColumn('editorial'));
        Schema::drop('trial_tries');
        Schema::drop('contest_trials');
    }
};
