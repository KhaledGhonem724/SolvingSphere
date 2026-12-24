<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $user = function (Blueprint $table, string $column) {
            $table->string($column);
            $table->foreign($column)->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
        };

        Schema::create('trainings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            // The coach who leads it. The training stays when their account goes.
            $table->string('coach_id')->nullable();
            $table->foreign('coach_id')->references('user_handle')->on('users')->cascadeOnUpdate()->nullOnDelete();
            $table->unsignedTinyInteger('level');
            $table->string('title', 150);
            $table->text('description')->nullable();
            // draft, open, coach (a coach adds the students) or closed
            $table->string('status', 20)->default('draft');
            // What a student needs to finish: a part of every sheet, a number of sessions and maybe a contest
            $table->unsignedTinyInteger('min_solved')->default(60);
            $table->unsignedTinyInteger('min_attended')->default(0);
            $table->foreignId('final_event_id')->nullable()->constrained('group_events')->nullOnDelete();
            $table->timestamps();
            $table->index(['group_id', 'level']);
        });

        Schema::create('training_weeks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150)->nullable();
            // Its problems are hidden from the students until then
            $table->dateTime('opens_at');
            $table->dateTime('session_at')->nullable();
            $table->unsignedSmallInteger('session_minutes')->default(120);
            $table->string('place', 100)->nullable();
            $table->string('slides_url', 500)->nullable();
            $table->string('recording_url', 500)->nullable();
            // When a coach marked who came. Until then nobody is absent.
            $table->dateTime('attendance_at')->nullable();
            $table->timestamps();
            $table->index(['training_id', 'opens_at']);
        });

        Schema::create('training_week_problem', function (Blueprint $table) {
            $table->foreignId('training_week_id')->constrained()->cascadeOnDelete();
            $table->foreignId('problem_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->primary(['training_week_id', 'problem_id']);
            $table->index('problem_id');
        });

        Schema::create('training_enrollments', function (Blueprint $table) use ($user) {
            $table->foreignId('training_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
            $table->primary(['training_id', 'user_id']);
            $table->index('user_id');
        });

        // One row for each student who came
        Schema::create('training_attendances', function (Blueprint $table) use ($user) {
            $table->foreignId('training_week_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            $table->timestamps();
            $table->primary(['training_week_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        foreach (['training_attendances', 'training_enrollments', 'training_week_problem', 'training_weeks', 'trainings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
