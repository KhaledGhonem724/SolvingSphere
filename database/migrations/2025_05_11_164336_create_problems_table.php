<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('problems', function (Blueprint $table) {
            $table->id();
            $table->string('problem_handle')->unique();
            $table->string('link', 500);
            $table->string('website');
            $table->string('title');
            $table->string('timelimit');
            $table->string('memorylimit');
            $table->mediumText('statement');
            $table->mediumText('testcases');
            $table->mediumText('notes')->nullable();
            $table->timestamps();
            
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('problems');
    }
};