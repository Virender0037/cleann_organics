<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Who confirmed or refused a payment by hand, when, and for how much. Rows are only ever added. */
    public function up(): void
    {
        Schema::create('payment_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('admin_name')->nullable(); // kept even if the account is removed later
            $table->string('action', 40);
            $table->decimal('amount', 10, 2);
            $table->string('note', 500)->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            // Filled in only for things that may happen once per payment, so the database itself refuses a second one.
            $table->string('once_key', 60)->nullable()->unique();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_audits');
    }
};
