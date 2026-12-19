<?php

namespace App\Console\Commands;

use App\Models\GuestCart;
use Illuminate\Console\Command;

/** Deletes saved guest carts past their retention (config/cart.php). Scheduled daily in routes/console.php. */
class PruneGuestCarts extends Command
{
    protected $signature = 'carts:prune-guest';

    protected $description = 'Delete saved guest carts whose retention period has passed';

    public function handle(): int
    {
        $deleted = GuestCart::query()->where('expires_at', '<=', now())->delete();

        $this->info("Deleted {$deleted} expired guest cart(s).");

        return self::SUCCESS;
    }
}
