<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pivot tables that old migrations described but never created, because their file names had no date. */
    private const GROUP_ITEMS = ['blog', 'sheet', 'topic'];

    public function up(): void
    {
        foreach (self::GROUP_ITEMS as $item) {
            Schema::create("group_{$item}", function (Blueprint $table) use ($item) {
                $table->id();
                $table->foreignId('group_id')->constrained()->cascadeOnDelete();
                $table->foreignId("{$item}_id")->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['group_id', "{$item}_id"]);
            });
        }

        Schema::create('user_badge', function (Blueprint $table) {
            $table->id();
            $table->string('user_id');
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'badge_id']);
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->string('status')->default('visible');
        });

        Schema::table('group_members', function (Blueprint $table) {
            // active, requested (waiting for a group admin) or invited (waiting for the user)
            $table->string('status')->default('active');
            $table->unique(['group_id', 'user_id']);
        });

        Schema::table('badges', function (Blueprint $table) {
            // A badge with a metric is given automatically at the threshold; one without is given by staff
            $table->string('metric')->nullable();
            $table->unsignedInteger('threshold')->nullable();
            $table->text('link')->nullable()->change();
            $table->string('owner_id')->nullable()->change();
        });

        Schema::table('announcements', function (Blueprint $table) {
            // everyone or admins. For admins, authority_id can narrow it down to one authority
            $table->string('audience')->default('everyone');
            $table->unsignedBigInteger('authority_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // The nullable columns stay nullable: rows without a value would make the change fail
        Schema::table('announcements', fn (Blueprint $table) => $table->dropColumn('audience'));
        Schema::table('badges', fn (Blueprint $table) => $table->dropColumn(['metric', 'threshold']));
        Schema::table('group_members', function (Blueprint $table) {
            $table->dropUnique(['group_id', 'user_id']);
            $table->dropColumn('status');
        });
        Schema::table('groups', fn (Blueprint $table) => $table->dropColumn('status'));

        foreach (['user_badge', 'group_blog', 'group_sheet', 'group_topic'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
