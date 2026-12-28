<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A solution keeps the number of its contest when that is deleted. Without it, it would look like one that was sent from the
     * page of the problem, and count in a contest of a community at the same time.
     */
    public function up(): void
    {
        Schema::table('submissions', fn (Blueprint $table) => $table->dropForeign(['group_event_id']));
    }

    public function down(): void
    {
        DB::table('submissions')->whereNotNull('group_event_id')->whereNotIn('group_event_id', DB::table('group_events')->select('id'))->update(['group_event_id' => null]);
        Schema::table('submissions', fn (Blueprint $table) => $table->foreign('group_event_id')->references('id')->on('group_events')->nullOnDelete());
    }
};
