<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'superadmin']);
    }

    private function validBank(array $overrides = []): array
    {
        return array_merge([
            'upi_id' => 'shop@upi',
            'bank_account_name' => 'Cleann Organics Pvt Ltd',
            'bank_name' => 'HDFC Bank',
            'bank_account_number' => '5020 0012 345678',
            'bank_ifsc' => 'hdfc0001234',
            'bank_branch' => 'Connaught Place',
            'bank_instructions' => 'Mention your order number.',
        ], $overrides);
    }

    public function test_bank_details_are_saved_and_normalised(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.settings.payment.update'), $this->validBank())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $settings = Setting::group('payment');
        $this->assertSame('HDFC0001234', $settings['bank_ifsc']);
        $this->assertSame('50200012345678', $settings['bank_account_number']);
        $this->assertSame('Cleann Organics Pvt Ltd', $settings['bank_account_name']);
        $this->assertSame('shop@upi', $settings['upi_id']);
    }

    public function test_invalid_ifsc_is_rejected(): void
    {
        foreach (['HDFC1001234', 'HDF0001234', 'HDFC00012345', 'HDFC-001234'] as $ifsc) {
            $this->actingAs($this->admin())
                ->put(route('admin.settings.payment.update'), $this->validBank(['bank_ifsc' => $ifsc]))
                ->assertSessionHasErrors('bank_ifsc');
        }

        $this->assertArrayNotHasKey('bank_ifsc', Setting::group('payment'));
    }

    public function test_bank_account_fields_must_be_filled_together(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.settings.payment.update'), ['bank_name' => 'HDFC Bank'])
            ->assertSessionHasErrors(['bank_account_name', 'bank_account_number', 'bank_ifsc']);

        // All empty is fine: the order page falls back to "our team will share bank details".
        $this->actingAs($this->admin())
            ->put(route('admin.settings.payment.update'), ['upi_id' => ''])
            ->assertSessionHasNoErrors();
    }

    public function test_page_shows_read_only_razorpay_status_and_no_dead_gateway_fields(): void
    {
        config([
            'services.razorpay.key' => 'rzp_test_VISIBLEKEYID',
            'services.razorpay.secret' => 'SECRET-VALUE-NEVER-SHOWN',
            'services.razorpay.webhook_secret' => 'WEBHOOK-SECRET-NEVER-SHOWN',
        ]);

        $html = $this->actingAs($this->admin())->get(route('admin.settings.payment.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-razorpay-status', $html);
        // Razorpay is managed on Settings → Payment Gateway → Razorpay (2026-12-04); this page shows its status.
        $this->assertStringContainsString('>ON<', $html);
        $this->assertStringContainsString('Test mode', $html);
        $this->assertStringContainsString(route('admin.settings.payment-gateway.razorpay'), $html);
        $this->assertStringContainsString('Legacy Manual UPI (existing orders only)', $html);
        $this->assertStringContainsString('name="bank_ifsc"', $html);

        foreach (['SECRET-VALUE-NEVER-SHOWN', 'WEBHOOK-SECRET-NEVER-SHOWN', 'rzp_test_VISIBLEKEYID'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }

        foreach (['stripe_publishable_key', 'stripe_secret_key', 'razorpay_key_id', 'razorpay_secret_key', 'default_currency', 'enable_razorpay', 'enable_cod', 'enable_upi'] as $deadField) {
            $this->assertStringNotContainsString('name="'.$deadField.'"', $html);
        }
    }

    public function test_page_reports_razorpay_not_configured(): void
    {
        config(['services.razorpay.key' => '', 'services.razorpay.secret' => '', 'services.razorpay.webhook_secret' => null]);

        $this->actingAs($this->admin())->get(route('admin.settings.payment.index'))
            ->assertOk()
            ->assertSee('>OFF<', false)
            ->assertSee('Not set');
    }

    public function test_saving_leaves_old_gateway_setting_rows_untouched(): void
    {
        Setting::setMany('payment', ['stripe_publishable_key' => 'pk_old', 'enable_cod' => '1', 'default_currency' => 'INR']);

        $this->actingAs($this->admin())
            ->put(route('admin.settings.payment.update'), $this->validBank() + ['enable_cod' => '0', 'stripe_publishable_key' => 'pk_new'])
            ->assertSessionHasNoErrors();

        $settings = Setting::group('payment');
        $this->assertSame('pk_old', $settings['stripe_publishable_key']);
        $this->assertSame('1', $settings['enable_cod']);
        $this->assertSame('INR', $settings['default_currency']);
    }
}
