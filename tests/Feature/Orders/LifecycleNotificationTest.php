<?php

namespace Tests\Feature\Orders;

use App\Models\EmailDelivery;
use App\Services\Integrations\IntegrationProblem;
use App\Services\Inventory\StockService;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Orders\CancellationService;
use App\Services\Orders\RefundService;
use App\Services\Orders\ReturnService;
use App\Services\Shipping\Exceptions\NimbusPostAuthenticationFailed;
use App\Services\Shipping\NimbusPostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

class LifecycleNotificationTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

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

    private function types(): array
    {
        return EmailDelivery::orderBy('id')->pluck('type')->reject(fn ($type) => in_array($type, ['order_placed', 'admin_new_order', 'payment_received'], true))->values()->all();
    }

    public function test_a_cancellation_and_its_refund(): void
    {
        $order = $this->orderOf([[$this->variant(), 1]]);
        $service = app(CancellationService::class);
        $service->approve($service->request($order, 'x', $this->admin(), true), $this->admin());
        $this->assertSame(['cancellation_requested', 'admin_cancellation_requested', 'refund_requested', 'admin_refund_approval', 'cancellation_approved'], $this->types());

        $refunds = app(RefundService::class);
        $refund = $refunds->approve($order->refunds()->first(), $this->admin());
        $refunds->recordPayout($refund, $this->admin(), 'upi', 'UTR1');
        $this->assertSame('refund_processed', $this->types()[5]);
        $this->assertCount(6, $this->types());
    }

    public function test_a_return_from_request_to_inspection(): void
    {
        $order = $this->orderOf([[$this->variant(), 1]], ['order_status' => 'delivered', 'delivered_at' => now()]);
        $returns = app(ReturnService::class);
        $admin = $this->admin();
        $return = $returns->request($order, [$order->items[0]->id => ['quantity' => 1]], 'x', [], ['staff' => $admin]);
        $returns->approve($return, $admin);
        $returns->logistics($return, 'picked_up', []);
        $returns->logistics($return, 'received', []);
        $returns->inspect($return, $admin, [$return->items()->first()->id => ['accepted' => 1, 'restock' => 1]], null);
        $this->assertSame(['return_requested', 'admin_return_requested', 'return_approved', 'return_pickup', 'return_received', 'admin_return_inspection', 'return_inspected'], $this->types());
        $this->assertSame('1 item accepted, 0 not accepted', EmailDelivery::where('type', 'return_inspected')->first()->variables['result']);
    }

    public function test_a_rolled_back_step_and_test_money_are_not_announced(): void
    {
        $order = $this->orderOf([[$this->variant(), 1]]);

        try {
            DB::transaction(function () use ($order) {
                app(CancellationService::class)->request($order, 'x', $this->admin(), true);
                throw new RuntimeException('later failure');
            });
        } catch (RuntimeException) {
        }

        app(RefundService::class)->request($this->razorpayOrder(500, 'test')->payment, 100, 'manual', 'x', 'k');
        $this->assertSame([], $this->types());
    }

    public function test_low_stock_is_announced_when_the_level_is_crossed_not_with_every_sale(): void
    {
        $variant = $this->variant(6);
        $variant->update(['low_stock_quantity' => 5]);
        $stock = app(StockService::class);

        foreach ([1, 1, 1] as $sold) {
            $stock->change($variant->id, -$sold, 'sale');
        }
        $this->assertSame(['admin_low_stock'], $this->types());
        $stock->change($variant->id, 10, 'adjustment');
        $stock->change($variant->id, -9, 'sale');
        $this->assertSame(['admin_low_stock', 'admin_low_stock'], $this->types());
    }

    public function test_an_integration_problem_is_announced_once_a_day_and_not_for_one_slow_answer(): void
    {
        IntegrationProblem::noAnswer('NimbusPost', 'slow');
        IntegrationProblem::noAnswer('NimbusPost', 'slow');
        $this->assertSame([], $this->types());
        IntegrationProblem::noAnswer('NimbusPost', 'slow');
        IntegrationProblem::noAnswer('NimbusPost', 'slow');
        $this->assertSame(['admin_integration_failure'], $this->types());

        // A refused key is reported straight away, from a real call.
        config(['nimbuspost.enabled' => true, 'nimbuspost.api_key' => 'npk_test', 'nimbuspost.api_secret' => 'secret-value', 'nimbuspost.warehouse_id' => 'W', 'nimbuspost.pickup_pincode' => '110059', 'nimbuspost.base_url' => 'https://api-v2.nimbuspost.com']);
        $this->travel(1)->days();
        Http::fake(['*' => Http::response(['success' => false, 'error' => ['code' => 'UNAUTHORIZED']], 401)]);
        try {
            app(NimbusPostService::class)->track('AWB1');
        } catch (NimbusPostAuthenticationFailed) {
        }
        $this->assertCount(2, $this->types());
        $this->assertStringNotContainsString('secret-value', json_encode(EmailDelivery::all()));
    }
}
