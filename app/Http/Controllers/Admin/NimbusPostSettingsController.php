<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IntegrationAudit;
use App\Models\IntegrationSetting;
use App\Services\Integrations\IntegrationStore;
use App\Services\Shipping\Exceptions\NimbusPostException;
use App\Services\Shipping\NimbusPostConfig;
use App\Services\Shipping\NimbusPostService;
use App\Support\ConfirmsAdminPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/** Settings → NimbusPost. The page itself only ever makes the two read-only calls: list warehouses, check a pincode. */
class NimbusPostSettingsController extends Controller
{
    use ConfirmsAdminPassword;

    public function __construct(private NimbusPostConfig $config, private NimbusPostService $nimbus, private IntegrationStore $store) {}

    public function show(): View
    {
        $settings = $this->config->settings();

        return view('admin.settings.nimbuspost.index', [
            'settings' => $settings,
            'enabled' => $this->nimbus->isEnabled(),
            'configured' => $this->nimbus->isConfigured(),
            'missing' => $this->nimbus->missingConfiguration(),
            'maskedKey' => $this->config->maskedKey(),
            'secretSaved' => filled($this->config->get('api_secret')),
            'sources' => collect(['api_key', 'api_secret', 'warehouse_id', 'pickup_pincode'])->mapWithKeys(fn ($key) => [$key => $this->config->source($key)]),
            'warehouses' => $settings?->option('warehouses') ?? [],
            'warehouseId' => (string) $this->config->get('warehouse_id'),
            'pincode' => (string) $this->config->get('pickup_pincode'),
            'autoPickup' => (bool) $this->config->get('auto_pickup'),
            'history' => IntegrationAudit::where('integration', IntegrationSetting::NIMBUSPOST)->latest('id')->limit(15)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:255', 'starts_with:npk_'],
            'api_secret' => ['nullable', 'string', 'max:255'],
            'warehouse_id' => ['nullable', 'string', 'max:100'],
            'pickup_pincode' => ['nullable', 'digits:6'],
            'auto_pickup' => ['nullable', 'boolean'],
            'revision' => ['required', 'integer', 'min:0'],
        ], ['api_key.starts_with' => 'NimbusPost v2 keys start with npk_. Check that you pasted the key, not the secret.']);
        $this->confirmAdminPassword($request);

        $warehouse = $data['warehouse_id'] ?? null;
        $pincode = $data['pickup_pincode'] ?? null;
        $chosen = collect($this->config->settings()?->option('warehouses') ?? [])->firstWhere('id', $warehouse);

        $this->store->save(IntegrationSetting::NIMBUSPOST, [
            'warehouse_id' => $warehouse,
            'pickup_pincode' => $pincode ?: ($chosen['pincode'] ?? null), // the warehouse knows its own pincode
            'auto_pickup' => $request->boolean('auto_pickup'),
        ], ['api_key' => $data['api_key'] ?? null, 'api_secret' => $data['api_secret'] ?? null], (int) $data['revision'], $this->nimbus->isEnabled());

        return back()->with('success', 'NimbusPost settings saved. Test the connection next.');
    }

    public function switch(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'revision' => ['required', 'integer', 'min:0']]);
        $this->confirmAdminPassword($request);
        $on = (bool) $data['enabled'];

        if ($on && $this->nimbus->missingConfiguration() !== []) {
            return back()->with('error', 'Fill in the missing settings first.');
        }

        $this->store->save(IntegrationSetting::NIMBUSPOST, [], [], (int) $data['revision'], $on, $on ? 'enabled' : 'disabled');

        return back()->with('success', $on
            ? 'NimbusPost is on. Shipments can be booked from orders.'
            : 'NimbusPost is off for new bookings. Existing shipments can still be tracked and cancelled.');
    }

    /** Lists the warehouses: proves the key pair works and fills the warehouse choice. Books nothing. */
    public function check(): RedirectResponse
    {
        try {
            $warehouses = array_map(self::warehouse(...), $this->nimbus->warehouses());
            $wanted = (string) $this->config->get('warehouse_id');
            $found = $wanted !== '' && in_array($wanted, array_column($warehouses, 'id'), true);
            $message = 'NimbusPost accepted the key. '.match (true) {
                $warehouses === [] => 'The account has no pickup warehouse yet: add one in NimbusPost.',
                $found => 'Your pickup warehouse was found.',
                $wanted === '' => 'Now choose the pickup warehouse below.',
                default => 'The saved warehouse is not in this account: choose another one below.',
            };
            $ok = $found || $wanted === '';
        } catch (Throwable $e) {
            report($e);
            [$ok, $message, $warehouses] = [false, $e instanceof NimbusPostException ? $e->getMessage() : 'NimbusPost could not be reached. Try again in a few minutes.', null];
        }

        if ($warehouses !== null) {
            $settings = $this->config->settings();
            $this->store->save(IntegrationSetting::NIMBUSPOST, ['warehouses' => array_slice($warehouses, 0, 200)], [], (int) $settings?->revision, $this->nimbus->isEnabled(), 'warehouses_loaded');
        }

        $this->store->recordCheck(IntegrationSetting::NIMBUSPOST, $ok, $message);

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /** Read-only: which couriers would deliver to a pincode, for a 500 g test parcel. */
    public function serviceability(Request $request): RedirectResponse
    {
        $data = $request->validate(['pincode' => ['required', 'digits:6']]);

        try {
            $couriers = $this->nimbus->serviceableCouriers($data['pincode'], 'prepaid', 500, 500, config('nimbuspost.serviceability_package_cm'));
        } catch (Throwable $e) {
            return back()->with('error', $e instanceof NimbusPostException ? $e->getMessage() : 'NimbusPost could not be reached. Try again in a few minutes.');
        }

        $count = count($couriers);

        return back()->with($count ? 'success' : 'error', $count
            ? "{$data['pincode']} can be served: $count courier ".($count === 1 ? 'option' : 'options').' for a prepaid 500 g parcel.'
            : "NimbusPost has no courier for {$data['pincode']}.");
    }

    /** The documentation shows the address as an object; some answers carry it as text. Both are understood. */
    private static function warehouse(array $row): array
    {
        $address = $row['address'] ?? null;
        $text = is_array($address) ? implode(', ', array_filter(array_map(fn ($key) => is_scalar($address[$key] ?? null) ? (string) $address[$key] : null, ['line1', 'address', 'city', 'state', 'pincode']))) : (string) $address;
        $pincode = (string) (data_get($row, 'address.pincode') ?? $row['pincode'] ?? '');

        if (! preg_match('/^\d{6}$/', $pincode)) {
            $pincode = preg_match('/\b(\d{6})\b/', $text, $found) ? $found[1] : '';
        }

        return ['id' => (string) ($row['warehouse_id'] ?? $row['id'] ?? ''), 'name' => mb_substr((string) ($row['name'] ?? ''), 0, 120), 'address' => mb_substr($text, 0, 250), 'pincode' => $pincode];
    }
}
