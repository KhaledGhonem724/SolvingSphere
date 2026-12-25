<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('children', function (Blueprint $table) {
            $table->string('hat', 20)->nullable();
            $table->string('theme', 20)->default('sky');
        });

        // The days on which a child solved something. Streaks and badges are counted from them.
        Schema::create('child_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->date('day');
            $table->unique(['child_id', 'day']);
        });

        // What was played before this counts too
        foreach (DB::table('child_progress')->get(['child_id', 'created_at', 'updated_at']) as $row) {
            foreach (array_filter([$row->created_at, $row->updated_at]) as $time) {
                DB::table('child_days')->insertOrIgnore(['child_id' => $row->child_id, 'day' => substr($time, 0, 10)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('child_days');
        Schema::table('children', fn (Blueprint $table) => $table->dropColumn(['hat', 'theme']));
    }
};
