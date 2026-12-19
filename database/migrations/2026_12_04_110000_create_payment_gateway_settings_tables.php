<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Razorpay configuration managed in Admin → Settings → Payment Gateway (2026-12-04). Additive only.
 *  - payment_gateway_settings: one row per gateway; Test and Live credentials kept apart; secrets encrypted with
 *    APP_KEY (Eloquent `encrypted` cast). No row = the old .env credentials keep working unchanged.
 *  - payment_gateway_audits: who changed what and when. Never holds a secret value.
 *  - payments.gateway_mode / gateway_key_id: the mode and key a payment attempt was created with, so it is
 *    verified with those credentials after a mode switch or key rotation. Existing Razorpay payments get the mode of
 *    the .env key they were made with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_settings', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 30)->unique();
            $table->boolean('enabled')->default(false);
            $table->string('mode', 10)->default('test');
            $table->string('test_key_id', 64)->nullable();
            $table->text('test_key_secret')->nullable();
            $table->text('test_webhook_secret')->nullable();
            $table->string('test_previous_key_id', 64)->nullable();
            $table->text('test_previous_key_secret')->nullable();
            $table->string('live_key_id', 64)->nullable();
            $table->text('live_key_secret')->nullable();
            $table->text('live_webhook_secret')->nullable();
            $table->string('live_previous_key_id', 64)->nullable();
            $table->text('live_previous_key_secret')->nullable();
            $table->string('connection_status', 20)->nullable();
            $table->string('connection_message', 255)->nullable();
            $table->string('connection_mode', 10)->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('revision')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_gateway_audits', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 30)->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->text('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('gateway_mode', 10)->nullable()->after('gateway_order_id');
            $table->string('gateway_key_id', 64)->nullable()->after('gateway_mode');
        });

        // Existing Razorpay payments all used the .env key: record its mode now, while that key is still there.
        if (preg_match('/^rzp_(test|live)_/', (string) config('services.razorpay.key'), $match)) {
            DB::table('payments')->whereNotNull('gateway_order_id')->update(['gateway_mode' => $match[1]]);
        }
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['gateway_mode', 'gateway_key_id']);
        });
        Schema::dropIfExists('payment_gateway_audits');
        Schema::dropIfExists('payment_gateway_settings');
    }
};
