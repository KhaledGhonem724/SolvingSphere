<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A problem is in a sheet or topic once, and has a place in it. */
return new class extends Migration
{
    private const LISTS = ['sheet_problem' => 'sheet_id', 'topic_items' => 'topic_id'];

    public function up(): void
    {
        foreach (self::LISTS as $table => $list) {
            Schema::table($table, fn (Blueprint $columns) => $columns->unsignedSmallInteger('position')->default(0));

            $seen = [];
            foreach (DB::table($table)->orderBy('id')->get(['id', $list, 'problem_id']) as $row) {
                if (isset($seen[$row->{$list}][$row->problem_id])) {
                    DB::table($table)->where('id', $row->id)->delete();

                    continue;
                }
                $seen[$row->{$list}][$row->problem_id] = true;
                DB::table($table)->where('id', $row->id)->update(['position' => count($seen[$row->{$list}])]);
            }

            Schema::table($table, fn (Blueprint $columns) => $columns->unique([$list, 'problem_id']));
        }
    }

    public function down(): void
    {
        foreach (self::LISTS as $table => $list) {
            Schema::table($table, function (Blueprint $columns) use ($list) {
                $columns->dropUnique([$list, 'problem_id']);
                $columns->dropColumn('position');
            });
        }
    }
};
