<?php

namespace App\Services\Shipping;

use App\Models\IntegrationSetting;
use App\Services\Integrations\IntegrationStore;

/**
 * The NimbusPost settings that apply: Admin → Settings → NimbusPost where a value is saved, otherwise NIMBUSPOST_* in
 * .env. The admin on/off switch wins over NIMBUSPOST_ENABLED in both directions once the page has been saved.
 */
class NimbusPostConfig
{
    private const SECRETS = ['api_key', 'api_secret'];

    private const OPTIONS = ['warehouse_id', 'pickup_pincode', 'auto_pickup'];

    public function __construct(private IntegrationStore $store) {}

    public function settings(): ?IntegrationSetting
    {
        return $this->store->get(IntegrationSetting::NIMBUSPOST);
    }

    public function enabled(): bool
    {
        return $this->settings()?->enabled ?? (bool) config('nimbuspost.enabled');
    }

    public function get(string $key): mixed
    {
        $settings = $this->settings();
        $saved = match (true) {
            $settings === null => null,
            in_array($key, self::SECRETS, true) => $settings->secret($key),
            in_array($key, self::OPTIONS, true) => $settings->option($key),
            default => null,
        };

        return $saved === null || $saved === '' ? config('nimbuspost.'.$key) : $saved;
    }

    /** 'admin', 'environment' or null when the value is missing. */
    public function source(string $key): ?string
    {
        $settings = $this->settings();
        $saved = in_array($key, self::SECRETS, true) ? $settings?->secret($key) : $settings?->option($key);

        return match (true) {
            filled($saved) => 'admin',
            filled(config('nimbuspost.'.$key)) => 'environment',
            default => null,
        };
    }

    /** "npk_…4f2a": enough to recognise a key, useless to anyone else. */
    public function maskedKey(): string
    {
        $key = (string) $this->get('api_key');

        return $key === '' ? '' : (str_starts_with($key, 'npk_') ? 'npk_' : '').'…'.(strlen($key) >= 12 ? substr($key, -4) : '');
    }
}
