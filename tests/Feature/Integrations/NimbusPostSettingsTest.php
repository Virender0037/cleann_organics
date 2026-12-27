<?php

namespace Tests\Feature\Integrations;

use App\Models\ActivityLog;
use App\Models\IntegrationAudit;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Integrations\IntegrationStore;
use App\Services\Shipping\Exceptions\NimbusPostNotConfigured;
use App\Services\Shipping\NimbusPostConfig;
use App\Services\Shipping\NimbusPostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Admin → Settings → NimbusPost. NimbusPost itself is always faked: no request leaves the test. */
class NimbusPostSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/settings/nimbuspost';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['nimbuspost.enabled' => false, 'nimbuspost.api_key' => null, 'nimbuspost.api_secret' => null, 'nimbuspost.warehouse_id' => null, 'nimbuspost.pickup_pincode' => null]);
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
    }

    private function saveSettings(array $with = [])
    {
        return $this->put(self::URL, $with + ['api_key' => 'npk_live_abcdef4f2a', 'api_secret' => 'TOP-SECRET-1', 'warehouse_id' => 'WH-1', 'pickup_pincode' => '110059',
            'revision' => (int) IntegrationSetting::where('integration', 'nimbuspost')->value('revision'), 'current_password' => 'password']);
    }

    private function fresh(): NimbusPostService
    {
        app(IntegrationStore::class)->forget();

        return app(NimbusPostService::class);
    }

    public function test_the_secret_is_encrypted_and_never_shown_or_logged(): void
    {
        $this->saveSettings()->assertSessionHasNoErrors();

        $raw = (array) DB::table('integration_settings')->first();
        $this->assertStringNotContainsString('TOP-SECRET-1', json_encode($raw));
        $this->assertStringNotContainsString('npk_live', json_encode($raw));
        $html = $this->get(self::URL)->assertOk()->assertSee('npk_…4f2a')->getContent();
        $this->assertStringNotContainsString('TOP-SECRET-1', $html);
        $this->assertStringNotContainsString('npk_live_abcdef4f2a', $html);
        $this->assertStringNotContainsString('TOP-SECRET-1', json_encode([IntegrationAudit::all(), ActivityLog::all(), IntegrationSetting::first()]));
    }

    public function test_blank_secrets_keep_the_saved_ones_and_env_fills_the_gaps(): void
    {
        config(['nimbuspost.pickup_pincode' => '400001']);
        $this->saveSettings();
        $this->saveSettings(['api_key' => '', 'api_secret' => '', 'pickup_pincode' => ''])->assertSessionHasNoErrors();
        app(IntegrationStore::class)->forget();

        $config = app(NimbusPostConfig::class);
        $this->assertSame('TOP-SECRET-1', $config->get('api_secret'));
        $this->assertSame('400001', $config->get('pickup_pincode'));
        $this->assertSame('environment', $config->source('pickup_pincode'));
    }

    public function test_admin_off_wins_over_env_and_only_stops_new_bookings(): void
    {
        config(['nimbuspost.enabled' => true]);
        $this->saveSettings();
        $this->assertTrue($this->fresh()->isConfigured());

        $this->post(self::URL.'/switch', ['enabled' => 0, 'revision' => 1, 'current_password' => 'password'])->assertSessionHas('success');
        $nimbus = $this->fresh();
        $this->assertFalse($nimbus->isConfigured());
        $this->assertTrue($nimbus->canReachExisting());

        Http::fake(['*/v2/tracking/*' => Http::response(['success' => true, 'data' => ['orderStatus' => 'in_transit']]), '*/v2/shipments/cancel' => Http::response(['success' => true, 'data' => ['awb' => 'A1']])]);
        $this->assertSame('in_transit', $nimbus->track('A1')['orderStatus']);
        $this->assertSame('A1', $nimbus->cancel('A1')['awb']);
        $this->expectException(NimbusPostNotConfigured::class);
        $nimbus->book('ORDER-1');
    }

    public function test_the_connection_test_only_reads_and_fills_the_warehouse_list(): void
    {
        $this->saveSettings(['warehouse_id' => '', 'pickup_pincode' => '']);
        Http::fake(['*/v2/warehouses*' => Http::response(['success' => true, 'data' => [
            ['warehouse_id' => 'WH-7', 'name' => 'Delhi', 'address' => ['city' => 'New Delhi', 'pincode' => 110059]],
            ['warehouse_id' => 'WH-8', 'name' => 'Jaipur', 'address' => 'Plot 4, Jaipur 302001'],
        ], 'meta' => []])]);

        $this->post(self::URL.'/check')->assertSessionHas('success');
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->method() === 'GET');
        $this->get(self::URL)->assertSee('Jaipur 302001')->assertSee('WH-7');

        $this->saveSettings(['api_key' => '', 'api_secret' => '', 'warehouse_id' => 'WH-8', 'pickup_pincode' => ''])->assertSessionHasNoErrors();
        app(IntegrationStore::class)->forget();
        $this->assertSame('302001', app(NimbusPostConfig::class)->get('pickup_pincode'));
    }

    public function test_a_refused_key_is_reported_and_switching_on_needs_complete_settings(): void
    {
        $this->post(self::URL.'/switch', ['enabled' => 1, 'revision' => 0, 'current_password' => 'password'])->assertSessionHas('error');
        $this->saveSettings();
        Http::fake(['*' => Http::response(['success' => false, 'error' => ['code' => 'UNAUTHORIZED']], 401)]);
        $this->post(self::URL.'/check')->assertSessionHas('error');
        $this->assertSame('failed', IntegrationSetting::first()->check_status);
    }

    public function test_wrong_password_stale_page_and_wrong_key_change_nothing(): void
    {
        $this->saveSettings();
        $this->saveSettings(['current_password' => 'nope', 'warehouse_id' => 'X'])->assertSessionHasErrors('current_password');
        $this->saveSettings(['revision' => 0, 'warehouse_id' => 'X'])->assertSessionHasErrors('revision');
        $this->saveSettings(['api_key' => 'the-secret-by-mistake'])->assertSessionHasErrors('api_key');
        $this->assertSame('WH-1', IntegrationSetting::first()->option('warehouse_id'));
    }

    public function test_each_kind_of_action_has_its_own_limit(): void
    {
        $this->saveSettings();
        Http::fake(['*' => Http::response(['success' => true, 'data' => [], 'meta' => []])]);

        for ($i = 0; $i < 6; $i++) {
            $this->post(self::URL.'/check')->assertRedirect();
        }

        $this->post(self::URL.'/check')->assertTooManyRequests();
        $this->saveSettings()->assertRedirect();
        $this->post('/admin/settings/email/check')->assertRedirect();
    }
}
