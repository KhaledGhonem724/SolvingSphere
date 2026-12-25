<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Only what the games need. No real name, age, email or picture of a child is kept.
        Schema::create('children', function (Blueprint $table) {
            $table->id();
            $table->string('parent_id')->index();
            $table->foreign('parent_id')->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('player_number', 10)->unique();
            $table->string('pin');
            $table->string('nickname', 20);
            $table->string('avatar', 20);
            $table->timestamp('last_played_at')->nullable();
            $table->timestamps();
        });

        Schema::create('child_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->string('level', 30);
            $table->unsignedTinyInteger('stars');
            // The blocks of the last right answer
            $table->mediumText('blocks')->nullable();
            $table->timestamps();
            $table->unique(['child_id', 'level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('child_progress');
        Schema::dropIfExists('children');
    }
};
