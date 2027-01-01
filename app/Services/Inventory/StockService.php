<?php

namespace App\Services\Inventory;

use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\Notifier;
use App\Support\AdminAccess;
use Illuminate\Support\Facades\DB;

/**
 * The one way stock changes. The variant's row is locked, so changes made at the same moment happen one after the
 * other, never below zero, and each leaves a movement with the balance before and after. watch() also records any
 * change saved on a ProductVariant elsewhere, so there is no silent path through the application.
 */
class StockService
{
    /** Describes the change being saved right now; empty = saved outside this service. */
    private static array $context = [];

    /**
     * @param  array{reason?: ?string, source?: string, order_id?: int, return_id?: int, once_key?: string}  $details
     */
    public function change(int $variantId, int $change, string $type, array $details = []): ?StockMovement
    {
        return $this->locked($variantId, fn (ProductVariant $variant) => $variant->stock_quantity + $change, $type, $details);
    }

    /**
     * Sets a counted total. $expected is the figure the person was looking at: if an order changed the stock since,
     * nothing is overwritten and StockChanged is thrown.
     */
    public function set(int $variantId, int $quantity, string $type, array $details = [], ?int $expected = null): ?StockMovement
    {
        return $this->locked($variantId, function (ProductVariant $variant) use ($quantity, $expected) {
            if ($expected !== null && $variant->stock_quantity !== $expected) {
                throw new StockChanged("Stock changed from {$expected} to {$variant->stock_quantity} while this page was open, probably because of an order. Check the figure and save again.");
            }

            return $quantity;
        }, $type, $details);
    }

    /** Whether something that may happen once (restocking a returned item) already happened. */
    public function happened(string $onceKey): bool
    {
        return StockMovement::where('once_key', $onceKey)->exists();
    }

    private function locked(int $variantId, callable $target, string $type, array $details): ?StockMovement
    {
        return DB::transaction(function () use ($variantId, $target, $type, $details) {
            $variant = ProductVariant::withTrashed()->lockForUpdate()->findOrFail($variantId);

            // Checked under the lock, so a repeated request adds nothing instead of failing.
            if (isset($details['once_key']) && $this->happened($details['once_key'])) {
                return null;
            }

            $quantity = $target($variant);

            if ($quantity < 0) {
                throw new InsufficientStock("Only {$variant->stock_quantity} in stock.");
            }

            if ($quantity === $variant->stock_quantity) {
                return null;
            }

            self::$context = ['type' => $type] + $details;

            try {
                $variant->stock_quantity = $quantity;
                $variant->save();
            } finally {
                self::$context = [];
            }

            return StockMovement::where('product_variant_id', $variantId)->latest('id')->first();
        });
    }

    /** Sets the description for variants that are created inside $work (form, import). */
    public static function describe(string $type, array $details, callable $work): mixed
    {
        self::$context = ['type' => $type] + $details;

        try {
            return $work();
        } finally {
            self::$context = [];
        }
    }

    public static function watch(): void
    {
        ProductVariant::created(fn (ProductVariant $variant) => self::record($variant, 0, self::$context['type'] ?? 'variant_created'));
        ProductVariant::updated(function (ProductVariant $variant) {
            if ($variant->wasChanged('stock_quantity')) {
                self::record($variant, (int) $variant->getOriginal('stock_quantity'), self::$context['type'] ?? 'direct');
            }
        });
    }

    private static function record(ProductVariant $variant, int $before, string $type): void
    {
        $after = (int) $variant->stock_quantity;

        if ($after === $before) {
            return;
        }

        $context = self::$context;
        $admin = request()->routeIs('admin.*') ? AdminAccess::user() : null;
        $customer = $admin ? null : request()->user();

        StockMovement::create([
            'product_id' => $variant->product_id, 'product_variant_id' => $variant->id, 'sku' => $variant->sku, 'product_name' => $variant->product?->name,
            'quantity_before' => $before, 'change' => $after - $before, 'quantity_after' => $after,
            'type' => $type, 'reason' => $context['reason'] ?? null,
            'source' => $context['source'] ?? ($admin ? 'admin' : ($customer ? 'storefront' : 'system')),
            'order_id' => $context['order_id'] ?? null, 'return_id' => $context['return_id'] ?? null,
            'user_id' => $admin?->id ?? $customer?->id, 'actor_name' => $admin?->name ?? ($customer ? 'Customer' : 'System'),
            'once_key' => $context['once_key'] ?? null,
        ]);

        // Only when the level is crossed, so a slow seller does not cause an email with every order.
        $limit = (int) $variant->low_stock_quantity;

        $moment = (string) StockMovement::where('product_variant_id', $variant->id)->max('id');

        if ($after <= 0 && $before > 0) {
            app(Notifier::class)->admins('admin_out_of_stock', $variant, [
                'product_name' => $variant->product?->name ?? 'A product', 'sku' => (string) $variant->sku,
                'order_url' => route('admin.inventory.out-of-stock.index'),
            ], $moment);
        }

        // Straight from plenty to nothing: the sold-out message says it all, when it is switched on.
        if ($after <= $limit && $before > $limit && ! ($after <= 0 && app(NotificationTemplates::class)->enabled('admin_out_of_stock'))) {
            app(Notifier::class)->admins('admin_low_stock', $variant, [
                'product_name' => $variant->product?->name ?? 'A product', 'sku' => (string) $variant->sku, 'stock_quantity' => (string) $after,
                'order_url' => route('admin.inventory.low-stock.index'),
            ], $moment);
        }
    }
}
