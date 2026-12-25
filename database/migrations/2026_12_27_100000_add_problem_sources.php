<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Names and links of problems on other sites. One is linked to a problem here once somebody adds it.
        Schema::create('external_problems', function (Blueprint $table) {
            $table->id();
            $table->string('website', 20);
            $table->string('code');
            $table->string('title');
            $table->string('link', 500);
            $table->string('difficulty', 10)->nullable();
            $table->integer('rating')->nullable();
            $table->text('tags')->nullable();
            $table->foreignId('problem_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['website', 'code']);
            $table->index(['website', 'rating']);
        });

        // Verified ones come from the other site. The rest is what the user says.
        Schema::create('external_solves', function (Blueprint $table) {
            $table->string('user_id');
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('external_problem_id')->constrained()->cascadeOnDelete();
            $table->boolean('verified')->default(false);
            $table->timestamp('solved_at');
            $table->primary(['user_id', 'external_problem_id']);
            $table->index('external_problem_id');
        });

        Schema::create('linked_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('user_id');
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('website', 20);
            $table->string('handle', 50);
            $table->string('status', 10)->default('waiting');
            $table->string('error')->nullable();
            // Where the next sync goes on, in the terms of that site
            $table->unsignedBigInteger('cursor')->default(0);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'website']);
        });
    }

    public function down(): void
    {
        foreach (['linked_accounts', 'external_solves', 'external_problems'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
