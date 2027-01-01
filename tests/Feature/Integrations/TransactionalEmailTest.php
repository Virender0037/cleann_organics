<?php

namespace Tests\Feature\Integrations;

use App\Mail\TransactionalMail;
use App\Models\Category;
use App\Models\EmailDelivery;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Payment\RazorpayPaymentService;
use App\Services\Shipping\FulfilmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

/** What a customer and the shop hear between registration and delivery. Nothing leaves: mail and NimbusPost are faked. */
class TransactionalEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.shop.example', 'mail.from.address' => 'care@shop.example']);
        Mail::fake();
        $templates = app(NotificationTemplates::class);
        $templates->saveAdminRecipients('boss@shop.example');

        foreach (array_keys(NotificationCatalog::all()) as $type) {
            $templates->save($type, ['enabled' => '1']);
        }
    }

    private function customer(): User
    {
        return User::firstOrCreate(['email' => 'asha@customer.example'], ['name' => 'Asha', 'password' => Hash::make('old-password-1')]);
    }

    private function order(array $with = []): Order
    {
        $order = Order::forceCreate($with + [
            'user_id' => $this->customer()->id, 'order_number' => 'ORD-9', 'subtotal' => 60, 'shipping_amount' => 60, 'grand_total' => 120, 'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'pending',
            'shipping_name' => 'Asha <b>Verma</b>', 'shipping_address_line_1' => '12 Lake Road', 'shipping_city' => 'Pune', 'shipping_state' => 'Maharashtra', 'shipping_pincode' => '411001',
        ]);
        $product = Product::firstOrCreate(['slug' => 'comb'], ['name' => 'Neem Comb', 'category_id' => Category::firstOrCreate(['slug' => 'care'], ['name' => 'Care', 'status' => 'active'])->id, 'status' => 'active']);
        OrderItem::forceCreate(['order_id' => $order->id, 'product_id' => $product->id, 'product_name' => 'Neem Comb', 'variant_size' => 'Single', 'quantity' => 1, 'unit_price' => 60, 'total_price' => 60]);

        return $order;
    }

    private function payment(Order $order, array $with = []): Payment
    {
        return Payment::forceCreate($with + ['order_id' => $order->id, 'payment_method' => $order->payment_method, 'gateway_mode' => $order->payment_method === 'razorpay' ? 'live' : null, 'amount' => $order->grand_total, 'status' => 'pending']);
    }

    private function shipment(Order $order, array $with = []): Shipment
    {
        return Shipment::create($with + ['order_id' => $order->id, 'provider' => 'nimbuspost', 'active_order_id' => $order->id, 'status' => Shipment::BOOKED, 'payment_type' => 'cod', 'cod_amount' => 120, 'awb_number' => 'AWB777', 'courier_name' => 'Ekart', 'provider_order_id' => 'N-1', 'booked_at' => now(),
            'package_weight_grams' => 100, 'package_length_cm' => 10, 'package_width_cm' => 10, 'package_height_cm' => 5]);
    }

    /** @return list<string> types sent since the last call, in order */
    private function sent(): array
    {
        static $seen = [];
        $this->app->terminate();
        $from = $seen[$this->name()] ?? 0;
        $rows = EmailDelivery::where('id', '>', $from)->orderBy('id')->get();
        $seen[$this->name()] = $rows->max('id') ?? $from;
        $this->assertSame([], $rows->where('status', '!=', EmailDelivery::ACCEPTED)->pluck('type')->all());

        return $rows->pluck('type')->all();
    }

    private function mail(string $words): TransactionalMail
    {
        return Mail::sent(TransactionalMail::class, fn ($mail) => str_contains($mail->title, $words))->last() ?? $this->fail("No email \"{$words}\"");
    }

    public function test_a_new_customer_is_welcomed_once_and_a_staff_account_is_not(): void
    {
        $this->post('/register', ['name' => 'Ravi', 'email' => 'ravi@customer.example', 'password' => 'Long-password-1', 'password_confirmation' => 'Long-password-1'])->assertRedirect();
        $this->assertSame(['account_welcome'], $this->sent());
        $this->assertStringContainsString('Hello Ravi', $this->mail('Welcome to')->render());

        User::factory()->create(['role' => 'staff']);
        $this->assertSame([], $this->sent());
    }

    public function test_every_way_to_change_a_password_is_announced_but_signing_in_is_not(): void
    {
        $user = $this->customer();
        DB::table('users')->where('id', $user->id)->update(['password' => password_hash('old-password-1', PASSWORD_BCRYPT, ['cost' => 5])]); // re-hashed at sign-in
        $this->post('/login', ['email' => $user->email, 'password' => 'old-password-1'])->assertRedirect();
        $this->assertSame([], $this->sent());

        $this->put('/password', ['current_password' => 'old-password-1', 'password' => 'New-password-22', 'password_confirmation' => 'New-password-22'])->assertSessionHasNoErrors();
        $this->assertSame(['account_password_changed'], $this->sent());

        $this->post('/logout');
        $this->travel(1)->minutes();
        $this->post('/reset-password', ['token' => Password::createToken($user->fresh()), 'email' => $user->email, 'password' => 'Other-password-3', 'password_confirmation' => 'Other-password-3'])->assertSessionHasNoErrors();
        $this->assertSame(['account_password_changed'], $this->sent());
        $this->assertStringNotContainsString('Other-password-3', $this->mail('password was changed')->render());
    }

    public function test_a_changed_email_address_is_reported_to_the_old_one(): void
    {
        $this->actingAs($this->customer())->patch('/profile', ['name' => 'Asha', 'email' => 'new@customer.example'])->assertSessionHasNoErrors();
        $this->assertSame(['account_security'], $this->sent());
        Mail::assertSent(TransactionalMail::class, fn ($mail) => $mail->hasTo('asha@customer.example') && ! $mail->hasTo('new@customer.example'));
    }

    public function test_an_order_step_by_step_with_the_real_figures(): void
    {
        $order = $this->order();
        $this->assertSame(['order_placed', 'admin_new_order'], $this->sent());
        $html = $this->mail('received your order')->render();

        foreach (['Neem Comb (Single) × 1', '₹60.00', '₹120.00', 'Cash on Delivery', '12 Lake Road', 'Pune, Maharashtra 411001', '/orders/'.$order->id, '&lt;b&gt;Verma'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $html);

        foreach (['confirmed' => ['order_confirmed'], 'packed' => ['order_packed']] as $status => $expected) {
            $order->update(['order_status' => $status]);
            $order->update(['order_status' => $status]);
            $this->assertSame($expected, $this->sent());
        }
    }

    public function test_an_online_order_is_announced_when_it_is_paid_and_once(): void
    {
        $order = $this->order(['payment_method' => 'razorpay']);
        $payment = $this->payment($order);
        $this->assertSame([], $this->sent());

        app(RazorpayPaymentService::class)->markFailed($order, 'Card declined');
        app(RazorpayPaymentService::class)->markFailed($order, 'Card declined'); // the webhook after the browser
        $this->assertSame(['payment_failed', 'admin_payment_failed'], $this->sent());
        $this->assertStringNotContainsString('Card declined', $this->mail('did not go through')->render());

        $payment->refresh()->update(['status' => 'paid']);
        $payment->update(['status' => 'paid', 'meta' => ['again' => 1]]);
        $this->assertSame(['order_placed', 'admin_new_order', 'payment_received', 'admin_payment_received'], $this->sent());

        // Another failure on the same day of a second try is not repeated.
        $payment->update(['status' => 'pending']);
        $payment->update(['status' => 'failed']);
        $this->assertSame([], $this->sent());
    }

    public function test_test_mode_says_nothing_at_all(): void
    {
        $payment = $this->payment($this->order(['payment_method' => 'razorpay']), ['gateway_mode' => 'test']);
        $payment->update(['status' => 'failed']);
        $payment->update(['status' => 'paid']);
        $this->assertSame([], $this->sent());
    }

    public function test_a_bank_transfer_is_checked_and_refused_with_the_note(): void
    {
        $payment = $this->payment($this->order(['payment_method' => 'bank_transfer']));
        $this->sent();
        $payment->update(['submitted_at' => now(), 'upi_reference' => 'UTR1']);
        $this->assertSame(['admin_payment_check'], $this->sent());
        $payment->update(['status' => 'rejected', 'rejected_at' => now(), 'admin_note' => 'Amount differs']);
        $this->assertSame(['payment_rejected'], $this->sent());
        $this->assertStringContainsString('Amount differs', $this->mail('could not find your payment')->render());
    }

    public function test_the_courier_and_the_admin_together_say_shipped_and_delivered_once(): void
    {
        $order = $this->order(['order_status' => 'packed']);
        $shipment = $this->shipment($order);
        $this->sent();

        config(['nimbuspost.enabled' => true, 'nimbuspost.base_url' => 'https://api-v2.nimbuspost.com', 'nimbuspost.api_key' => 'npk_x', 'nimbuspost.api_secret' => 'y', 'nimbuspost.warehouse_id' => 'W', 'nimbuspost.pickup_pincode' => '110059']);
        $answer = null;
        Http::fake(function () use (&$answer) {
            return Http::response(['success' => true, 'data' => ['orderStatus' => $answer, 'shipment' => [], 'latest' => null]]);
        });
        $expected = ['in_transit' => ['order_shipped'], 'out_for_delivery' => ['order_out_for_delivery'], 'delivered' => ['order_delivered']];

        foreach ($expected as $answer => $types) {
            app(FulfilmentService::class)->refreshTracking($shipment->refresh());

            if ($shipment->refresh()->isTrackable()) {
                app(FulfilmentService::class)->refreshTracking($shipment); // the same answer an hour later
            }

            $this->assertSame($types, $this->sent(), $answer);
        }

        $html = $this->mail('has shipped')->render();
        $this->assertStringContainsString('AWB777', $html);
        $this->assertStringContainsString('Ekart', $html);
        $this->assertStringContainsString('Track your order', $html);

        $order->refresh()->update(['order_status' => 'shipped']);
        $order->update(['order_status' => 'delivered']);
        $this->assertSame([], $this->sent());
    }

    public function test_a_booking_that_failed_reaches_the_shop_and_never_the_customer(): void
    {
        $shipment = $this->shipment($this->order(), ['status' => Shipment::CREATING, 'awb_number' => null]);
        $this->sent();
        $shipment->update(['status' => Shipment::FAILED, 'active_order_id' => null, 'failure_reason' => 'Wallet balance is too low.']);
        $this->assertSame(['admin_shipment_failed'], $this->sent());
        $this->assertStringContainsString('Wallet balance is too low.', $this->mail('was not booked')->render());
    }

    public function test_a_change_that_is_rolled_back_is_never_announced(): void
    {
        $order = $this->order(['payment_method' => 'razorpay']);
        $payment = $this->payment($order);

        try {
            DB::transaction(function () use ($order, $payment) {
                $payment->update(['status' => 'paid']);
                $order->update(['order_status' => 'confirmed']);
                throw new RuntimeException;
            });
        } catch (RuntimeException) {
        }

        $this->assertSame([], $this->sent());
    }

    public function test_selling_out_sends_one_message_instead_of_two(): void
    {
        $product = Product::create(['name' => 'Comb', 'slug' => 'c', 'category_id' => Category::create(['name' => 'A', 'slug' => 'a', 'status' => 'active'])->id, 'status' => 'active']);
        $variant = ProductVariant::create(['product_id' => $product->id, 'sku' => 'C1', 'stock_quantity' => 9, 'low_stock_quantity' => 5, 'enable_tiered_pricing' => false, 'single_price' => 10, 'stock_status' => 'in_stock', 'is_default' => true, 'status' => 'active']);
        $variant->update(['stock_quantity' => 4]);
        $this->assertSame(['admin_low_stock'], $this->sent());
        $variant->update(['stock_quantity' => 0]);
        $this->assertSame(['admin_out_of_stock'], $this->sent());
        $variant->update(['stock_quantity' => 9]);
        $variant->update(['stock_quantity' => 0]);
        $this->assertSame(['admin_out_of_stock'], $this->sent());
    }

    public function test_every_preview_shows_support_details_and_no_placeholder(): void
    {
        Setting::setMany('general', ['company_email' => 'help@shop.example', 'company_phone' => '+91 99999 00000']);
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));

        foreach (array_keys(NotificationCatalog::all()) as $type) {
            $html = $this->get(route('admin.settings.email.notifications.preview', $type))->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', $html, $type);
            $this->assertStringContainsString('help@shop.example', $html);
            $this->assertStringContainsString('+91 99999 00000', $html);
        }
    }
}
