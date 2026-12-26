<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const AUTHORITY = 'manage_contests';

    public function up(): void
    {
        // Null for a contest of the whole site, which also stays when the account of who made it goes
        Schema::table('group_events', fn (Blueprint $table) => $table->dropForeign(['user_id']));
        Schema::table('group_events', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable()->change();
            $table->string('user_id')->nullable()->change();
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->nullOnDelete();
        });

        Schema::table('contest_teams', function (Blueprint $table) {
            $table->string('captain_id')->nullable();
            $table->foreign('captain_id')->references('user_handle')->on('users')->cascadeOnUpdate()->nullOnDelete();
            // With it others join a team that was made for this contest only
            $table->string('code', 12)->nullable();
        });

        // The contest it was sent in. Null when it was sent from the page of the problem
        Schema::table('submissions', fn (Blueprint $table) => $table->foreignId('group_event_id')->nullable()->constrained()->nullOnDelete());

        // The seeder gives it to new sites
        $roles = DB::table('roles')->whereIn('name', ['Super Admin', 'Coach'])->pluck('id');
        if ($roles->isNotEmpty()) {
            DB::table('authorities')->insertOrIgnore(['name' => self::AUTHORITY, 'description' => 'Make contests for the whole site.', 'created_at' => now(), 'updated_at' => now()]);
            $authority = DB::table('authorities')->where('name', self::AUTHORITY)->value('id');
            DB::table('role_authority')->insertOrIgnore($roles->map(fn ($role) => ['role_id' => $role, 'authority_id' => $authority])->all());
        }
    }

    public function down(): void
    {
        DB::table('authorities')->where('name', self::AUTHORITY)->delete();
        Schema::table('submissions', fn (Blueprint $table) => $table->dropConstrainedForeignId('group_event_id'));
        Schema::table('contest_teams', function (Blueprint $table) {
            $table->dropForeign(['captain_id']);
            $table->dropColumn(['captain_id', 'code']);
        });
        DB::table('group_events')->whereNull('group_id')->orWhereNull('user_id')->delete();
        Schema::table('group_events', fn (Blueprint $table) => $table->dropForeign(['user_id']));
        Schema::table('group_events', function (Blueprint $table) {
            $table->unsignedBigInteger('group_id')->nullable(false)->change();
            $table->string('user_id')->nullable(false)->change();
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
        });
    }
};
