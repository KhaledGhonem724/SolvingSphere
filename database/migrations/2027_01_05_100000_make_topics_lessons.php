<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            // The explanation, in Markdown
            $table->mediumText('lesson')->nullable();
            // Videos and articles: [{type, title, url}]
            $table->json('resources')->nullable();
            // Where other problems about it are found
            $table->foreignId('tag_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('topic_items', function (Blueprint $table) {
            // Null when the difficulty of the problem fits here too
            $table->string('level', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('topic_items', fn (Blueprint $table) => $table->dropColumn('level'));
        Schema::table('topics', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tag_id');
            $table->dropColumn(['lesson', 'resources']);
        });
    }
};
