<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('problems', function (Blueprint $table) {
            // Only its author and reviewers know it, until a contest with it starts
            $table->boolean('is_secret')->default(false)->index();
        });

        // How a problem was made: the programs behind its tests, and what the last check found
        Schema::create('problem_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('problem_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('author_id')->nullable();
            $table->foreign('author_id')->references('user_handle')->on('users')->cascadeOnUpdate()->nullOnDelete();
            // The tests that everybody sees, and those written by hand
            $table->mediumText('samples');
            $table->mediumText('manual');
            // One test for each line, which the generator reads
            $table->text('script');
            // Small random tests to compare the right solutions on
            $table->string('stress', 200)->default('');
            // {generator, validator, checker}: each {language, code} or null
            $table->mediumText('programs');
            // [{name, kind, language, code}], the main one first
            $table->mediumText('solutions');
            // Set while a check runs. A job of an older check stops when it sees another one.
            $table->uuid('check_id')->nullable();
            $table->mediumText('report')->nullable();
            // What the last check that passed was about
            $table->char('passed_hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('draft_reviewers', function (Blueprint $table) {
            $table->foreignId('problem_draft_id')->constrained()->cascadeOnDelete();
            $table->string('user_id');
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->text('note')->nullable();
            // One who left has still read it, and what they solve in a contest does not count
            $table->boolean('is_active')->default(true);
            $table->timestamp('seen_at')->nullable();
            // What they approved. A later change needs a new approval.
            $table->char('approved_hash', 64)->nullable();
            $table->timestamps();
            $table->primary(['problem_draft_id', 'user_id']);
            $table->index('user_id');
        });

        // The hidden tests of problems from the workshop, which can be big
        Schema::create('problem_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('problem_id')->constrained()->cascadeOnDelete();
            // True while a check works on them. The judge does not use them yet.
            $table->boolean('is_new')->default(false);
            $table->unsignedSmallInteger('position');
            $table->mediumText('input');
            $table->mediumText('output');
            $table->unique(['problem_id', 'is_new', 'position']);
        });
    }

    public function down(): void
    {
        foreach (['problem_tests', 'draft_reviewers', 'problem_drafts'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('problems', function (Blueprint $table) {
            $table->dropIndex(['is_secret']);
            $table->dropColumn('is_secret');
        });
    }
};
