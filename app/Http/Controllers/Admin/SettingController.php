<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateEmailSettingsRequest;
use App\Http\Requests\Admin\UpdateGeneralSettingsRequest;
use App\Http\Requests\Admin\UpdatePaymentSettingsRequest;
use App\Http\Requests\Admin\UpdateSeoSettingsRequest;
use App\Http\Requests\Admin\UpdateStorefrontSettingsRequest;
use App\Models\Setting;
use App\Services\Payment\RazorpayService;
use App\Support\ImageDownscaler;
use App\Support\LogoTrimmer;
use App\Support\SiteImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingController extends Controller
{
    private const EMAIL_SECRET_KEYS = ['smtp_password'];

    public function general(): View
    {
        $settings = Setting::group('general');

        return view('admin.settings.general.index', compact('settings'));
    }

    public function updateGeneral(UpdateGeneralSettingsRequest $request): RedirectResponse
    {
        $uploads = array_keys(SiteImages::UPLOADS);
        $removeFlags = array_map(fn ($field) => 'remove_'.$field, SiteImages::REMOVABLE);
        $data = $request->safe()->except([...$uploads, ...$removeFlags]);
        $current = Setting::group('general');
        $disk = Storage::disk('public');
        $obsolete = [];

        foreach (SiteImages::UPLOADS as $field => $options) {
            if ($request->hasFile($field)) {
                // Store the new file before touching the old one: if storing fails, the current image stays live.
                $path = $request->file($field)->store('settings', 'public');

                if ($path === false) {
                    return back()->withInput()->withErrors([$field => 'The image could not be saved. Your current image was kept; please try again.']);
                }

                // Logos are often exported on a big padded canvas, which makes the artwork tiny in the height-capped
                // header/footer: trim the empty margins (no-op if already tight or GD is missing). Then shrink
                // anything far larger than it is ever shown. The favicon must stay as uploaded (square).
                if ($options['trim']) {
                    LogoTrimmer::trim($disk->path($path));
                }
                if ($options['fit'] !== null) {
                    ImageDownscaler::fit($disk->path($path), ...$options['fit']);
                }

                $data[$field] = $path;
                $obsolete[] = $current[$field] ?? null;
            } elseif (in_array($field, SiteImages::REMOVABLE, true) && $request->boolean('remove_'.$field)) {
                $data[$field] = null;
                $obsolete[] = $current[$field] ?? null;
            }
        }

        Setting::setMany('general', $data);
        Setting::forget('general');

        // Old files go only once the new paths are saved.
        foreach (array_filter($obsolete) as $old) {
            $disk->delete($old);
        }

        return back()->with('success', 'General settings updated.');
    }

    public function seo(): View
    {
        $settings = Setting::group('seo');

        return view('admin.settings.seo.index', compact('settings'));
    }

    public function updateSeo(UpdateSeoSettingsRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('og_image');

        if ($request->hasFile('og_image')) {
            $existing = Setting::group('seo')['og_image'] ?? null;
            if ($existing) {
                Storage::disk('public')->delete($existing);
            }

            $data['og_image'] = $request->file('og_image')->store('settings', 'public');
        }

        Setting::setMany('seo', $data);
        Setting::forget('seo');

        return back()->with('success', 'SEO settings updated.');
    }

    public function email(): View
    {
        $settings = Setting::group('email');

        return view('admin.settings.email.index', compact('settings'));
    }

    public function updateEmail(UpdateEmailSettingsRequest $request): RedirectResponse
    {
        $data = $this->encryptSecrets($request->safe()->all(), self::EMAIL_SECRET_KEYS);

        Setting::setMany('email', $data);

        return back()->with('success', 'Email settings updated.');
    }

    /**
     * Razorpay is configured only through .env (RAZORPAY_KEY_ID / RAZORPAY_KEY_SECRET / RAZORPAY_WEBHOOK_SECRET), so
     * the page shows a read-only status for it — never the values. The old Stripe / Razorpay-key / currency /
     * enable_* rows may still exist in the `payment` group; they are no longer presented or written (checkout never
     * read them), but are deliberately left in the database untouched.
     */
    public function payment(RazorpayService $razorpay): View
    {
        $settings = Setting::group('payment');

        $razorpayStatus = [
            'configured' => $razorpay->isConfigured(),
            'webhook_secret_set' => $razorpay->hasWebhookSecret(),
            'mode' => match (true) {
                str_starts_with($razorpay->keyId(), 'rzp_live_') => 'Live',
                str_starts_with($razorpay->keyId(), 'rzp_test_') => 'Test',
                default => null,
            },
        ];

        return view('admin.settings.payment.index', compact('settings', 'razorpayStatus'));
    }

    /** Saves only what the storefront actually reads: the legacy Manual UPI ID and the Bank Transfer account. */
    public function updatePayment(UpdatePaymentSettingsRequest $request): RedirectResponse
    {
        $data = array_map(fn ($value) => $value ?? '', $request->validated());

        Setting::setMany('payment', $data);
        Setting::forget('payment');

        return back()->with('success', 'Payment settings updated.');
    }

    public function storefront(): View
    {
        $settings = Setting::group('storefront');

        return view('admin.settings.storefront.index', compact('settings'));
    }

    public function updateStorefront(UpdateStorefrontSettingsRequest $request): RedirectResponse
    {
        // Empty optional numbers are stored as '' so StorefrontSettings
        // falls back to its default / "not configured" state.
        Setting::setMany('storefront', array_map(fn ($value) => $value ?? '', $request->validated()));
        Setting::forget('storefront');

        return back()->with('success', 'Storefront & offers settings updated.');
    }

    /**
     * Encrypt non-empty secret fields; drop empty ones so they don't overwrite an already-stored value.
     */
    private function encryptSecrets(array $data, array $secretKeys): array
    {
        foreach ($secretKeys as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            if (filled($data[$key])) {
                $data[$key] = Crypt::encryptString($data[$key]);
            } else {
                unset($data[$key]);
            }
        }

        return $data;
    }
}
