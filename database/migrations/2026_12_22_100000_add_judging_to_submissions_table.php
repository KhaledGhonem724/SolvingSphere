<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            // queued, running, done or error. Submissions made before this were already judged.
            $table->string('status')->default('done');
            $table->json('judge_results')->nullable();
            // null, queued, running, done or error
            $table->string('hint_status')->nullable();
            $table->timestamp('hint_requested_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn(['status', 'judge_results', 'hint_status', 'hint_requested_at']);
        });
    }
};
