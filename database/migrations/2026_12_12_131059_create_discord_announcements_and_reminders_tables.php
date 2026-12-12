<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. The Hub's Announcements and Reminders in the Events channel, with the
     * webhook that posted each so it can be edited and Withdrawn after the setting changes.
     * Kept without foreign keys, so a record outlives a deleted Event or date until its
     * message is Withdrawn.
     */
    public function up(): void
    {
        Schema::create('discord_announcements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->unique();
            $table->text('posted_webhook')->nullable();
            $table->string('message_id', 32)->nullable();
            $table->string('rendered_hash', 64)->nullable();
            $table->text('failure')->nullable();
            $table->timestamp('announced_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });

        Schema::create('discord_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('event_id')->index();
            $table->unsignedBigInteger('event_occurrence_id')->unique();
            $table->text('posted_webhook')->nullable();
            $table->string('message_id', 32)->nullable();
            $table->string('rendered_hash', 64)->nullable();
            $table->text('failure')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('discord_reminders');
        Schema::dropIfExists('discord_announcements');
    }
};
