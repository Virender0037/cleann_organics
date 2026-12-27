<?php

namespace Tests\Feature\Integrations;

use App\Mail\TransactionalMail;
use App\Models\EmailDelivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private NotificationTemplates $templates;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.shop.example', 'mail.from.address' => 'care@shop.example']);
        Mail::fake();
        $this->templates = app(NotificationTemplates::class);
    }

    private function switchOn(string ...$types): void
    {
        foreach ($types as $type) {
            $this->templates->save($type, ['enabled' => '1']);
        }
    }

    private function order(array $with = []): Order
    {
        $user = User::firstOrCreate(['email' => 'asha@customer.example'], ['name' => 'Asha', 'password' => 'x']);

        return Order::forceCreate($with + ['user_id' => $user->id, 'order_number' => 'ORD-9', 'subtotal' => 500, 'grand_total' => 549, 'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'pending']);
    }

    /** What happens after the page response. */
    private function finish(): void
    {
        $this->app->terminate();
    }

    public function test_everything_is_off_until_switched_on(): void
    {
        foreach (array_keys(NotificationCatalog::all()) as $type) {
            $this->assertFalse($this->templates->enabled($type), $type);
        }

        $this->order();
        $this->finish();
        $this->assertDatabaseCount('email_deliveries', 0);
        Mail::assertNothingSent();
    }

    public function test_every_default_text_uses_only_its_own_placeholders_and_fills_them_all(): void
    {
        $examples = array_map(fn ($variable) => $variable[1], NotificationCatalog::VARIABLES);

        foreach (NotificationCatalog::all() as $type => $item) {
            $this->assertSame([], $this->templates->unknownPlaceholders($type, $item['subject'].$item['body']), $type);
            $text = $this->templates->render($type, $examples);
            $this->assertDoesNotMatchRegularExpression('/[{}]/', $text['subject'].$text['body'], $type);
            $this->assertSame([], array_diff($item['variables'], array_keys(NotificationCatalog::VARIABLES)));
        }
    }

    public function test_an_order_email_is_sent_once_with_the_real_values(): void
    {
        $this->switchOn('order_placed', 'admin_new_order');
        $this->templates->saveAdminRecipients('Boss@shop.example, second@shop.example');
        $order = $this->order();
        app(Notifier::class)->customer('order_placed', 'asha@customer.example', $order, []); // the same event again
        $this->finish();

        Mail::assertSent(TransactionalMail::class, 3);
        Mail::assertSent(TransactionalMail::class, fn ($mail) => $mail->hasTo('asha@customer.example') && str_contains($mail->title, 'ORD-9') && str_contains($mail->body, '₹549.00') && str_contains($mail->render(), '/orders/'.$order->id));
        $this->assertSame(3, EmailDelivery::where('status', 'accepted')->count());
    }

    public function test_a_rolled_back_order_is_never_announced(): void
    {
        $this->switchOn('order_placed');

        try {
            DB::transaction(function () {
                $this->order();
                throw new RuntimeException('checkout failed');
            });
        } catch (RuntimeException) {
        }

        $this->finish();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('email_deliveries', 0);
    }

    public function test_test_mode_payments_are_not_announced_as_money(): void
    {
        $this->switchOn('payment_received');

        foreach (['test', 'live'] as $mode) {
            $order = $this->order(['order_number' => 'ORD-'.$mode, 'payment_method' => 'razorpay']);
            Payment::forceCreate(['order_id' => $order->id, 'payment_method' => 'razorpay', 'gateway_mode' => $mode, 'amount' => 549, 'status' => 'pending'])->update(['status' => 'paid']);
        }

        $this->finish();
        Mail::assertSent(TransactionalMail::class, 1);
        Mail::assertSent(TransactionalMail::class, fn ($mail) => str_contains($mail->title, 'ORD-live'));
    }

    public function test_failures_are_kept_without_details_and_retried_at_most_three_times(): void
    {
        $this->switchOn('order_placed');
        Mail::shouldReceive('to')->times(3)->andThrow(new RuntimeException('550 asha@customer.example rejected, password hunter2'));
        $this->order();
        $this->finish();
        $delivery = EmailDelivery::firstOrFail();
        $this->assertSame(['failed', 1], [$delivery->status, $delivery->attempts]);

        for ($i = 0; $i < 4; $i++) {
            $this->artisan('notifications:retry')->assertSuccessful();
            $this->finish();
        }

        $this->assertSame(['failed', 3], [$delivery->fresh()->status, $delivery->fresh()->attempts]);
        $row = json_encode((array) DB::table('email_deliveries')->first());
        $this->assertStringNotContainsString('asha@', $row);
        $this->assertStringNotContainsString('hunter2', $row);
        $this->assertSame('a•••@customer.example', $delivery->fresh()->maskedRecipient());
    }

    public function test_an_old_or_accepted_message_is_not_retried(): void
    {
        $this->switchOn('order_placed');
        $this->order();
        $this->finish();
        $this->travel(3)->days();
        EmailDelivery::query()->insert(array_merge(EmailDelivery::first()->getAttributes(), ['id' => 99, 'event_key' => 'old', 'status' => 'failed', 'created_at' => now()->subDays(3)]));
        $this->artisan('notifications:retry')->expectsOutputToContain('Retried 0');
        Mail::assertSent(TransactionalMail::class, 1);
    }

    // ------------------------------------------------------------ Editor

    public function test_wording_accepts_placeholders_only_and_no_code(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $url = '/admin/settings/email/notifications/order_placed';

        foreach (['{{ config("app.key") }}', '{!! 1 !!}', '<?php echo 1; ?>', '@php echo 1; @endphp', '<script>alert(1)</script>', '<a href="javascript:x">x</a>', 'Hi {password}', 'Hi {refund_amount}'] as $bad) {
            $this->put($url, ['subject' => 'Hello', 'body' => $bad])->assertSessionHasErrors('body');
        }
        $this->put($url, ['subject' => "a\nBcc: x@y.example", 'body' => 'x'])->assertSessionHasErrors('subject');

        $this->put($url, ['subject' => 'Thanks, {customer_name}', 'body' => 'Order {order_number} & more, 5 > 3'])->assertSessionHasNoErrors();
        $this->assertSame('Thanks, Asha Verma', $this->templates->render('order_placed', ['customer_name' => 'Asha Verma'])['subject']);
        $this->post($url.'/reset')->assertSessionHas('success');
        $this->assertFalse($this->templates->text('order_placed')['customised']);
        $this->get('/admin/settings/email/notifications/nope')->assertNotFound();
    }

    public function test_values_from_customers_are_text_never_html_or_templates(): void
    {
        $this->templates->save('order_placed', ['subject' => 'For {customer_name}', 'body' => 'Dear {customer_name}']);
        $text = $this->templates->render('order_placed', ['customer_name' => "<img src=x onerror=1> {order_number}\r\nBcc: a@b.example", 'order_number' => 'SECRET']);
        $this->assertStringNotContainsString("\n", $text['subject']);
        $this->assertStringContainsString('{order_number}', $text['body']); // not expanded a second time
        $html = (new TransactionalMail($text['subject'], $text['body'], 'Go', 'javascript:alert(1)'))->render();
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_preview_history_and_manual_retry(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $preview = $this->post('/admin/settings/email/notifications/order_placed/preview', ['subject' => 'Draft {order_number}', 'body' => 'Text'])->assertOk()->assertSee('Draft ORD-1024');
        $this->assertStringContainsString('sandbox', $preview->headers->get('Content-Security-Policy'));
        $this->assertDatabaseMissing('settings', ['group' => 'notifications']);

        $this->switchOn('order_placed');
        $this->order();
        $this->finish();
        $delivery = EmailDelivery::firstOrFail();
        $this->get('/admin/settings/email/deliveries')->assertOk()->assertSee('Accepted by the mail server')->assertDontSee('asha@customer.example');
        $this->post("/admin/settings/email/deliveries/{$delivery->id}/retry")->assertSessionHas('error');

        $delivery->update(['status' => 'failed']);
        $this->post("/admin/settings/email/deliveries/{$delivery->id}/retry")->assertSessionHas('success');
        $this->finish();
        $this->assertSame('accepted', $delivery->fresh()->status);
    }

    public function test_admin_notifications_need_a_recipient_first(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $this->post('/admin/settings/email/notifications/admin_new_order/switch', ['enabled' => 1])->assertSessionHas('error');
        $this->put('/admin/settings/email/notifications/recipients', ['recipients' => 'not-an-email'])->assertSessionHasErrors('recipients');
        $this->put('/admin/settings/email/notifications/recipients', ['recipients' => 'boss@shop.example'])->assertSessionHasNoErrors();
        $this->post('/admin/settings/email/notifications/admin_new_order/switch', ['enabled' => 1])->assertSessionHas('success');
        $this->assertTrue($this->templates->enabled('admin_new_order'));
    }
}
