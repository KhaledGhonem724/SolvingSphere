<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('championships', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('user_id')->nullable();
            $table->foreign('user_id')->references('user_handle')->on('users')->cascadeOnUpdate()->nullOnDelete();
            // Teams of each community that go to the final, and the best of the others from all communities together
            $table->unsignedTinyInteger('places')->default(2);
            $table->unsignedTinyInteger('wildcards')->default(0);
            // When the teams of the final were chosen
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        // Its two contests: the qualifier and the final
        Schema::table('group_events', function (Blueprint $table) {
            $table->foreignId('championship_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('round', 20)->nullable();
        });

        Schema::table('contest_teams', function (Blueprint $table) {
            // The community it played for. It stays when the team goes
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            // In a final: its entry in the qualifier, and how it came in ("community" or "wildcard")
            $table->foreignId('source_id')->nullable()->constrained('contest_teams')->nullOnDelete();
            $table->string('seat', 20)->nullable();
            // In a qualifier: when it gave its place in the final to the next one
            $table->timestamp('declined_at')->nullable();
            $table->unique(['group_event_id', 'source_id']);
        });
        DB::table('contest_teams')->whereNotNull('team_id')
            ->update(['group_id' => DB::raw('(select teams.group_id from teams where teams.id = contest_teams.team_id)')]);
    }

    public function down(): void
    {
        DB::table('group_events')->whereNotNull('championship_id')->delete();
        // A foreign key needs an index, and the one on two columns may be the one that it uses
        Schema::table('contest_teams', function (Blueprint $table) {
            $table->dropForeign(['source_id']);
            $table->dropForeign(['group_id']);
            $table->index('group_event_id', 'contest_teams_event_for_a_moment');
        });
        Schema::table('contest_teams', function (Blueprint $table) {
            $table->dropUnique(['group_event_id', 'source_id']);
            $table->dropColumn(['source_id', 'group_id', 'seat', 'declined_at']);
            $table->dropIndex('contest_teams_event_for_a_moment');
        });
        Schema::table('group_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('championship_id');
            $table->dropColumn('round');
        });
        Schema::drop('championships');
    }
};
