<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest cart recovery: a copy of a guest's cart ([variant_id => quantity] only, never prices) keyed by the SHA-256
 * of a random token kept in the guest's encrypted, httpOnly `guest_cart` cookie. It lets the cart survive the
 * session expiring. Additive: no existing table changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_carts', function (Blueprint $table) {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->text('items');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_carts');
    }
};
