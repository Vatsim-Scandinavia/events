<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every Section has a name. Those saved without one are named "Section", for staff to rename.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('event_sections')->whereNull('label')->orWhere('label', '')->update(['label' => 'Section']);

        Schema::table('event_sections', function (Blueprint $table) {
            $table->string('label', 40)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('event_sections', function (Blueprint $table) {
            $table->string('label', 40)->nullable()->change();
        });
    }
};
