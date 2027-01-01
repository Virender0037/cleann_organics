<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Time limit for unpaid online orders. Orders that exist already get none, so nothing old expires by itself. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('payment_expires_at')->nullable()->index();
            $table->timestamp('payment_checked_at')->nullable();
            $table->string('payment_review', 300)->nullable();
            $table->timestamp('expired_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_expires_at']);
            $table->dropIndex(['expired_at']);
            $table->dropColumn(['payment_expires_at', 'payment_checked_at', 'payment_review', 'expired_at']);
        });
    }
};
