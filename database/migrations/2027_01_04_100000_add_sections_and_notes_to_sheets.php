<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sheet_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sheet_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->unsignedSmallInteger('position');
        });

        Schema::table('sheet_problem', function (Blueprint $table) {
            // Problems without a section come before the first one
            $table->foreignId('section_id')->nullable()->constrained('sheet_sections')->nullOnDelete();
            $table->text('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sheet_problem', function (Blueprint $table) {
            $table->dropConstrainedForeignId('section_id');
            $table->dropColumn('note');
        });
        Schema::dropIfExists('sheet_sections');
    }
};
