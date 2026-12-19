<?php

namespace Tests\Feature\Auth;

use App\Services\Auth\Google\GoogleSignInConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** www.cleannorganics.com → https://cleannorganics.com (GET/HEAD only), so a visitor keeps one session. */
class CanonicalHostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.canonical_host' => 'cleannorganics.com']);
    }

    public function test_www_get_redirects_permanently_to_the_https_apex_keeping_path_and_query(): void
    {
        $this->get('http://www.cleannorganics.com/products/neem-soap?variant=3&utm_source=x')
            ->assertStatus(301)
            ->assertHeader('Location', 'https://cleannorganics.com/products/neem-soap?variant=3&utm_source=x');

        $this->get('https://WWW.cleannorganics.com/')
            ->assertStatus(301)->assertHeader('Location', 'https://cleannorganics.com/');

        $this->call('HEAD', 'https://www.cleannorganics.com/shop')->assertStatus(301);
    }

    public function test_the_redirect_sets_no_session_cookie(): void
    {
        $response = $this->get('https://www.cleannorganics.com/shop');

        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_posts_to_www_are_not_redirected(): void
    {
        // e.g. a Razorpay webhook registered on the www host: a redirect would drop its body.
        $response = $this->postJson('https://www.cleannorganics.com/api/webhooks/razorpay', []);

        $this->assertNotSame(301, $response->getStatusCode());
        $this->assertNotSame(302, $response->getStatusCode());
    }

    public function test_the_canonical_host_and_other_hosts_are_not_redirected(): void
    {
        $this->get('https://cleannorganics.com/up')->assertOk();
        $this->get('http://localhost/up')->assertOk();
        $this->get('https://www.example.com/up')->assertOk();
    }

    public function test_disabled_when_no_canonical_host_is_configured(): void
    {
        config(['app.canonical_host' => null]);

        $this->get('https://www.cleannorganics.com/up')->assertOk();
    }

    public function test_google_callback_and_sign_in_keep_one_session_on_the_canonical_host(): void
    {
        // Starting on www moves to the canonical host before any session or state exists ...
        $this->get('https://www.cleannorganics.com/auth/google/redirect')
            ->assertStatus(301)->assertHeader('Location', 'https://cleannorganics.com/auth/google/redirect');

        // ... and a callback that arrives on www keeps its code and state, byte for byte.
        $this->get('https://www.cleannorganics.com/auth/google/callback?state=a%2Bb&code=4%2F0AbC')
            ->assertStatus(301)->assertHeader('Location', 'https://cleannorganics.com/auth/google/callback?state=a%2Bb&code=4%2F0AbC');

        $this->assertSame('https://cleannorganics.com/auth/google/callback', app(GoogleSignInConfig::class)->callbackUrl());
    }

    public function test_encoded_product_urls_survive_and_the_target_does_not_redirect_again(): void
    {
        $target = $this->get('https://www.cleannorganics.com/products/Bamboo%20Steel%20Bottle?variant=3&a%5B%5D=1')->assertStatus(301)->headers->get('Location');
        $this->assertSame('https://cleannorganics.com/products/Bamboo%20Steel%20Bottle?variant=3&a%5B%5D=1', $target);

        $this->assertNotSame(301, $this->get($target)->getStatusCode()); // no loop
    }

    public function test_a_signed_razorpay_webhook_on_www_is_processed_not_redirected(): void
    {
        config(['services.razorpay.key' => 'rzp_test_x', 'services.razorpay.secret' => 's', 'services.razorpay.webhook_secret' => 'whs']);
        $body = json_encode(['event' => 'payment.authorized', 'payload' => []]);

        $this->call('POST', 'https://www.cleannorganics.com/api/webhooks/razorpay', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'whs'),
        ], $body)->assertOk();
    }
}
