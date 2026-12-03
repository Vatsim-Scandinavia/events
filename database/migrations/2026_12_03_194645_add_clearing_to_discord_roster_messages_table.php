<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. When the Roster channel was last cleared up to, the end of the
     * Occurrence that cleared it, and why and when Clearing was last turned down.
     */
    public function up(): void
    {
        Schema::table('discord_roster_messages', function (Blueprint $table) {
            $table->timestamp('cleared_through')->nullable()->after('failure');
            $table->text('clearing_failure')->nullable()->after('cleared_through');
            $table->timestamp('clearing_failed_at')->nullable()->after('clearing_failure');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('discord_roster_messages', function (Blueprint $table) {
            $table->dropColumn(['cleared_through', 'clearing_failure', 'clearing_failed_at']);
        });
    }
};
