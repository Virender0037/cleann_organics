<?php

return [
    /*
    | Guest cart recovery (App\Services\Storefront\GuestCartRecovery). A guest's cart is kept this many days after
    | its last change, so it survives the session expiring; the `guest_cart` cookie lasts as long. Expired copies
    | are ignored at once and deleted by the daily `carts:prune-guest` command.
    */
    'guest_retention_days' => (int) env('GUEST_CART_RETENTION_DAYS', 30),

    'guest_cookie' => 'guest_cart',
];
