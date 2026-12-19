<?php

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Removes the name, phone number, street address and notes from old orders of customers who deleted their account,
 * once config('privacy.order_personal_data_retention_months') has passed. City, state, PIN code, amounts, taxes,
 * items and payments stay. Does nothing until a period is configured, and only reports without --force.
 */
class PurgeOrderPersonalData extends Command
{
    private const REMOVED = 'Removed';

    protected $signature = 'orders:purge-personal-data {--force : Remove the data (default is a dry run)}';

    protected $description = 'Remove personal details from old orders of deleted accounts (dry run unless --force)';

    public function handle(): int
    {
        $months = config('privacy.order_personal_data_retention_months');

        if (! is_numeric($months) || (int) $months < 1) {
            $this->info('No retention period is configured (ORDER_PERSONAL_DATA_RETENTION_MONTHS), so nothing is removed.');

            return self::SUCCESS;
        }

        $query = Order::query()
            ->whereHas('user', fn (Builder $user) => $user->whereNotNull('anonymized_at'))
            ->where('created_at', '<', now()->subMonthsNoOverflow((int) $months))
            ->where(fn (Builder $order) => $order->whereNull('shipping_name')->orWhere('shipping_name', '!=', self::REMOVED));

        $count = $query->count();

        if (! $this->option('force')) {
            $this->info("{$count} order(s) of deleted accounts are older than {$months} month(s). Nothing changed (dry run); back up the database, then add --force.");

            return self::SUCCESS;
        }

        $removed = $query->toBase()->update([
            'shipping_name' => self::REMOVED, 'shipping_phone' => null,
            'shipping_address_line_1' => self::REMOVED, 'shipping_address_line_2' => null,
            'billing_name' => null, 'billing_phone' => null,
            'billing_address_line_1' => null, 'billing_address_line_2' => null,
            'notes' => null,
        ]);

        $this->info("Removed personal details from {$removed} order(s).");

        return self::SUCCESS;
    }
}
