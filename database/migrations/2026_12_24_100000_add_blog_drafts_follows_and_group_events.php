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

        Schema::table('blogs', fn (Blueprint $table) => $table->boolean('is_draft')->default(false));
        // The answer the author of a question chose
        Schema::table('comments', fn (Blueprint $table) => $table->boolean('is_accepted')->default(false));

        Schema::create('blog_bookmarks', function (Blueprint $table) use ($user) {
            $user($table, 'user_id');
            $table->foreignId('blog_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['user_id', 'blog_id']);
        });

        Schema::create('follows', function (Blueprint $table) use ($user) {
            $user($table, 'follower_id');
            $user($table, 'followed_id');
            $table->timestamps();
            $table->primary(['follower_id', 'followed_id']);
            $table->index('followed_id');
        });

        Schema::create('group_posts', function (Blueprint $table) use ($user) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            // Set on a reply. Replies have no replies of their own.
            $table->foreignId('parent_id')->nullable()->constrained('group_posts')->cascadeOnDelete();
            $table->text('content');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
            $table->index(['group_id', 'parent_id']);
        });

        // Assignments and contests: a list of problems with an end time
        Schema::create('group_events', function (Blueprint $table) use ($user) {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            $table->string('type'); // assignment or contest
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamps();
            $table->index(['group_id', 'ends_at']);
        });

        Schema::create('group_event_problem', function (Blueprint $table) {
            $table->foreignId('group_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('problem_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->primary(['group_event_id', 'problem_id']);
            $table->index('problem_id');
        });
    }

    public function down(): void
    {
        foreach (['group_event_problem', 'group_events', 'group_posts', 'follows', 'blog_bookmarks'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('comments', fn (Blueprint $table) => $table->dropColumn('is_accepted'));
        Schema::table('blogs', fn (Blueprint $table) => $table->dropColumn('is_draft'));
    }
};
