<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('problems', function (Blueprint $table) {
            $table->string('type', 20)->default('code')->index();
            // What the page shows for this type: the broken code, the options, the tables...
            $table->mediumText('details')->nullable();
            // What nobody but the staff may see: hidden tests, the right solution, the answer
            $table->mediumText('judge')->nullable();
        });

        // Was a list of three languages
        Schema::table('submissions', function (Blueprint $table) {
            $table->string('language', 20)->default('python')->change();
        });
    }

    public function down(): void
    {
        Schema::table('problems', function (Blueprint $table) {
            $table->dropIndex(['type']);
            $table->dropColumn(['type', 'details', 'judge']);
        });
    }
};
