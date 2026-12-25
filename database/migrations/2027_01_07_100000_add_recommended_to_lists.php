<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LISTS = ['sheets', 'topics', 'roadmaps'];

    private const OLD = 'Hide containers.';

    private const NEW = 'Recommend sheets, topics and roadmaps.';

    public function up(): void
    {
        foreach (self::LISTS as $list) {
            // When the staff marked it as recommended. Null for the others
            Schema::table($list, fn (Blueprint $table) => $table->timestamp('recommended_at')->nullable());
        }
        // Nothing used this authority before
        $this->describe(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->describe(self::NEW, self::OLD);
        foreach (self::LISTS as $list) {
            Schema::table($list, fn (Blueprint $table) => $table->dropColumn('recommended_at'));
        }
    }

    private function describe(string $from, string $to): void
    {
        DB::table('authorities')->where(['name' => 'manage_containers', 'description' => $from])->update(['description' => $to]);
    }
};
