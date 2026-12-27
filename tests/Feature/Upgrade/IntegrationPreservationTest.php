<?php

namespace Tests\Feature\Upgrade;

use App\Models\AuthProviderSetting;
use App\Models\IntegrationSetting;
use App\Models\PaymentGatewaySetting;
use App\Models\User;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Services\Integrations\IntegrationStore;
use App\Services\Mail\MailConfig;
use App\Services\Orders\OrderPolicies;
use App\Services\Payment\RazorpayConfig;
use App\Services\Shipping\NimbusPostConfig;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The release of December 2026 on top of the shop as it runs now (016dbd3): builds the old database in a file of its
 * own, fills it the way the old code did, runs the new migrations and compares. Working Google, Razorpay, NimbusPost
 * and mail settings must come out exactly as they went in.
 */
class IntegrationPreservationTest extends TestCase
{
    private const FIRST_NEW = '2026_12_26_100000';

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'shop').'_test.sqlite';
        touch($this->file);
        config(['database.connections.old_shop' => ['driver' => 'sqlite', 'database' => $this->file, 'prefix' => '', 'foreign_key_constraints' => true], 'cache.default' => 'array']);
        DB::setDefaultConnection('old_shop');
        $old = array_filter(array_map('basename', glob(database_path('migrations/*.php'))), fn ($name) => $name < self::FIRST_NEW);
        Artisan::call('migrate', ['--database' => 'old_shop', '--force' => true, '--path' => array_map(fn ($name) => 'database/migrations/'.$name, array_values($old))]);
        $this->assertFalse(Schema::hasTable('integration_settings'));
    }

    protected function tearDown(): void
    {
        DB::purge('old_shop');
        @unlink($this->file);
        parent::tearDown();
    }

    private function upgrade(): void
    {
        Artisan::call('migrate', ['--database' => 'old_shop', '--force' => true]);
        $this->assertTrue(Schema::hasTable('integration_settings'));

        foreach ([RazorpayConfig::class, GoogleSignInConfig::class] as $service) {
            app($service)->refresh();
        }
        app(IntegrationStore::class)->forget();
    }

    private function snapshot(): array
    {
        $rows = [];

        foreach (['payment_gateway_settings', 'payment_gateway_audits', 'auth_provider_settings', 'auth_provider_audits', 'social_identities', 'users', 'orders', 'payments', 'shipments', 'settings'] as $table) {
            $rows[$table] = DB::table($table)->orderBy('id')->get(Schema::getColumnListing($table))->map(fn ($row) => (array) $row)->all();
        }

        return $rows;
    }

    /** Every column that existed before must still hold the same value. */
    private function assertKept(array $before): void
    {
        foreach ($before as $table => $rows) {
            foreach ($rows as $row) {
                $now = (array) DB::table($table)->where('id', $row['id'])->first(array_keys($row));
                $this->assertSame($row, $now, "$table #{$row['id']} changed.");
            }
            $this->assertSame(count($rows), DB::table($table)->count(), "$table has other rows than before.");
        }
    }

    private function customer(): User
    {
        return User::forceCreate(['name' => 'Google Customer', 'email' => 'g@example.test', 'password' => bin2hex(random_bytes(20)), 'has_password' => false, 'role' => 'customer', 'status' => 'active', 'email_verified_at' => now()]);
    }

    public function test_saved_google_and_razorpay_settings_and_all_references_survive(): void
    {
        $customer = $this->customer();
        DB::table('social_identities')->insert(['user_id' => $customer->id, 'provider' => 'google', 'provider_user_id' => '109876543210', 'created_at' => now(), 'updated_at' => now()]);
        AuthProviderSetting::forceCreate(['provider' => 'google', 'enabled' => true, 'access_mode' => 'testers', 'tester_emails' => ['tester@example.test'], 'client_id' => '123-abc.apps.googleusercontent.com', 'client_secret' => 'google-secret', 'verification_status' => 'verified', 'last_verified_at' => now(), 'revision' => 3]);
        PaymentGatewaySetting::forceCreate(['gateway' => 'razorpay', 'enabled' => true, 'mode' => 'live',
            'test_key_id' => 'rzp_test_A', 'test_key_secret' => 'ts', 'test_webhook_secret' => 'tw', 'test_previous_key_id' => 'rzp_test_OLD', 'test_previous_key_secret' => 'tos',
            'live_key_id' => 'rzp_live_A', 'live_key_secret' => 'ls', 'live_webhook_secret' => 'lw', 'live_previous_key_id' => 'rzp_live_OLD', 'live_previous_key_secret' => 'los', 'revision' => 7]);

        foreach ([['paid', 'pay_1', 'live'], ['pending', null, 'live'], ['paid', 'pay_T', 'test'], ['refunded', 'pay_3', 'live']] as $i => [$status, $paymentId, $mode]) {
            $order = DB::table('orders')->insertGetId(['user_id' => $customer->id, 'order_number' => 'ORD-'.$i, 'subtotal' => 500, 'grand_total' => 500, 'payment_method' => 'razorpay', 'payment_status' => $status, 'order_status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payments')->insert(['order_id' => $order, 'payment_method' => 'razorpay', 'amount' => 500, 'status' => $status, 'gateway_order_id' => 'order_'.$i, 'gateway_payment_id' => $paymentId, 'transaction_id' => $paymentId, 'gateway_mode' => $mode, 'gateway_key_id' => 'rzp_live_OLD', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('shipments')->insert(['order_id' => 1, 'active_order_id' => 1, 'provider' => 'nimbuspost', 'status' => 'in_transit', 'payment_type' => 'prepaid', 'awb_number' => 'AWB1', 'provider_order_id' => 'NP1', 'provider_shipment_id' => 'S1', 'courier_name' => 'C', 'package_weight_grams' => 500, 'package_length_cm' => 1, 'package_width_cm' => 1, 'package_height_cm' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $before = $this->snapshot();

        $this->upgrade();
        $this->assertKept($before);

        $razorpay = app(RazorpayConfig::class);
        $this->assertSame(['live', true, 'database'], [$razorpay->mode(), $razorpay->isEnabled(), $razorpay->source()]);
        $live = $razorpay->credentials('live');
        $test = $razorpay->credentials('test');
        $this->assertSame(['rzp_live_A', 'ls', 'lw', 'rzp_live_OLD'], [$live->keyId, $live->keySecret, $live->webhookSecret, $live->previousKeyId]);
        $this->assertSame(['rzp_test_A', 'ts', 'tw', 'rzp_test_OLD'], [$test->keyId, $test->keySecret, $test->webhookSecret, $test->previousKeyId]);

        $google = app(GoogleSignInConfig::class);
        $this->assertSame([true, false, ['tester@example.test']], [$google->isEnabled(), $google->isOpenToEveryone(), $google->testerEmails()]);
        $this->assertSame(['123-abc.apps.googleusercontent.com', 'google-secret'], [$google->clientId(), $google->clientSecret()]);
        $this->assertStringEndsWith('/auth/google/callback', $google->callbackUrl());
        $this->assertSame('verified', $google->settings()->verification_status);
        $this->assertSame($customer->id, DB::table('social_identities')->where('provider_user_id', '109876543210')->value('user_id'));
    }

    /** The live shop today: nothing saved for Razorpay, NimbusPost and mail, so .env decides. */
    public function test_settings_from_env_keep_working_until_somebody_saves_the_new_pages(): void
    {
        config(['services.razorpay.key' => 'rzp_test_ENV', 'services.razorpay.secret' => 'env-secret', 'services.razorpay.webhook_secret' => 'env-hook',
            'nimbuspost.enabled' => true, 'nimbuspost.api_key' => 'npk_ENV', 'nimbuspost.api_secret' => 'env-np', 'nimbuspost.warehouse_id' => 'WH1', 'nimbuspost.pickup_pincode' => '110001', 'nimbuspost.auto_pickup' => false,
            'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.example.test', 'mail.from.address' => 'shop@example.test']);
        DB::table('settings')->insert(['group' => 'email', 'key' => 'mail_host', 'value' => 'never-used.example.test', 'created_at' => now(), 'updated_at' => now()]);

        $this->upgrade();

        $this->assertSame(0, IntegrationSetting::count(), 'The upgrade must not create settings of its own.');
        $razorpay = app(RazorpayConfig::class);
        $this->assertSame(['environment', 'test', 'rzp_test_ENV', 'env-hook'], [$razorpay->source(), $razorpay->mode(), $razorpay->credentials()->keyId, $razorpay->credentials()->webhookSecret]);

        $nimbus = app(NimbusPostConfig::class);
        $this->assertTrue($nimbus->enabled());
        foreach (['api_key' => 'npk_ENV', 'api_secret' => 'env-np', 'warehouse_id' => 'WH1', 'pickup_pincode' => '110001'] as $key => $value) {
            $this->assertSame([$value, 'environment'], [$nimbus->get($key), $nimbus->source($key)]);
        }

        $mail = app(MailConfig::class);
        $mail->apply();
        $this->assertSame(['environment', 'smtp', 'mail.example.test', 'shop@example.test'], [$mail->source(), config('mail.default'), config('mail.mailers.smtp.host'), config('mail.from.address')]);
        $this->assertFalse(app(OrderPolicies::class)->on('razorpay_refunds'));
    }

    public function test_saving_one_new_page_leaves_the_other_integrations_alone(): void
    {
        config(['nimbuspost.enabled' => true, 'nimbuspost.api_key' => 'npk_ENV', 'nimbuspost.api_secret' => 'env-np', 'nimbuspost.warehouse_id' => 'WH1', 'mail.default' => 'smtp']);
        $this->upgrade();

        // Only the pickup PIN code is typed in: key, secret, warehouse and the on/off state still come from .env.
        app(IntegrationStore::class)->save(IntegrationSetting::NIMBUSPOST, ['warehouse_id' => null, 'pickup_pincode' => '560001', 'auto_pickup' => false], ['api_key' => null, 'api_secret' => null], 0, app(NimbusPostConfig::class)->enabled());
        app(IntegrationStore::class)->forget();

        $nimbus = app(NimbusPostConfig::class);
        $this->assertSame([true, 'npk_ENV', 'env-np', 'WH1', '560001'], [$nimbus->enabled(), $nimbus->get('api_key'), $nimbus->get('api_secret'), $nimbus->get('warehouse_id'), $nimbus->get('pickup_pincode')]);
        $this->assertSame('environment', app(MailConfig::class)->source());
        $this->assertSame('environment', app(RazorpayConfig::class)->source());
    }

    public function test_another_app_key_makes_saved_secrets_unreadable_but_never_wrong(): void
    {
        PaymentGatewaySetting::forceCreate(['gateway' => 'razorpay', 'enabled' => true, 'mode' => 'live', 'live_key_id' => 'rzp_live_A', 'live_key_secret' => 'ls', 'live_webhook_secret' => 'lw']);
        $this->upgrade();
        $this->assertSame('ls', app(RazorpayConfig::class)->credentials('live')->keySecret);

        $original = Crypt::getFacadeRoot();
        try {
            $other = new Encrypter(random_bytes(32), config('app.cipher'));
            app()->instance('encrypter', $other);
            Crypt::swap($other);
            app(RazorpayConfig::class)->refresh();
            $this->assertSame('', app(RazorpayConfig::class)->credentials('live')->keySecret);
            $this->assertFalse(app(RazorpayConfig::class)->isEnabled(), 'Without a readable secret nobody is offered online payment.');
        } finally {
            app()->instance('encrypter', $original);
            Crypt::swap($original);
        }
    }
}
