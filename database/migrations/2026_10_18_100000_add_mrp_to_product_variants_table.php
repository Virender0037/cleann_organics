<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive only — no existing column or row is changed.
     *
     * A per-variant comparison price (MRP) shown struck through next to the real selling price, with the discount
     * percentage derived from the two. Display-only: the selling price (single/standard/discount tiers) stays the only
     * price used by cart, checkout, payments, invoices and shipping. Off and empty for every existing variant.
     */
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->decimal('mrp', 10, 2)->nullable()->after('discount_price');
            $table->boolean('mrp_enabled')->default(false)->after('mrp');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropColumn(['mrp', 'mrp_enabled']);
        });
    }
};
