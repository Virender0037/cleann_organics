<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGatewayAudit;
use App\Models\PaymentGatewaySetting;
use App\Services\Payment\RazorpayConfig;
use App\Services\Payment\RazorpayCredentials;
use App\Services\Payment\RazorpayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin → Settings → Payment Gateway → Razorpay. Credentials are saved by one form; switching Razorpay on/off and
 * between Test and Live are separate actions, so neither can overwrite credentials. Secrets are write-only: they
 * are encrypted at rest, never sent back to the browser, and a blank secret field keeps the saved value.
 *
 * Going live (switching to Live, enabling while in Live, or changing Live credentials) needs the admin's current
 * password, and switching on Live needs an explicit confirmation. Every change is written to payment_gateway_audits
 * without secret values. The whole admin route group is superadmin-only.
 */
class PaymentGatewayController extends Controller
{
    private const KEY_PATTERN = ['test' => '/^rzp_test_[A-Za-z0-9]{6,40}$/', 'live' => '/^rzp_live_[A-Za-z0-9]{6,40}$/'];

    public function __construct(
        private readonly RazorpayConfig $config,
        private readonly RazorpayService $razorpay,
    ) {}

    public function show(): View
    {
        $settings = $this->config->settings();
        $status = [];

        foreach (RazorpayConfig::MODES as $mode) {
            $credentials = $this->config->credentials($mode);
            $status[$mode] = [
                'key_id' => RazorpayCredentials::mask($credentials->keyId),
                'key_secret_set' => $credentials->keySecret !== '',
                'webhook_secret_set' => $credentials->webhookSecret !== '',
                'complete' => $credentials->isComplete(),
            ];
        }

        return view('admin.settings.payment-gateway.razorpay', [
            'settings' => $settings,
            'source' => $this->config->source(),
            'mode' => $this->config->mode(),
            'enabled' => $this->razorpay->isConfigured(),
            'status' => $status,
            'testRestricted' => $this->config->restrictsTestMode(),
            'testCustomerCount' => count($this->config->testCustomers()),
            'webhookUrl' => $this->config->webhookUrl(),
            'audits' => PaymentGatewayAudit::query()->with('user:id,name')
                ->where('gateway', RazorpayConfig::GATEWAY)->latest('id')->limit(15)->get(),
        ]);
    }

    /** Saves credentials only. Blank secret = keep the saved one. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'test_key_id' => ['nullable', 'string', 'regex:'.self::KEY_PATTERN['test']],
            'test_key_secret' => ['nullable', 'string', 'min:8', 'max:255'],
            'test_webhook_secret' => ['nullable', 'string', 'min:8', 'max:255'],
            'live_key_id' => ['nullable', 'string', 'regex:'.self::KEY_PATTERN['live']],
            'live_key_secret' => ['nullable', 'string', 'min:8', 'max:255'],
            'live_webhook_secret' => ['nullable', 'string', 'min:8', 'max:255'],
            'current_password' => ['nullable', 'string'],
        ], [
            'test_key_id.regex' => 'A Test Key ID starts with rzp_test_ (a Live key can never be used in Test Mode).',
            'live_key_id.regex' => 'A Live Key ID starts with rzp_live_ (a Test key can never be used in Live Mode).',
        ]);

        $this->mutate($request, (int) $data['revision'], function (PaymentGatewaySetting $settings) use ($request, $data) {
            $changes = [];

            foreach (RazorpayConfig::MODES as $mode) {
                $keyId = trim((string) ($data[$mode.'_key_id'] ?? ''));

                if ($keyId !== '' && $keyId !== (string) $settings->{$mode.'_key_id'}) {
                    $changes[$mode.'_key_id'] = RazorpayCredentials::mask($settings->{$mode.'_key_id'}).' → '.RazorpayCredentials::mask($keyId);
                    $settings->{$mode.'_key_id'} = $keyId;
                }

                foreach (['key_secret', 'webhook_secret'] as $field) {
                    $value = (string) ($data[$mode.'_'.$field] ?? '');

                    if ($value !== '' && $value !== (string) $settings->{$mode.'_'.$field}) {
                        // The key secret being replaced stays usable for payments already in progress (signature
                        // check only), with the key id it belonged to.
                        if ($field === 'key_secret' && filled($settings->{$mode.'_key_secret'})) {
                            $settings->{$mode.'_previous_key_secret'} = $settings->{$mode.'_key_secret'};
                            $settings->{$mode.'_previous_key_id'} = $settings->getOriginal($mode.'_key_id');
                        }
                        $settings->{$mode.'_'.$field} = $value;
                        $changes[$mode.'_'.$field] = 'replaced';
                    }
                }
            }

            if ($changes === []) {
                throw ValidationException::withMessages(['revision' => 'Nothing to save: no new values were entered.']);
            }

            $liveChanged = collect($changes)->keys()->contains(fn ($key) => str_starts_with($key, 'live_'));
            if ($liveChanged) {
                $this->requirePassword($request);
            }

            // The key a mode runs on may have changed: the last connection test no longer proves anything.
            $settings->connection_status = null;
            $settings->connection_message = null;

            // A mode that is live for customers must stay usable after the change.
            if ($settings->enabled && ! $this->credentialsOf($settings, $settings->mode)->isComplete()) {
                throw ValidationException::withMessages(['revision' => 'Razorpay is switched on in '.ucfirst($settings->mode).' Mode, which needs a Key ID, Key Secret and Webhook Secret.']);
            }

            return ['credentials_saved', $changes, 'Razorpay credentials saved. Use "Test connection" to check them.'];
        });

        return redirect()->route('admin.settings.payment-gateway.razorpay');
    }

    public function enable(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'confirm_live' => ['nullable', 'boolean'],
            'current_password' => ['nullable', 'string'],
        ]);

        $this->mutate($request, (int) $data['revision'], function (PaymentGatewaySetting $settings) use ($request) {
            if (! $this->credentialsOf($settings, $settings->mode)->isComplete()) {
                throw ValidationException::withMessages(['revision' => 'Save the '.ucfirst($settings->mode).' Key ID, Key Secret and Webhook Secret before switching Razorpay on.']);
            }

            if ($settings->mode === 'live') {
                $this->requireLiveConfirmation($request);
            }

            $settings->enabled = true;

            return ['enabled', ['mode' => $settings->mode], 'Razorpay is ON in '.ucfirst($settings->mode).' Mode. Customers can now pay online.'];
        });

        return redirect()->route('admin.settings.payment-gateway.razorpay');
    }

    public function disable(Request $request): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0']]);

        $this->mutate($request, (int) $data['revision'], function (PaymentGatewaySetting $settings) {
            $settings->enabled = false;

            return ['disabled', ['mode' => $settings->mode], 'Razorpay is OFF. Customers can no longer choose it at checkout; payments already started still settle.'];
        });

        return redirect()->route('admin.settings.payment-gateway.razorpay');
    }

    /** Switches between Test and Live. Credentials of both modes are kept. */
    public function switchMode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'mode' => ['required', 'in:test,live'],
            'confirm_live' => ['nullable', 'boolean'],
            'current_password' => ['nullable', 'string'],
        ]);

        $this->mutate($request, (int) $data['revision'], function (PaymentGatewaySetting $settings) use ($request, $data) {
            $mode = $data['mode'];

            if ($settings->mode === $mode) {
                throw ValidationException::withMessages(['revision' => 'Razorpay is already in '.ucfirst($mode).' Mode.']);
            }

            if ($settings->enabled && ! $this->credentialsOf($settings, $mode)->isComplete()) {
                throw ValidationException::withMessages(['revision' => 'Save the '.ucfirst($mode).' Key ID, Key Secret and Webhook Secret first: Razorpay is on, so it would stop working.']);
            }

            if ($mode === 'live') {
                $this->requireLiveConfirmation($request);
            }

            $from = $settings->mode;
            $settings->mode = $mode;

            return ['mode_changed', ['from' => $from, 'to' => $mode],
                'Switched to '.ucfirst($mode).' Mode.'.($settings->enabled ? '' : ' Razorpay is still OFF.')];
        });

        return redirect()->route('admin.settings.payment-gateway.razorpay');
    }

    /** Read-only check of a mode's saved credentials (GET /v1/payments?count=1): no order, no payment. */
    public function testConnection(Request $request): RedirectResponse
    {
        $mode = $request->validate(['mode' => ['required', 'in:test,live']])['mode'];

        [$ok, $message] = $this->razorpay->testConnection($mode);

        $settings = $this->config->settings();

        if ($settings) {
            $settings->forceFill([
                'connection_status' => $ok ? 'connected' : 'failed',
                'connection_message' => $message,
                'connection_mode' => $mode,
                'last_checked_at' => now(),
            ])->save();
        }

        $this->audit($request, 'connection_tested', ['mode' => $mode, 'result' => $ok ? 'connected' : 'failed']);

        return redirect()->route('admin.settings.payment-gateway.razorpay')->with($ok ? 'success' : 'error', $message);
    }

    /**
     * Applies one change under a row lock, after checking nobody else saved in the meantime (revision), then
     * records it in the audit log. $change returns [action, details, success message].
     */
    private function mutate(Request $request, int $revision, \Closure $change): void
    {
        [$action, $details, $message] = DB::transaction(function () use ($revision, $change, $request) {
            $settings = PaymentGatewaySetting::query()->where('gateway', RazorpayConfig::GATEWAY)->lockForUpdate()->first()
                ?? $this->newSettingsFromEnvironment();

            if ((int) $settings->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Another admin changed these settings a moment ago. The page has been reloaded with the current values; please check and try again.']);
            }

            // A secret encrypted with an old APP_KEY can't be compared while saving: treat it as not set.
            foreach (PaymentGatewaySetting::SECRET_FIELDS as $field) {
                if (RazorpayConfig::secret($settings, $field) === '') {
                    $settings->setRawAttributes([$field => null] + $settings->getAttributes(), $settings->exists);
                }
            }

            $result = $change($settings);

            $settings->revision = (int) $settings->revision + 1;
            $settings->updated_by = $request->user()->id;
            $settings->save();

            return $result;
        });

        $this->config->refresh();
        $this->audit($request, $action, $details);
        session()->flash('success', $message);
    }

    /**
     * The first save takes over from .env: its credentials go into the matching mode, and Razorpay keeps the on/off
     * state it had, so saving the page for the first time never silently switches payments off (or on).
     */
    private function newSettingsFromEnvironment(): PaymentGatewaySetting
    {
        $mode = $this->config->mode();
        $env = $this->config->credentials($mode);

        $settings = new PaymentGatewaySetting(['gateway' => RazorpayConfig::GATEWAY, 'mode' => $mode, 'revision' => 0]);
        $settings->enabled = $env->canTransact();

        if ($env->keyId !== '') {
            $settings->{$mode.'_key_id'} = $env->keyId;
            $settings->{$mode.'_key_secret'} = $env->keySecret ?: null;
            $settings->{$mode.'_webhook_secret'} = $env->webhookSecret ?: null;
        }

        return $settings;
    }

    private function credentialsOf(PaymentGatewaySetting $settings, string $mode): RazorpayCredentials
    {
        return new RazorpayCredentials(
            $mode,
            (string) $settings->{$mode.'_key_id'},
            RazorpayConfig::secret($settings, $mode.'_key_secret'),
            RazorpayConfig::secret($settings, $mode.'_webhook_secret'),
            '',
            '',
        );
    }

    private function requireLiveConfirmation(Request $request): void
    {
        if (! $request->boolean('confirm_live')) {
            throw ValidationException::withMessages(['confirm_live' => 'Tick the box to confirm that customers will be charged real money in Live Mode.']);
        }

        $this->requirePassword($request);
    }

    /** Recent re-authentication: the admin's own current password, on this very request. */
    private function requirePassword(Request $request): void
    {
        $request->validate(
            ['current_password' => ['required', 'string', 'current_password:admin']],
            ['current_password.required' => 'Enter your admin password to change Live Mode settings.',
                'current_password.current_password' => 'That password is not correct.'],
        );
    }

    private function audit(Request $request, string $action, array $details): void
    {
        PaymentGatewayAudit::create([
            'gateway' => RazorpayConfig::GATEWAY,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'details' => $details,
            'ip_address' => $request->ip(),
        ]);
    }
}
