<?php

use App\Services\Payment\RazorpayConfig;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Money a customer paid a second time for the same order. It used to exist only inside payments.meta, where no
        // report could add it up.
        Schema::create('duplicate_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('gateway_payment_id', 60)->unique();
            $table->unsignedBigInteger('amount_paise');
            $table->boolean('is_test')->default(false);
            $table->timestamp('received_at')->nullable()->index();
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('payments', function (Blueprint $table) {
            // "bank_transfer:<reference>" of money that was credited to an order. Unique, so the same transfer cannot
            // be credited to a second order, also not by two people at the same moment.
            $table->string('credited_reference', 160)->nullable()->unique();
            $table->index(['status', 'paid_at']);
        });

        DB::table('payments')->where('payment_method', 'razorpay')->where('meta', 'like', '%duplicate_captures%')->orderBy('id')->chunkById(200, function ($payments) {
            foreach ($payments as $payment) {
                $mode = $payment->gateway_mode ?? app(RazorpayConfig::class)->legacyMode();

                foreach ((json_decode((string) $payment->meta, true) ?: [])['duplicate_captures'] ?? [] as $extra) {
                    if (filled($extra['gateway_payment_id'] ?? null)) {
                        DB::table('duplicate_payments')->insertOrIgnore([
                            'payment_id' => $payment->id, 'order_id' => $payment->order_id, 'gateway_payment_id' => $extra['gateway_payment_id'],
                            'amount_paise' => (int) ($extra['amount_paise'] ?? 0), 'is_test' => $mode === 'test',
                            'received_at' => isset($extra['detected_at']) ? Carbon::parse($extra['detected_at'])->utc() : $payment->updated_at, 'created_at' => now(),
                        ]);
                    }
                }
            }
        });
    }

    /** Not reversed: financial records. */
    public function down(): void {}
};
