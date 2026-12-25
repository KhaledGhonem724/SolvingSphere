<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            // The name in the link of its page: /c/icpc-pharos
            $table->string('slug', 60)->nullable()->unique();
            // university, club or study_group
            $table->string('type', 20)->default('study_group');
            $table->string('city', 60)->nullable();
            $table->string('tagline', 150)->nullable();
            $table->string('color', 7)->default('#1F4E79');
            // balloons or lighthouse: the drawing on top of its page
            $table->string('art', 20)->default('balloons');
            $table->string('logo')->nullable();
            // Groups that exist already stay closed to visitors until their owner opens the page
            $table->boolean('is_public')->default(false);
        });

        DB::table('groups')->orderBy('id')->each(function ($group) {
            $base = rtrim(Str::limit(Str::slug($group->name), 50, ''), '-') ?: 'community';
            $taken = DB::table('groups')->where('slug', $base)->exists();
            DB::table('groups')->where('id', $group->id)->update(['slug' => $taken ? "{$base}-{$group->id}" : $base]);
        });

        Schema::table('group_members', function (Blueprint $table) {
            // admin, coach or member
            $table->string('role', 20)->default('member')->change();
            $table->string('university_number', 30)->nullable();
        });
    }

    public function down(): void
    {
        DB::table('group_members')->where('role', 'coach')->update(['role' => 'member']);
        Schema::table('group_members', function (Blueprint $table) {
            $table->enum('role', ['admin', 'member'])->default('member')->change();
            $table->dropColumn('university_number');
        });
        Schema::table('groups', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'type', 'city', 'tagline', 'color', 'art', 'logo', 'is_public']);
        });
    }
};
