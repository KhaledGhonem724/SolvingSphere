<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $user = function (Blueprint $table, string $column, bool $nullable = false) {
            $table->string($column)->nullable($nullable);
            $table->foreign($column)->references('user_handle')->on('users')->cascadeOnUpdate()->cascadeOnDelete();
        };

        // Either the chat of a group, or a private one between two people
        Schema::create('conversations', function (Blueprint $table) use ($user) {
            $table->id();
            $table->foreignId('group_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $user($table, 'first_id', true);
            $user($table, 'second_id', true);
            $table->timestamps();
            $table->unique(['first_id', 'second_id']);
            $table->index('second_id');
        });

        Schema::create('chat_messages', function (Blueprint $table) use ($user) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            $table->text('content');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        Schema::create('conversation_reads', function (Blueprint $table) use ($user) {
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $user($table, 'user_id');
            $table->unsignedBigInteger('last_read_id');
            $table->timestamps();
            $table->primary(['conversation_id', 'user_id']);
        });

        Schema::create('blocks', function (Blueprint $table) use ($user) {
            $user($table, 'blocker_id');
            $user($table, 'blocked_id');
            $table->timestamps();
            $table->primary(['blocker_id', 'blocked_id']);
            $table->index('blocked_id');
        });
    }

    public function down(): void
    {
        foreach (['blocks', 'conversation_reads', 'chat_messages', 'conversations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
