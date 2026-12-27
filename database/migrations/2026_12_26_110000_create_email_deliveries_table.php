<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per notification and recipient: what was sent for which event, and how far it got. No message text, no plain address. */
    public function up(): void
    {
        Schema::create('email_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 60);
            $table->string('event_key', 120);         // e.g. order_placed:order:15
            $table->char('recipient_hash', 64);
            $table->text('recipient');                // encrypted
            $table->text('variables')->nullable();    // encrypted, needed to send again
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('status', 20)->default('queued'); // queued, sending, accepted, failed, retrying
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('last_error')->nullable(); // one of our own fixed sentences
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
            $table->unique(['event_key', 'recipient_hash']);
            $table->index(['status', 'created_at']);
            $table->index(['type', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_deliveries');
    }
};
