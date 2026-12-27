<?php

namespace App\Services\Integrations;

use App\Models\IntegrationSetting;
use App\Services\Notifications\Notifier;
use App\Support\StoreTime;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Tells the administrators that a connected service does not work: at most one email per service and day, and only if
 * the "Integration problem" notification is switched on. A slow moment is normal, so a missing answer counts only
 * after three in half an hour; a refused key is reported at once.
 *
 * A mail server that does not work cannot be reported by email: see Settings → Email → Delivery history.
 */
class IntegrationProblem
{
    private const PATIENCE = 3;

    public static function refused(string $service, string $reason): void
    {
        self::tell($service, $reason);
    }

    public static function noAnswer(string $service, string $reason): void
    {
        try {
            $key = 'integration-problem:'.$service;
            Cache::add($key, 0, now()->addMinutes(30));

            if ((int) Cache::increment($key) >= self::PATIENCE) {
                self::tell($service, $reason);
            }
        } catch (Throwable) {
            // Counting must never get in the way of the order or shipment being worked on.
        }
    }

    private static function tell(string $service, string $reason): void
    {
        app(Notifier::class)->admins('admin_integration_failure', new IntegrationSetting, ['service' => $service, 'reason' => $reason], strtolower($service).':'.StoreTime::now()->toDateString());
    }
}
