<?php

use App\Support\AdminRoles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cancellation, return, refund and stock history. Two fixed lists become free text so new steps fit; every existing
     * value is kept. Money in the new tables is whole paise.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_status', 30)->default('pending')->change();
        });
        Schema::table('returns', function (Blueprint $table) {
            $table->string('status', 30)->default('requested')->change();
        });

        Schema::table('orders', function (Blueprint $table) {
            // Set once, when the first line is cancelled: the totals as the customer placed the order.
            $table->json('original_totals')->nullable();
        });
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedInteger('cancelled_quantity')->default(0); // `quantity` is what is still ordered
        });

        Schema::create('order_cancellations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('open_order_id')->nullable()->unique()->constrained('orders')->restrictOnDelete(); // one open request per order
            $table->string('scope', 10)->default('full');          // full, partial
            $table->string('status', 20)->default('requested');    // requested, processing, approved, rejected
            $table->string('courier_state', 20)->nullable();       // asked, unknown, refused, confirmed
            $table->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 500);
            $table->string('requested_by_type', 10);               // customer, staff
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requester_name')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decider_name')->nullable();
            $table->string('decision_note', 500)->nullable();      // shown to the customer when rejected
            $table->unsignedBigInteger('refund_paise')->default(0);
            $table->timestamp('courier_asked_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
            $table->index(['order_id', 'id']);
        });

        Schema::create('order_cancellation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_cancellation_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('gross_paise')->default(0);
            $table->unsignedBigInteger('discount_paise')->default(0);
            $table->unsignedBigInteger('tax_paise')->default(0);   // included in the price
            $table->unsignedBigInteger('net_paise')->default(0);
            $table->unique(['order_cancellation_id', 'order_item_id'], 'cancellation_item_unique');
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->string('requested_by_type', 10)->default('customer');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); // staff member who opened it
            $table->string('created_by_name')->nullable();
            $table->string('override_reason', 500)->nullable();
            $table->string('customer_message', 500)->nullable();   // explanation the customer sees
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decider_name')->nullable();
            $table->string('courier_name', 100)->nullable();
            $table->string('courier_reference', 100)->nullable();
            $table->date('pickup_date')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('inspected_at')->nullable();
            $table->string('inspector_name')->nullable();
            $table->string('inspection_note', 1000)->nullable();
            $table->timestamp('closed_at')->nullable();
        });
        Schema::table('return_items', function (Blueprint $table) {
            $table->unsignedInteger('accepted_quantity')->nullable();
            $table->unsignedInteger('restocked_quantity')->nullable();
            $table->string('condition_note', 500)->nullable();
        });
        Schema::create('return_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
            $table->string('path');                                // private disk, server-made name
            $table->string('mime', 40);
            $table->unsignedInteger('size');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_number', 40)->unique();         // also sent to Razorpay as the receipt
            $table->string('request_key', 120)->unique();          // the same request twice is the same refund
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('return_id')->nullable()->constrained('returns')->nullOnDelete();
            $table->foreignId('order_cancellation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 30);                          // cancellation, return, duplicate_payment, late_payment, manual, razorpay_dashboard
            $table->string('channel', 20);                         // razorpay, manual
            $table->boolean('is_test')->default(false);
            $table->boolean('is_duplicate_payment')->default(false);
            $table->unsignedBigInteger('amount_paise');
            $table->string('status', 20)->default('pending_approval');
            $table->string('reason', 500);
            $table->string('gateway_payment_id', 60)->nullable();
            $table->string('gateway_refund_id', 60)->nullable()->unique();
            $table->string('payout_method', 40)->nullable();       // manual: how the money was sent
            $table->string('payout_reference', 100)->nullable();
            $table->boolean('outcome_unknown')->default(false);    // sent, but Razorpay's answer never arrived
            $table->string('failure_reason', 500)->nullable();
            foreach (['requested', 'approved', 'processed'] as $step) {
                $table->foreignId($step.'_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string($step.'_by_name')->nullable();
            }
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
            $table->index(['payment_id', 'status']);
            $table->index(['status', 'processed_at']);
            $table->index(['order_id', 'id']);
            $table->index('gateway_payment_id');
        });
        Schema::create('refund_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->constrained()->restrictOnDelete();
            $table->string('event', 40);
            $table->string('source', 20);                          // staff, customer, razorpay, system
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('actor_name')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['refund_id', 'id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            // No foreign keys: the history of a deleted product stays complete.
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('product_variant_id');
            $table->string('sku')->nullable();
            $table->string('product_name')->nullable();
            $table->unsignedInteger('quantity_before');
            $table->integer('change');
            $table->unsignedInteger('quantity_after');
            $table->string('type', 30);
            $table->string('reason', 500)->nullable();
            $table->string('source', 20);                          // admin, storefront, import, system
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('return_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('once_key', 80)->nullable()->unique();  // something that may happen once, e.g. restocking a returned item
            $table->timestamp('created_at')->nullable();
            $table->index(['product_variant_id', 'id']);
            $table->index(['type', 'created_at']);
            $table->index('created_at');
            $table->index('order_id');
        });

        // Where the history starts. Nothing is invented about the time before: one labelled line with today's stock.
        DB::table('product_variants')->orderBy('id')->chunkById(500, function ($variants) {
            $names = DB::table('products')->whereIn('id', $variants->pluck('product_id'))->pluck('name', 'id');
            DB::table('stock_movements')->insert($variants->map(fn ($variant) => [
                'product_id' => $variant->product_id, 'product_variant_id' => $variant->id, 'sku' => $variant->sku, 'product_name' => $names[$variant->product_id] ?? null,
                'quantity_before' => 0, 'change' => (int) $variant->stock_quantity, 'quantity_after' => (int) $variant->stock_quantity,
                'type' => 'opening_balance', 'reason' => 'Stock when movement history was installed', 'source' => 'system', 'actor_name' => 'System',
                'once_key' => 'opening:'.$variant->id, 'created_at' => now(),
            ])->all());
        });

        AdminRoles::sync();
    }

    /** Not reversed: these are financial and stock records. */
    public function down(): void {}
};
