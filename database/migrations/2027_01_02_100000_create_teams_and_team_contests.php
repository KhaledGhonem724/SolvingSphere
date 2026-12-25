<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $user = function (Blueprint $table, string $column, bool $stays = false) {
            $table->string($column)->nullable($stays);
            $key = $table->foreign($column)->references('user_handle')->on('users')->cascadeOnUpdate();
            $stays ? $key->nullOnDelete() : $key->cascadeOnDelete();
        };

        Schema::create('teams', function (Blueprint $table) use ($user) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $user($table, 'captain_id', true);
            $user($table, 'coach_id', true);
            $table->timestamps();
            $table->unique(['group_id', 'name']);
        });

        Schema::create('team_members', function (Blueprint $table) use ($user) {
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            // active, or invited until the person says yes
            $table->string('status', 20)->default('invited');
            $table->boolean('is_reserve')->default(false);
            $table->timestamps();
            $table->primary(['team_id', 'user_id']);
            $table->index('user_id');
        });

        // A team in one contest, with the name it had then: the results stay when the team changes or goes
        Schema::create('contest_teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 60);
            // Filled when the results are final. Ratings are counted from the places.
            $table->unsignedSmallInteger('place')->nullable();
            $table->timestamps();
            $table->unique(['group_event_id', 'team_id']);
            $table->index('team_id');
        });

        // Who plays for it. The key keeps one person out of two teams of the same contest.
        Schema::create('contest_players', function (Blueprint $table) use ($user) {
            $table->foreignId('group_event_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            $table->foreignId('contest_team_id')->constrained()->cascadeOnDelete();
            $table->primary(['group_event_id', 'user_id']);
            $table->index('contest_team_id');
            $table->index('user_id');
        });

        // A question of a contestant, or an announcement, which has an answer and no question
        Schema::create('contest_questions', function (Blueprint $table) use ($user) {
            $table->id();
            $table->foreignId('group_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('problem_id')->nullable()->constrained()->nullOnDelete();
            $user($table, 'user_id', true);
            $table->string('question', 1000)->nullable();
            $table->string('answer', 1000)->nullable();
            $table->dateTime('answered_at')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
        });

        Schema::table('group_events', function (Blueprint $table) {
            $table->boolean('for_teams')->default(false);
            // The scoreboard stops for the last minutes, until a coach shows the results
            $table->unsignedSmallInteger('freeze_minutes')->default(0);
            $table->dateTime('revealed_at')->nullable();
            // When the places of the teams were written down
            $table->dateTime('settled_at')->nullable();
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->dateTime('seeking_team_at')->nullable();
            $table->string('seeking_note', 150)->nullable();
        });

        // The scoreboard asks for the solutions of some problems between two times
        Schema::table('submissions', fn (Blueprint $table) => $table->index(['problem_id', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('submissions', fn (Blueprint $table) => $table->dropIndex(['problem_id', 'created_at']));
        Schema::table('group_members', fn (Blueprint $table) => $table->dropColumn(['seeking_team_at', 'seeking_note']));
        Schema::table('group_events', fn (Blueprint $table) => $table->dropColumn(['for_teams', 'freeze_minutes', 'revealed_at', 'settled_at']));
        foreach (['contest_questions', 'contest_players', 'contest_teams', 'team_members', 'teams'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
