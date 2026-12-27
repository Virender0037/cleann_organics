<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Services\Payment\RazorpayConfig;
use App\Services\Shipping\Exceptions\NimbusPostException;
use App\Services\Shipping\NimbusPostConfig;
use App\Services\Shipping\NimbusPostService;
use App\Support\MailDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Which outside services are set up, in one place. "Connected" is only ever shown for a check that really ran;
 * having all settings filled in is called "Set up". Setting names may be shown, values never.
 */
class IntegrationStatusController extends Controller
{
    private const NIMBUS_CHECK = 'integrations.nimbuspost.last_check';

    public function index(RazorpayConfig $razorpay, NimbusPostService $nimbus, GoogleSignInConfig $google): View
    {
        $mode = $razorpay->mode();
        $settings = $razorpay->settings();
        $liveSecrets = $razorpay->webhookSecrets();
        $check = Cache::get(self::NIMBUS_CHECK);

        return view('admin.settings.integrations.index', [
            'razorpay' => [
                'enabled' => $razorpay->isEnabled(),
                'mode' => $mode,
                'webhook' => filled($liveSecrets[$mode] ?? null),
                'connection' => $settings?->connection_status,
                'connection_mode' => $settings?->connection_mode,
                'checked_at' => $settings?->last_checked_at,
            ],
            'nimbus' => [
                'configured' => $nimbus->isConfigured(),
                'missing' => $nimbus->isEnabled() ? $nimbus->missingConfiguration() : ['NIMBUSPOST_ENABLED=true'],
                'check' => is_array($check) ? ['ok' => (bool) $check['ok'], 'message' => (string) $check['message'], 'at' => Carbon::parse($check['at'])] : null,
            ],
            'google' => [
                'enabled' => $google->isEnabled(),
                'credentials' => $google->hasCredentials(),
                'everyone' => $google->isOpenToEveryone(),
                'testers' => count($google->testerEmails()),
            ],
            'mail' => ['problem' => MailDelivery::problem()],
        ]);
    }

    /** Read-only: lists the pickup warehouses. Never creates an order, shipment or pickup. */
    public function checkNimbus(NimbusPostService $nimbus): RedirectResponse
    {
        if (! $nimbus->isConfigured()) {
            return back()->with('error', 'NimbusPost is not set up yet, so there is nothing to check.');
        }

        try {
            $warehouses = $nimbus->warehouses();
            $wanted = (string) app(NimbusPostConfig::class)->get('warehouse_id');
            $found = collect($warehouses)->contains(fn ($warehouse) => (string) data_get($warehouse, 'warehouse_id', data_get($warehouse, 'id')) === $wanted);
            [$ok, $message] = $found
                ? [true, 'NimbusPost accepted the API key, and your pickup warehouse was found.']
                : [false, 'NimbusPost accepted the API key, but the chosen pickup warehouse was not found in the account.'];
        } catch (\Throwable $e) {
            report($e);
            [$ok, $message] = [false, $e instanceof NimbusPostException ? $e->getMessage() : 'NimbusPost could not be reached. Try again in a few minutes.'];
        }

        Cache::forever(self::NIMBUS_CHECK, ['ok' => $ok, 'message' => $message, 'at' => now()->toIso8601String()]);

        return back()->with($ok ? 'success' : 'error', $message);
    }
}
