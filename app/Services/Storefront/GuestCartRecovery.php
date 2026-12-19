<?php

namespace App\Services\Storefront;

use App\Models\GuestCart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Keeps a guest's cart when their session expires. The cart itself still lives in the session (CartService); this
 * keeps a copy in `guest_carts` under the SHA-256 of a random 64-character token. The token is stored only in the
 * guest's `guest_cart` cookie, which Laravel encrypts and marks httpOnly. When a later session has no cart, the copy
 * is put back into it.
 *
 * Security: only someone holding that browser's cookie can restore the cart (the database never holds the token
 * itself). The copy holds variant ids and quantities only: CartService rebuilds every line from the database, so
 * price, stock and availability are always rechecked and a client can never supply a price. The copy is deleted
 * when the cart is emptied or merged into a customer's cart at sign-in.
 */
class GuestCartRecovery
{
    private const NEW_TOKEN_ATTRIBUTE = 'guest_cart_token';

    public function __construct(private readonly Request $request) {}

    /** The saved cart for this browser, or [] (no cookie, unknown token or expired). */
    public function restore(): array
    {
        $token = $this->token();

        if ($token === null) {
            return [];
        }

        $saved = GuestCart::query()
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();

        return is_array($saved?->items) ? $saved->items : [];
    }

    /** Saves the cart ([variant_id => quantity]); an empty cart deletes the copy and the cookie. */
    public function save(array $items): void
    {
        if ($items === []) {
            $this->forget();

            return;
        }

        $token = $this->token() ?? Str::random(64);
        // A second save in this request (CartService saves after adding, then again after re-checking stock) must
        // reuse the token whose cookie is already queued, not start another copy.
        $this->request->attributes->set(self::NEW_TOKEN_ATTRIBUTE, $token);

        GuestCart::query()->updateOrCreate(
            ['token_hash' => hash('sha256', $token)],
            ['items' => $items, 'expires_at' => now()->addDays($this->retentionDays())],
        );

        Cookie::queue(Cookie::make(
            $this->cookieName(),
            $token,
            $this->retentionDays() * 24 * 60,
            config('session.path', '/'),
            config('session.domain'),
            config('session.secure'),
            true,   // httpOnly: scripts never see the token
            false,
            'lax',
        ));
    }

    public function forget(): void
    {
        $token = $this->token();

        if ($token !== null) {
            GuestCart::query()->where('token_hash', hash('sha256', $token))->delete();
        }

        Cookie::unqueue($this->cookieName()); // a cookie queued earlier in this request

        if ($this->request->cookies->has($this->cookieName())) {
            Cookie::queue(Cookie::forget($this->cookieName(), config('session.path', '/'), config('session.domain')));
        }

        $this->request->attributes->remove(self::NEW_TOKEN_ATTRIBUTE);
    }

    private function token(): ?string
    {
        $token = $this->request->attributes->get(self::NEW_TOKEN_ATTRIBUTE) ?? $this->request->cookie($this->cookieName());

        return is_string($token) && preg_match('/^[A-Za-z0-9]{64}$/', $token) ? $token : null;
    }

    private function cookieName(): string
    {
        return (string) config('cart.guest_cookie', 'guest_cart');
    }

    private function retentionDays(): int
    {
        return max(1, (int) config('cart.guest_retention_days', 30));
    }
}
