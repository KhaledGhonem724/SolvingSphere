<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The numbers of the user on that site: rating, solved problems and so on
        Schema::table('linked_accounts', fn (Blueprint $table) => $table->mediumText('profile')->nullable());
    }

    public function down(): void
    {
        Schema::table('linked_accounts', fn (Blueprint $table) => $table->dropColumn('profile'));
    }
};
