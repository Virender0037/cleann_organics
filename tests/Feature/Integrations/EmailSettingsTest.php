<?php

namespace Tests\Feature\Integrations;

use App\Mail\TransactionalMail;
use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Mail\HostResolver;
use App\Services\Mail\MailConfig;
use App\Services\Mail\SmtpDestination;
use App\Services\Mail\SmtpTransportFactory;
use App\Services\Mail\UnsafeMailServer;
use App\Support\MailDelivery;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Admin → Settings → Email. DNS and the SMTP sign-in are stand-ins: no connection is opened and nothing is sent. */
class EmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/settings/email';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dns(['smtp.hostinger.com' => ['172.65.255.143']]);
        $this->admin = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($this->admin);
    }

    private function dns(array $names): void
    {
        $this->app->instance(HostResolver::class, new class($names) extends HostResolver
        {
            public function __construct(private array $names) {}

            public function addresses(string $host): array
            {
                return $this->names[$host] ?? [];
            }
        });
    }

    private function saveSettings(array $with = [])
    {
        return $this->put(self::URL, $with + ['host' => 'smtp.hostinger.com', 'port' => 465, 'username' => 'care@cleann.example', 'password' => 'MAILBOX-PASS-1', 'from_name' => 'Cleann Organics',
            'from_address' => 'care@cleann.example', 'reply_to' => '', 'revision' => (int) IntegrationSetting::where('integration', 'email')->value('revision'), 'current_password' => 'password']);
    }

    private function reload(): MailConfig
    {
        return tap(app(MailConfig::class))->refresh();
    }

    public function test_without_saved_settings_env_keeps_sending(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.old.example', 'mail.from.address' => 'a@old.example']);
        $this->assertSame('environment', $this->reload()->source());
        $this->assertNull(MailDelivery::problem());
        $this->assertSame('smtp', config('mail.default'));
    }

    public function test_saved_settings_send_the_mail_over_an_encrypted_connection_to_the_checked_address(): void
    {
        $this->saveSettings()->assertSessionHasNoErrors();
        $this->reload();
        $this->assertSame('admin_smtp', config('mail.default'));
        $this->assertSame('care@cleann.example', config('mail.from.address'));

        $transport = Mail::mailer()->getSymfonyTransport();
        $stream = $transport->getStream();
        $this->assertSame('172.65.255.143', $stream->getHost());
        $this->assertSame(465, $stream->getPort());
        $this->assertTrue($stream->isTLS());
        $this->assertTrue($transport->isTlsRequired());
        $ssl = $stream->getStreamOptions()['ssl'];
        $this->assertSame(['smtp.hostinger.com', true, true, false], [$ssl['peer_name'], $ssl['verify_peer'], $ssl['verify_peer_name'], $ssl['allow_self_signed']]);
    }

    public function test_the_password_is_encrypted_and_never_shown(): void
    {
        $this->saveSettings();
        $this->assertStringNotContainsString('MAILBOX-PASS-1', json_encode([(array) DB::table('integration_settings')->first(), DB::table('integration_audits')->get(), DB::table('activity_logs')->get()]));
        $this->get(self::URL)->assertOk()->assertDontSee('MAILBOX-PASS-1')->assertSee('These settings');
    }

    public function test_a_changed_server_never_receives_the_old_password(): void
    {
        $this->dns(['smtp.hostinger.com' => ['172.65.255.143'], 'smtp.evil.example' => ['8.8.8.8']]);
        $this->saveSettings();
        $this->saveSettings(['host' => 'smtp.evil.example', 'password' => ''])->assertSessionHasErrors('password');
        $this->assertSame('smtp.hostinger.com', IntegrationSetting::first()->option('host'));
        $this->saveSettings(['password' => '', 'from_name' => 'New name'])->assertSessionHasNoErrors();
        $this->assertSame('MAILBOX-PASS-1', IntegrationSetting::first()->secret('password'));
    }

    public static function privateAddresses(): array
    {
        return array_map(fn ($ip) => [$ip], ['127.0.0.1', '10.0.0.5', '172.16.3.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '224.0.0.1', '::1', 'fd00::1', 'fe80::1', '::ffff:10.0.0.1', '64:ff9b::a00:1', '2002:a00:1::']);
    }

    #[DataProvider('privateAddresses')]
    public function test_names_that_lead_to_a_private_network_are_refused(string $address): void
    {
        $this->dns(['mail.trick.example' => ['8.8.8.8', $address]]); // one public answer does not help
        $this->saveSettings(['host' => 'mail.trick.example'])->assertSessionHasErrors('host');
        $this->assertDatabaseCount('integration_settings', 0);
    }

    public function test_numbers_odd_names_and_other_ports_are_refused(): void
    {
        foreach (['127.0.0.1', '2130706433', '0x7f.1', '[::1]', 'localhost', 'user@smtp.hostinger.com', 'smtp.hostinger.com:22', 'smtp.hostinger.com/x', 'unknown.example'] as $host) {
            $this->saveSettings(['host' => $host])->assertSessionHasErrors('host');
        }

        foreach ([22, 25, 80, 3306, 6379] as $port) {
            $this->saveSettings(['port' => $port])->assertSessionHasErrors('port');
        }
    }

    public function test_a_name_that_turns_private_later_is_refused_when_connecting(): void
    {
        $this->saveSettings();
        $this->dns(['smtp.hostinger.com' => ['127.0.0.1']]);
        $this->expectException(UnsafeMailServer::class);
        app(SmtpTransportFactory::class)->make('smtp.hostinger.com', 465, 'u', 'p');
    }

    public function test_connected_is_shown_only_after_a_real_sign_in_and_errors_reveal_nothing(): void
    {
        $this->saveSettings();
        $this->get(self::URL)->assertSee('Never tested');

        $this->app->instance(SmtpTransportFactory::class, new class(app(SmtpDestination::class)) extends SmtpTransportFactory
        {
            public bool $works = false;

            public function signIn(string $host, int $port, string $username, string $password): void
            {
                $this->works || throw new RuntimeException("535 bad credentials for $username / $password");
            }
        });
        $this->post(self::URL.'/check')->assertSessionHas('error', fn ($message) => ! str_contains($message, 'care@') && ! str_contains($message, '535'));
        $this->assertSame('failed', IntegrationSetting::first()->check_status);

        app(SmtpTransportFactory::class)->works = true;
        $this->post(self::URL.'/check')->assertSessionHas('success');
        $this->assertSame('connected', IntegrationSetting::first()->check_status);

        $this->saveSettings(['from_name' => 'Changed']);
        $this->assertNull(IntegrationSetting::first()->check_status, 'An old result must not vouch for new settings.');
    }

    public function test_off_sends_nothing_even_when_env_has_a_mail_server(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.old.example', 'mail.from.address' => 'a@old.example']);
        $this->saveSettings();
        $this->post(self::URL.'/switch', ['enabled' => 0, 'revision' => 1, 'current_password' => 'password'])->assertSessionHas('success');
        $this->reload();
        $this->assertSame('array', config('mail.default'));
        $this->assertTrue(MailDelivery::discardsMessages());

        $this->post(self::URL.'/switch', ['enabled' => 1, 'revision' => 2, 'current_password' => 'password'])->assertSessionHas('success');
        $this->reload();
        $this->assertSame('admin_smtp', config('mail.default'));
    }

    public function test_switching_off_warns_about_customers_who_only_use_google(): void
    {
        $this->saveSettings();
        User::factory()->create(['role' => 'customer'])->forceFill(['has_password' => false])->save();
        $off = ['enabled' => 0, 'revision' => 1, 'current_password' => 'password'];

        $this->get(self::URL)->assertSee('name="confirm_lockout"', false);
        $this->post(self::URL.'/switch', $off)->assertSessionHasErrors('confirm_lockout');
        $this->assertTrue(IntegrationSetting::first()->enabled);
        $this->post(self::URL.'/switch', $off + ['confirm_lockout' => 1])->assertSessionHas('success');
    }

    public function test_the_test_message_goes_only_to_the_signed_in_admin(): void
    {
        $this->saveSettings();
        $this->reload();
        Mail::fake();
        $this->post(self::URL.'/test', ['to' => 'someone@else.example'])->assertSessionHas('success');
        Mail::assertSent(TransactionalMail::class, fn ($mail) => $mail->hasTo($this->admin->email) && ! $mail->hasTo('someone@else.example'));
    }

    public function test_password_reset_uses_the_branded_layout_and_no_notification_switch(): void
    {
        Notification::fake();
        $user = User::factory()->create(['name' => '<b>Asha</b>']);
        $user->sendPasswordResetNotification('TOKEN-1');
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $html = (string) $notification->toMail($user)->render();
            $this->assertStringContainsString('TOKEN-1', $html);
            $this->assertStringContainsString('&lt;b&gt;Asha', $html);
            $this->assertStringContainsString('Cleann Organics', $html);

            return true;
        });
    }
}
