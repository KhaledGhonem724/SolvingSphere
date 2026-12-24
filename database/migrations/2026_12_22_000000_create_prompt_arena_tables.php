<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prompt_problems', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->enum('difficulty', ['easy', 'medium', 'hard']);
            $table->text('statement');
            $table->unsignedInteger('position');
            $table->timestamps();
        });

        Schema::create('prompt_problem_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prompt_problem_id')->constrained()->cascadeOnDelete();
            $table->longText('input');
            $table->longText('expected');
            $table->boolean('is_sample')->default(false);
        });

        Schema::create('prompt_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prompt_problem_id')->constrained()->cascadeOnDelete();
            $table->string('owner_id');
            $table->foreign('owner_id')->references('user_handle')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->text('prompt');
            $table->enum('status', ['queued', 'running', 'done', 'error'])->default('queued');
            $table->mediumText('code')->nullable();
            $table->unsignedInteger('passed')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->json('results')->nullable();
            $table->json('score_parts')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->string('error')->nullable();
            // Usage, to track what each attempt costs
            $table->string('model')->nullable();
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedInteger('model_ms')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'prompt_problem_id']);
            $table->index(['owner_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prompt_attempts');
        Schema::dropIfExists('prompt_problem_tests');
        Schema::dropIfExists('prompt_problems');
    }
};
