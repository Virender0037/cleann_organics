<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\Auth\Google\GoogleSignInConfig;
use App\Support\MailDelivery;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Concerns\FakesGoogle;
use Tests\TestCase;

/** Getting back into an account by email, especially for customers who only ever used Google. Google is MOCKED. */
class MailRecoveryTest extends TestCase
{
    use FakesGoogle, RefreshDatabase;

    private function googleOnlyCustomer(): User
    {
        $this->signInWithGoogle();
        $user = User::where('email', 'asha@gmail.com')->firstOrFail();
        $this->post('/logout');

        return $user;
    }

    private function smtp(array $overrides = []): void
    {
        config($overrides + [
            'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.hostinger.com', 'mail.mailers.smtp.username' => 'care@cleann.test',
            'mail.mailers.smtp.password' => 'MAIL-PASSWORD-NEVER-SHOWN', 'mail.from.address' => 'care@cleann.test',
        ]);
    }

    public function test_google_only_customer_gets_back_in_after_google_is_switched_off(): void
    {
        Notification::fake();
        $this->enableGoogle();
        $user = $this->googleOnlyCustomer();
        $this->enableGoogle(['enabled' => false]);

        $this->get('/sign-in')->assertOk()->assertDontSee('data-google-button', false)->assertSee('Did you sign up with Google?');
        $this->get('/auth/google/redirect')->assertRedirect(route('sign-in'));

        $this->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'New-pass-123', 'password_confirmation' => 'New-pass-123'])
            ->assertSessionHasNoErrors();
        $this->post('/login', ['email' => $user->email, 'password' => 'New-pass-123']);
        $this->assertAuthenticatedAs($user->fresh(), 'web');
        $this->assertTrue($user->fresh()->hasPassword());

        // Nobody is left without a way in, so the hint is gone too.
        $this->post('/logout');
        app(GoogleSignInConfig::class)->refresh();
        $this->get('/sign-in')->assertDontSee('Did you sign up with Google?');
    }

    public function test_hint_is_not_shown_while_google_works_or_was_never_set_up(): void
    {
        $this->get('/sign-in')->assertDontSee('Did you sign up with Google?');
        $this->enableGoogle();
        $this->googleOnlyCustomer();
        $this->get('/sign-in')->assertSee('data-google-button', false)->assertDontSee('Did you sign up with Google?');
    }

    public function test_admin_must_confirm_before_shutting_out_customers_without_a_password(): void
    {
        $settings = $this->enableGoogle();
        $this->googleOnlyCustomer();
        config(['mail.default' => 'log']);
        $this->actingAsAdmin(User::factory()->create(['role' => 'superadmin', 'status' => 'active'])->fresh());
        $url = '/admin/settings/authentication/google';
        $revision = fn () => ['revision' => (int) $settings->fresh()->revision];

        $this->get($url)->assertOk()->assertSee('They would be locked out.')->assertSee('name="confirm_lockout"', false);

        $this->post($url.'/disable', $revision())->assertSessionHasErrors('confirm_lockout');
        $this->post($url.'/access', $revision() + ['mode' => 'testers'])->assertSessionHasErrors('confirm_lockout');
        $this->assertTrue($settings->fresh()->enabled);
        $this->assertSame('everyone', $settings->fresh()->access_mode);

        $this->post($url.'/disable', $revision() + ['confirm_lockout' => '1'])->assertSessionHas('success');
        $this->assertFalse($settings->fresh()->enabled);
    }

    public function test_mail_server_failure_is_friendly_and_logs_no_credentials(): void
    {
        $log = Log::spy();
        Password::shouldReceive('sendResetLink')->once()->andThrow(new TransportException('Failed to authenticate care@cleann.test'));

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'a@b.test'])
            ->assertRedirect('/forgot-password')->assertSessionHasErrors('email');

        $log->shouldHaveReceived('error')->once()->withArgs(fn ($message, $context) => $message === 'password_reset.email_failed' && ! str_contains(json_encode($context), 'care@'));
    }

    public function test_mail_problems_are_recognised(): void
    {
        $this->smtp();
        $this->assertNull(MailDelivery::problem());

        foreach ([['mail.default' => 'log'], ['mail.default' => 'array'], ['mail.mailers.smtp.host' => '127.0.0.1'], ['mail.from.address' => 'hello@example.com']] as $broken) {
            $this->smtp($broken);
            $this->assertNotNull(MailDelivery::problem(), json_encode($broken));
        }
    }

    public function test_mail_check_never_prints_the_password_and_sends_only_on_request(): void
    {
        Mail::fake();
        $this->smtp();

        $this->artisan('mail:check')->doesntExpectOutputToContain('MAIL-PASSWORD-NEVER-SHOWN')->expectsOutputToContain('look complete')->assertSuccessful();
        $this->artisan('mail:check', ['--to' => 'nonsense'])->assertFailed();

        config(['mail.default' => 'log']);
        $this->artisan('mail:check')->expectsOutputToContain('not delivered')->assertFailed();
    }

    public function test_admin_email_page_says_which_settings_send_the_mail(): void
    {
        $this->actingAsAdmin(User::factory()->create(['role' => 'superadmin', 'status' => 'active'])->fresh());

        $this->get('/admin/settings/email')->assertOk()->assertDontSee('not used to send email yet')->assertSee("The server's .env file");
    }

    public function test_live_site_without_a_mail_server_does_not_claim_a_reset_email_was_sent(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        config(['mail.default' => 'log']);
        $this->withoutMiddleware(ValidateCsrfToken::class); // only skipped by itself in the testing environment
        $this->app['env'] = 'production';

        $known = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);
        $known->assertSessionHasErrors('email')->assertSessionMissing('status');
        $message = session('errors')->first('email');
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@cleann.test'])->assertSessionHasErrors(['email' => $message]);
        Notification::assertNothingSent();

        $this->smtp();
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);
    }
}
