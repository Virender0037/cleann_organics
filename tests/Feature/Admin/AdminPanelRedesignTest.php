<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Admin\DashboardMetrics;
use App\Services\Admin\DashboardPeriod;
use App\Services\Admin\SpreadsheetImportReader;
use App\Services\CsvExporter;
use App\Services\Storefront\StorefrontSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminPanelRedesignTest extends TestCase
{
    use RefreshDatabase;

    private int $number = 0;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'superadmin', 'status' => 'active']);
    }

    private function order(array $attributes = [], array $payment = []): Order
    {
        $at = $attributes['created_at'] ?? now();
        unset($attributes['created_at']);
        $order = new Order($attributes + [
            'user_id' => $attributes['user_id'] ?? User::factory()->create(['role' => 'customer'])->id,
            'order_number' => 'R-'.(++$this->number), 'subtotal' => 100, 'grand_total' => 100,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'confirmed',
        ]);
        $order->timestamps = false;
        $order->created_at = $order->updated_at = $at;
        $order->save();
        Payment::create($payment + ['order_id' => $order->id, 'payment_method' => $order->payment_method, 'amount' => $order->grand_total, 'status' => $order->payment_status]);

        return $order;
    }

    private function product(string $name = 'Soap', array $variant = [], array $product = []): Product
    {
        $category = Category::firstOrCreate(['slug' => 'care'], ['name' => 'Care', 'status' => 'active']);
        $row = Product::create($product + ['category_id' => $category->id, 'name' => $name, 'slug' => \Str::slug($name), 'status' => 'active', 'is_returnable' => false, 'return_days' => 7]);
        ProductVariant::create($variant + ['product_id' => $row->id, 'variant_name' => 'V', 'sku' => 'SKU-'.$row->id, 'enable_tiered_pricing' => false, 'single_quantity' => 1, 'single_price' => 10, 'status' => 'active', 'sort_order' => 0, 'is_default' => true, 'stock_quantity' => 20, 'low_stock_quantity' => 5, 'stock_status' => 'in_stock']);

        return $row;
    }

    private function metrics(array $query): DashboardMetrics
    {
        return new DashboardMetrics(DashboardPeriod::fromRequest(new Request($query)));
    }

    // ---- Dashboard -------------------------------------------------------

    public function test_revenue_excludes_test_mode_unpaid_and_refunded_orders(): void
    {
        $this->order(['payment_status' => 'paid', 'grand_total' => 300]);
        $this->order(['payment_status' => 'pending', 'grand_total' => 50]);
        $this->order(['payment_status' => 'refunded', 'grand_total' => 70, 'payment_method' => 'razorpay'], ['gateway_mode' => 'live', 'gateway_order_id' => 'order_l']);
        $this->order(['payment_status' => 'paid', 'grand_total' => 9999, 'payment_method' => 'razorpay'], ['gateway_mode' => 'test', 'gateway_order_id' => 'order_t']);

        $metrics = $this->metrics([]);
        $sales = $metrics->sales();

        $this->assertSame(300.0, $sales['net_revenue']);
        $this->assertSame(370.0, $sales['total_revenue']);
        $this->assertSame(3, $sales['orders']);
        $this->assertSame(50.0, $sales['cod_due']);
        $this->assertSame(1, $metrics->testOrders());
        $this->actingAs($this->admin())->get('/admin/dashboard')->assertOk()->assertSee('₹300.00')
            // The test order is listed under "Recent orders" with its badge, but the figures leave it out.
            ->assertSee('data-test-payment', false)->assertSee('1 test order was left out of this period.')
            ->assertDontSee('10,299');
    }

    public function test_today_follows_the_shop_timezone_not_utc(): void
    {
        config(['app.store_timezone' => 'Asia/Kolkata']);
        Carbon::setTestNow('2026-03-10 20:00:00'); // UTC, already 11 March 01:30 in India

        $this->order(['payment_status' => 'paid', 'created_at' => Carbon::parse('2026-03-10 19:00:00')]); // 11 March 00:30 IST
        $this->order(['payment_status' => 'paid', 'created_at' => Carbon::parse('2026-03-10 18:00:00')]); // 10 March 23:30 IST

        $this->assertSame(1, $this->metrics(['period' => 'today'])->sales()['orders']);
        $this->assertSame(1, $this->metrics(['period' => 'yesterday'])->sales()['orders']);

        $hours = collect($this->metrics(['period' => 'today'])->timeline())->where('orders', 1);
        $this->assertSame(['12 AM'], $hours->pluck('short')->all());

        $days = collect($this->metrics(['period' => 'custom', 'from' => '2026-03-09', 'to' => '2026-03-11'])->timeline());
        $this->assertSame([0, 1, 1], $days->pluck('orders')->all());

        $this->actingAs($this->admin())->get('/admin/sales/orders?from=2026-03-11&to=2026-03-11')->assertSee('R-1')->assertDontSee('R-2');
    }

    public function test_every_period_renders_and_a_bad_range_explains_itself(): void
    {
        $this->order(['payment_status' => 'paid']);
        $admin = $this->admin();

        foreach (['today', 'yesterday', 'last_7', 'last_30', 'this_month', 'last_month', 'nonsense'] as $period) {
            $this->actingAs($admin)->get('/admin/dashboard?period='.$period)->assertOk();
        }
        $this->get('/admin/dashboard?period=custom&from=2025-01-01&to=2026-06-30')->assertOk();
        $this->get('/admin/dashboard?period=custom&from=2026-02-10&to=2026-02-01')->assertOk()->assertSee('Showing the last 30 days instead');
        $this->get('/admin/dashboard?period=custom&from=2001-02-10&to=2026-02-01')->assertOk()->assertSee('two years or less');
        $this->get('/admin/dashboard?period[]=x&from[]=1')->assertOk();
    }

    public function test_returning_customers_are_those_who_ordered_before(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->order(['user_id' => $customer->id, 'created_at' => now()->subDays(90)]);
        $this->order(['user_id' => $customer->id]);
        $this->order();

        $this->assertSame(1, $this->metrics([])->customers()['returning']);
    }

    public function test_an_empty_shop_shows_empty_states_not_invented_figures(): void
    {
        $this->actingAs($this->admin())->get('/admin/dashboard')->assertOk()
            ->assertSee('No payments received for orders placed in this period.')
            ->assertSee('No courier shipments booked in this period.')
            ->assertSee('No orders yet.');
    }

    // ---- Cash on Delivery ------------------------------------------------

    public function test_cash_is_recorded_once_and_only_for_a_delivered_cod_order(): void
    {
        $admin = $this->admin();
        $order = $this->order(['order_status' => 'shipped']);
        $url = "/admin/sales/payments/{$order->payment->id}/collect";

        $this->actingAs($admin)->patch($url, ['amount_received' => '100'])->assertSessionHas('error');
        $this->assertSame('pending', $order->fresh()->payment_status);

        $order->update(['order_status' => 'delivered']);
        $this->actingAs($admin)->get("/admin/sales/payments/{$order->payment->id}")->assertSee('Record cash received');
        $this->actingAs($admin)->patch($url, ['amount_received' => '100.00', 'admin_note' => 'From courier'])->assertSessionHas('success');
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('paid', $order->payment->fresh()->status);
        $this->assertSame(100.0, $this->metrics([])->sales()['net_revenue']);

        $this->actingAs($admin)->patch($url, ['amount_received' => '100'])->assertSessionHas('error');

        $online = $this->order(['payment_method' => 'razorpay', 'order_status' => 'delivered']);
        $this->actingAs($admin)->patch("/admin/sales/payments/{$online->payment->id}/collect", ['amount_received' => '100'])->assertSessionHas('error');
        $this->assertSame('pending', $online->fresh()->payment_status);
    }

    public function test_customers_cannot_reach_the_new_admin_actions(): void
    {
        $order = $this->order(['order_status' => 'delivered']);
        $product = $this->product();
        $this->actingAs(User::factory()->create(['role' => 'customer']));

        $this->patch("/admin/sales/payments/{$order->payment->id}/collect")->assertRedirect('/admin/login');
        $this->patch('/admin/catalog/products/bulk', ['action' => 'deactivate', 'products' => [$product->id]])->assertRedirect('/admin/login');
        $this->patch("/admin/sales/orders/{$order->id}/note", ['notes' => 'x'])->assertRedirect('/admin/login');
        $this->get('/admin/search?q=soap')->assertRedirect('/admin/login');
        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame('active', $product->fresh()->status);
    }

    // ---- Orders ----------------------------------------------------------

    public function test_orders_can_be_found_by_awb_and_shipping_status(): void
    {
        $shipped = $this->order();
        $this->order();
        Shipment::create(['order_id' => $shipped->id, 'active_order_id' => $shipped->id, 'status' => Shipment::IN_TRANSIT, 'payment_type' => 'cod', 'awb_number' => 'AWB778899', 'courier_name' => 'Delhivery', 'package_weight_grams' => 500]);
        $this->actingAs($this->admin());

        $this->get('/admin/sales/orders')->assertSee('Delhivery')->assertSee('AWB778899')->assertSee('Not booked');
        $this->get('/admin/sales/orders?search=778899')->assertSee('R-1')->assertDontSee('R-2');
        $this->get('/admin/sales/orders?shipping_status=in_transit')->assertSee('R-1')->assertDontSee('R-2');
        $this->get('/admin/sales/orders?shipping_status=none')->assertSee('R-2')->assertDontSee('#R-1');
        $this->get('/admin/sales/orders?from=rubbish&to=2026-99-99')->assertOk()->assertSee('R-1');
        $this->assertStringContainsString('AWB778899', $this->get('/admin/sales/orders/export')->streamedContent());
    }

    public function test_order_history_and_private_note(): void
    {
        $order = $this->order(['confirmed_at' => now()]);
        $this->actingAs($this->admin());

        $this->patch("/admin/sales/orders/{$order->id}/note", ['notes' => 'Call before delivery <b>'])->assertSessionHas('success');
        $this->get("/admin/sales/orders/{$order->id}")->assertOk()
            ->assertSee('Order placed')->assertSee('Order confirmed')
            ->assertSee('Call before delivery &lt;b&gt;', false);

        $this->actingAs($order->user, 'web')->get("/orders/{$order->id}")->assertOk()->assertDontSee('Call before delivery');
    }

    // ---- Products --------------------------------------------------------

    public function test_product_filters_apply_to_the_list_and_the_export(): void
    {
        $this->product('Lemon Cleaner');
        $this->product('Copper Bottle', ['stock_quantity' => 0, 'stock_status' => 'out_of_stock']);
        $this->product('Old Brush', [], ['status' => 'draft']);
        $this->actingAs($this->admin());

        $this->get('/admin/catalog/products?stock=out')->assertSee('Copper Bottle')->assertDontSee('Lemon Cleaner');
        $this->get('/admin/catalog/products?status=draft')->assertSee('Old Brush')->assertDontSee('Copper Bottle');
        $this->get('/admin/catalog/products?search='.Product::firstWhere('name', 'Lemon Cleaner')->variants->first()->sku)->assertSee('Lemon Cleaner')->assertDontSee('Old Brush');
        $csv = $this->get('/admin/catalog/products/export?status=draft')->streamedContent();
        $this->assertStringContainsString('Old Brush', $csv);
        $this->assertStringNotContainsString('Lemon Cleaner', $csv);
    }

    public function test_bulk_actions_change_only_the_selected_products(): void
    {
        [$a, $b, $c] = [$this->product('A one'), $this->product('B two'), $this->product('C three')];
        $this->actingAs($this->admin());

        $this->patch('/admin/catalog/products/bulk', ['action' => 'deactivate', 'products' => [$a->id, $b->id]])->assertSessionHas('success');
        $this->assertSame(['inactive', 'inactive', 'active'], [$a->fresh()->status, $b->fresh()->status, $c->fresh()->status]);

        $this->patch('/admin/catalog/products/bulk', ['action' => 'delete', 'products' => [$c->id]])->assertSessionHasErrors('action');
        $this->patch('/admin/catalog/products/bulk', ['action' => 'activate'])->assertSessionHasErrors('products');
        $this->assertNotNull($c->fresh());
    }

    public function test_product_page_lists_its_variants_with_stock(): void
    {
        $product = $this->product('Lemon Cleaner', ['stock_quantity' => 3]);

        $this->actingAs($this->admin())->get("/admin/catalog/products/{$product->id}/edit")->assertOk()
            ->assertSee('Variants, prices and stock')->assertSee('3 left')->assertSee('No parcel size');
    }

    // ---- Customers, search, menu ----------------------------------------

    public function test_customer_page_counts_real_money_only(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Asha Rao']);
        $this->order(['user_id' => $customer->id, 'payment_status' => 'paid', 'grand_total' => 200]);
        $this->order(['user_id' => $customer->id, 'payment_status' => 'paid', 'grand_total' => 5000, 'payment_method' => 'razorpay'], ['gateway_mode' => 'test', 'gateway_order_id' => 'order_t']);
        $this->actingAs($this->admin());

        $html = $this->get("/admin/customers/{$customer->id}")->assertOk()->assertSee('Email and password')->getContent();
        $text = preg_replace('~\s+~', ' ', strip_tags($html));
        $this->assertStringContainsString('Total spent ₹200.00', $text);
        $this->assertStringContainsString('Average paid order ₹200.00', $text);
        $this->assertStringNotContainsString($customer->password, $html);

        $this->get('/admin/customers/'.$this->admin()->id)->assertNotFound();
    }

    public function test_search_finds_orders_customers_products_and_pages(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Asha Rao']);
        $this->order(['user_id' => $customer->id]);
        $this->product('Asha Soap');
        $this->actingAs($this->admin());

        $this->get('/admin/search?q=asha')->assertOk()->assertSee('#R-1')->assertSee('Asha Rao')->assertSee('Asha Soap');
        $this->get('/admin/search?q=coupons')->assertOk()->assertSee(route('admin.sales.coupons.index'), false);
        $this->get('/admin/search?q=%25%25')->assertOk()->assertSee('Nothing matches');
        $this->get('/admin/search?q[]=a')->assertOk();
    }

    public function test_menu_marks_the_current_page_even_on_edit_screens(): void
    {
        $product = $this->product();
        $html = $this->actingAs($this->admin())->get("/admin/catalog/products/{$product->id}/edit")->getContent();

        $this->assertMatchesRegularExpression('~<a href="[^"]*/admin/catalog/products"\s+class="is-active"\s+aria-current="page"~', $html);
        $this->assertSame(1, substr_count($html, 'class="is-active"'));
    }

    // ---- Reports, integrations, homepage switches ------------------------

    public function test_category_report_counts_paid_orders_only(): void
    {
        $product = $this->product('Lemon Cleaner');
        foreach (['paid' => 2, 'pending' => 7] as $status => $units) {
            $order = $this->order(['payment_status' => $status]);
            $order->items()->create(['product_id' => $product->id, 'product_name' => 'Lemon Cleaner', 'quantity' => $units, 'unit_price' => 50, 'total_price' => 50 * $units]);
        }
        $this->actingAs($this->admin());

        $this->get('/admin/reports/categories')->assertOk()->assertSee('Care')->assertSee('₹100.00')->assertSee('100.0%')->assertDontSee('₹350.00');
        $csv = $this->get('/admin/reports/categories/export')->streamedContent();
        $this->assertStringContainsString('Care,1,2,1,100.00', $csv);
        $this->get('/admin/reports/categories?from=2026-02-02&to=2026-01-01')->assertSessionHasErrors('to');

        // The dashboard counts units that were ordered, paid or not.
        $this->assertSame(9, $this->metrics([])->unitsSold());
        $this->assertSame(450.0, $this->metrics([])->byCategory()[0]['value']);
        $this->assertSame(9, $this->metrics([])->topProducts()[0]['value']);
    }

    public function test_shipment_report_lists_and_exports_stored_shipments(): void
    {
        $order = $this->order();
        Shipment::create(['order_id' => $order->id, 'active_order_id' => $order->id, 'status' => Shipment::DELIVERED, 'payment_type' => 'cod', 'cod_amount' => 100, 'awb_number' => 'AWB1', 'courier_name' => 'Delhivery', 'package_weight_grams' => 500]);
        $this->actingAs($this->admin());

        $this->get('/admin/reports/shipments')->assertOk()->assertSee('AWB1')->assertSee('#R-1');
        $this->get('/admin/reports/shipments?status=cancelled')->assertOk()->assertDontSee('AWB1');
        $this->get('/admin/reports/shipments?status=bogus')->assertSessionHasErrors('status');
        $this->assertStringContainsString('AWB1', $this->get('/admin/reports/shipments/export')->streamedContent());
    }

    public function test_integrations_never_claim_a_connection_that_was_not_checked(): void
    {
        config(['nimbuspost.enabled' => false]);
        Http::fake();
        $this->actingAs($this->admin());

        $this->get('/admin/settings/integrations')->assertOk()->assertSee('Not Configured')->assertSee('NIMBUSPOST_ENABLED=true')->assertSee('Not sending');
        $this->post('/admin/settings/integrations/nimbuspost/check')->assertSessionHas('error');
        Http::assertNothingSent();

        config(['nimbuspost' => array_merge(config('nimbuspost'), ['enabled' => true, 'api_key' => 'npk_secretkey', 'api_secret' => 'topsecret', 'warehouse_id' => 'W1', 'pickup_pincode' => '110059', 'base_url' => 'https://api-v2.nimbuspost.com'])]);
        $this->get('/admin/settings/integrations')->assertOk()->assertSee('Set up, not checked')->assertDontSee('npk_secretkey')->assertDontSee('topsecret');

        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['success' => false, 'error' => ['code' => 'UNAUTHORIZED', 'detail' => 'bad key', 'status' => 401]], 401)]);
        $this->post('/admin/settings/integrations/nimbuspost/check')->assertSessionHas('error');
        $this->get('/admin/settings/integrations')->assertSee('Check failed')->assertDontSee('topsecret');
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), '/v2/warehouses'));
    }

    public function test_homepage_sections_can_be_switched_off(): void
    {
        $this->product('Lemon Cleaner', [], ['is_latest' => true]);
        $settings = ['free_shipping_threshold' => 499, 'gift_voucher_threshold' => 999, 'voucher_value' => 150];
        $this->get('/')->assertSee('New Arrivals');
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/settings/storefront')->assertOk()->assertSee('Homepage sections');
        $this->actingAs($admin)->put('/admin/settings/storefront', $settings + ['home_show_new_arrivals' => '0'])->assertSessionHasNoErrors();
        $this->app->forgetInstance(StorefrontSettings::class);
        $this->get('/')->assertOk()->assertDontSee('New Arrivals');

        $this->actingAs($admin)->put('/admin/settings/storefront', $settings + ['home_show_new_arrivals' => 'maybe'])->assertSessionHasErrors('home_show_new_arrivals');
    }

    public function test_csv_exports_never_carry_a_live_spreadsheet_formula(): void
    {
        $export = fn (array $row) => (new CsvExporter)->stream('x.csv', ['a'], [$row]);
        ob_start();
        $export(['=HYPERLINK("http://evil.test")', '@SUM(A1)', '-12.50', '+91 98765 43210', 'Asha', 5])->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM(A1)", $csv);
        $this->assertStringContainsString('-12.50,"+91 98765 43210",Asha,5', $csv);

        $file = UploadedFile::fake()->createWithContent('x.csv', "name\n'=kept as typed\n'quoted\n");
        $rows = app(SpreadsheetImportReader::class)->parse($file)['rows'];
        $this->assertSame(['=kept as typed', "'quoted"], [$rows[0]['data']['name'], $rows[1]['data']['name']]);
    }

    /** Seen on the live site: Chrome put an email address into the Razorpay key field. Saving would have replaced the key. */
    public function test_browsers_cannot_fill_key_and_secret_fields_by_themselves(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
        $pages = ['admin.settings.payment-gateway.razorpay' => 6, 'admin.settings.authentication.google' => 2, 'admin.settings.nimbuspost.index' => 2, 'admin.settings.email.index' => 2];

        foreach ($pages as $route => $fields) {
            $this->assertSame($fields, substr_count($this->get(route($route))->assertOk()->getContent(), 'readonly data-no-autofill'), $route);
        }
        $this->assertStringContainsString("removeAttribute('readonly')", file_get_contents(public_path('assets/js/admin-panel.js')));
    }
}
