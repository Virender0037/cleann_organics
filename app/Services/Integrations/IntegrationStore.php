<?php

namespace App\Services\Integrations;

use App\Models\IntegrationAudit;
use App\Models\IntegrationSetting;
use App\Services\Admin\ActivityLogger;
use App\Support\AdminAccess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Reads and writes integration_settings, one read per service and request. */
class IntegrationStore
{
    /** @var array<string, ?IntegrationSetting> */
    private array $loaded = [];

    public function get(string $integration): ?IntegrationSetting
    {
        if (! array_key_exists($integration, $this->loaded)) {
            try {
                $this->loaded[$integration] = IntegrationSetting::where('integration', $integration)->first();
            } catch (QueryException) {
                return null; // before the migration has run: .env only, as before
            }
        }

        return $this->loaded[$integration];
    }

    public function forget(): void
    {
        $this->loaded = [];
    }

    /**
     * Saves options and secrets. A blank secret keeps the saved one. $revision is the version the form was opened with:
     * someone else's newer change is never overwritten silently.
     *
     * @param  array<string, mixed>  $options
     * @param  array<string, ?string>  $secrets
     */
    public function save(string $integration, array $options, array $secrets, int $revision, ?bool $enabled = null, string $action = 'saved'): IntegrationSetting
    {
        $setting = DB::transaction(function () use ($integration, $options, $secrets, $revision, $enabled, $action) {
            $setting = IntegrationSetting::where('integration', $integration)->lockForUpdate()->first() ?? new IntegrationSetting(['integration' => $integration, 'revision' => 0]);

            if ((int) $setting->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Someone changed these settings while this page was open. Reload it and try again.']);
            }

            $merged = array_merge($setting->options ?? [], $options);
            $before = $setting->options ?? [];
            $changed = array_values(array_filter(array_keys($merged), fn ($key) => ($before[$key] ?? null) !== $merged[$key]));
            $kept = [];

            foreach (['api_key', 'api_secret', 'password'] as $name) {
                $kept[$name] = $setting->secret($name);
            }

            foreach (array_filter($secrets, fn ($value) => filled($value)) as $name => $value) {
                $kept[$name] = $value;
                $changed[] = $name;
            }

            $setting->options = $merged;
            $setting->secrets = array_filter($kept, fn ($value) => $value !== '');
            $setting->enabled = $enabled ?? (bool) $setting->enabled;
            $setting->revision = $revision + 1;
            $setting->updated_by = AdminAccess::user()?->id;

            if ($action === 'saved' && $changed !== []) {
                $setting->check_status = $setting->check_message = $setting->checked_at = null; // the old result was for other settings
            }

            $setting->save();
            $this->audit($integration, $action, ['fields' => array_values(array_unique($changed))]);

            return $setting;
        });

        $this->forget();

        return $setting;
    }

    public function recordCheck(string $integration, bool $ok, string $message): void
    {
        IntegrationSetting::where('integration', $integration)->update(['check_status' => $ok ? 'connected' : 'failed', 'check_message' => mb_substr($message, 0, 500), 'checked_at' => now()]);
        $this->audit($integration, 'connection_tested', ['result' => $ok ? 'connected' : 'failed']);
        $this->forget();
    }

    public function audit(string $integration, string $action, array $details = []): void
    {
        $admin = AdminAccess::user();
        IntegrationAudit::create(['integration' => $integration, 'user_id' => $admin?->id, 'admin_name' => $admin?->name, 'action' => $action, 'details' => $details ?: null, 'ip_address' => request()->ip()]);

        if ($admin) {
            app(ActivityLogger::class)->record($integration === IntegrationSetting::EMAIL ? 'email_settings' : 'integrations', $action, label: ucfirst($integration), new: array_map(fn ($value) => is_array($value) ? implode(', ', $value) : $value, $details));
        }
    }
}
