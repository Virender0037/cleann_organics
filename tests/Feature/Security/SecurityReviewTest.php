<?php

namespace Tests\Feature\Security;

use App\Models\Address;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Page;
use App\Models\Refund;
use App\Models\User;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

/** Attacks tried against the whole application, beside the tests of each module. */
class SecurityReviewTest extends TestCase
{
    use MakesOrders;
    use RefreshDatabase;

    public function test_every_admin_address_refuses_visitors_and_customers_whatever_the_method(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $tried = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'admin.') || in_array($route->getName(), ['admin.login', 'admin.login.store', 'admin.logout'], true)) {
                continue;
            }

            $url = '/'.preg_replace('/\{\w+\??\}/', '1', $route->uri());
            $method = strtolower(array_values(array_diff($route->methods(), ['HEAD']))[0]);

            foreach ([null, $customer] as $user) {
                $user ? $this->actingAs($user) : $this->app['auth']->forgetGuards();
                $status = $this->{$method}($url)->baseResponse;
                $this->assertTrue($status->isRedirect(route('admin.login')) || in_array($status->getStatusCode(), [401, 403, 404, 419], true), ($user ? 'customer ' : 'visitor ').$method.' '.$url.' → '.$status->getStatusCode());
                $tried++;
            }
        }

        $this->assertGreaterThan(400, $tried);
    }

    public function test_one_customer_cannot_reach_anything_of_another(): void
    {
        $this->policy(['customer_cancellation' => true, 'customer_returns' => true, 'partial_cancellation' => true]);
        $order = $this->razorpayOrder(500, 'live', ['paid' => false]);
        $delivered = $this->orderOf([[$this->variant(), 1]], ['order_status' => 'delivered', 'delivered_at' => now()]);
        $address = Address::forceCreate(['user_id' => $order->user_id, 'type' => 'shipping', 'name' => 'Owner', 'phone' => '9999999999', 'address_line_1' => 'Secret Lane', 'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001']);
        $this->actingAs(User::factory()->create());

        foreach (Route::getRoutes() as $route) {
            if (! preg_match('/^orders\/\{order\}/', $route->uri())) {
                continue;
            }

            $method = strtolower(array_values(array_diff($route->methods(), ['HEAD']))[0]);
            $url = strtr('/'.$route->uri(), ['{order}' => $delivered->id, '{return}' => 1, '{evidence}' => 1]);
            $this->assertContains($this->{$method}($url)->getStatusCode(), [403, 404], $method.' '.$url);
        }

        $this->put('/addresses/'.$address->id, ['name' => 'Thief', 'type' => 'shipping', 'phone' => '9999999999', 'address_line_1' => 'x', 'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001'])->assertStatus(404);
        $this->delete('/addresses/'.$address->id)->assertStatus(404);
        $this->assertSame('Owner', $address->fresh()->name);
        $this->get('/account-setting')->assertDontSee('Secret Lane');
        $this->post(route('checkout.store'), ['address_id' => $address->id, 'payment_method' => 'cod']);
        $this->assertSame(0, Order::where('user_id', auth()->id())->count());
    }

    public function test_nobody_makes_themselves_staff_through_a_form(): void
    {
        $evil = ['role' => 'superadmin', 'status' => 'active', 'is_admin' => 1, 'permissions' => ['staff.create']];
        $this->post('/register', $evil + ['name' => 'Mallory', 'email' => 'mallory@example.com', 'password' => 'Long-pass-77!', 'password_confirmation' => 'Long-pass-77!']);
        $mallory = User::where('email', 'mallory@example.com')->firstOrFail();
        $this->assertSame('customer', $mallory->fresh()->role);
        $this->actingAs($mallory)->patch('/profile', $evil + ['name' => 'Mallory M', 'email' => 'mallory@example.com']);
        $this->assertSame('customer', $mallory->fresh()->role);
        $this->assertFalse($mallory->fresh()->isStaff());
    }

    public function test_every_admin_route_has_a_permission(): void
    {
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (str_starts_with($name, 'admin.') && ! in_array($name, ['admin.login', 'admin.login.store', 'admin.logout'], true)) {
                $this->assertNotNull(AdminAccess::permissionFor($name), $name);
            }
        }
    }

    public function test_every_page_forbids_framing_and_type_guessing(): void
    {
        foreach (['/', '/shop', '/admin/login', '/nothing-here', '/api/webhooks/razorpay'] as $url) {
            $this->get($url)->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }

    public function test_guessing_is_slowed_down_per_address_and_per_customer(): void
    {
        foreach (range(1, 40) as $i) {
            $this->post('/login', ['email' => "victim$i@example.com", 'password' => 'x']);
        }
        $this->post('/login', ['email' => 'victim41@example.com', 'password' => 'x'])->assertStatus(429);

        foreach (range(1, 40) as $i) {
            $this->post('/admin/login', ['email' => "boss$i@example.com", 'password' => 'x']);
        }
        $this->post('/admin/login', ['email' => 'boss41@example.com', 'password' => 'x'])->assertStatus(429);

        Coupon::create(['code' => 'REAL', 'type' => 'fixed', 'value' => 10, 'status' => 'active', 'start_date' => '2026-01-01', 'end_date' => '2030-01-01']);
        $this->actingAs(User::factory()->create());
        foreach (range(1, 20) as $i) {
            $this->post(route('checkout.coupon.apply'), ['code' => 'GUESS'.$i]);
        }
        $this->post(route('checkout.coupon.apply'), ['code' => 'REAL'])->assertStatus(429);
    }

    /** A real upload: the content decides its type, not the name (the framework's fake files go by the name). */
    private function upload(string $name, string $content): UploadedFile
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'up'), $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_a_program_or_a_drawing_with_scripts_is_not_accepted_as_a_picture(): void
    {
        Storage::fake('public');
        $this->actingAs($this->admin());
        $files = [
            $this->upload('shell.php', '<?php system($_GET["c"]); ?>'),
            $this->upload('shell.png', '<?php system($_GET["c"]); ?>'),
            $this->upload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            $this->upload('page.html', '<script>alert(1)</script>'),
        ];

        foreach ($files as $file) {
            $this->post('/admin/catalog/categories', ['name' => 'X', 'slug' => 'x', 'status' => 'active', 'image' => $file])->assertSessionHasErrors('image');
        }

        // A real picture with a program hidden behind it is stored under a picture's name, never as .php.
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($image);
        $mixed = $this->upload('photo.php.png', ob_get_clean().'<?php system("id"); ?>');
        $this->post('/admin/catalog/categories', ['name' => 'Y', 'slug' => 'y', 'status' => 'active', 'image' => $mixed])->assertSessionHasNoErrors();
        $this->assertSame([], array_filter(Storage::disk('public')->allFiles(), fn ($path) => ! preg_match('/^[\w\/-]+\.(png|webp|json)$/', $path)));
    }

    public function test_text_typed_by_customers_and_staff_never_runs_as_code(): void
    {
        $bad = '<script>alert(1)</script>';
        $order = $this->orderOf([[$this->variant(5, 100, ['name' => $bad]), 1]], ['notes' => $bad]);
        $order->user->update(['name' => $bad]);
        $page = Page::create(['title' => 'P', 'slug' => 'p', 'content' => $bad, 'status' => 'active']);
        $refund = Refund::create(['refund_number' => 'R1', 'request_key' => 'r1', 'order_id' => $order->id, 'payment_id' => $order->payment->id, 'source' => 'manual', 'channel' => 'manual', 'amount_paise' => 100, 'reason' => $bad]);
        $this->get('/page/p')->assertOk()->assertDontSee($bad, false);
        $this->actingAs($this->admin());

        foreach (['/admin/sales/orders', '/admin/sales/orders/'.$order->id, '/admin/sales/orders/'.$order->id.'/print', '/admin/customers', '/admin/reports/refunds', '/admin/sales/refunds/'.$refund->id, '/admin/catalog/products', '/admin/cms/review', '/admin/search?q='.urlencode($bad), '/admin/reports/refunds?search='.urlencode($bad)] as $url) {
            $this->get($url)->assertOk()->assertDontSee($bad, false);
        }

        $this->put('/admin/cms/pages/'.$page->id, ['title' => 'P', 'status' => 'active', 'canonical_url' => 'javascript:alert(1)'])->assertSessionHasErrors('canonical_url');
    }

    public function test_search_boxes_treat_sql_as_text(): void
    {
        $this->orderOf([[$this->variant(), 1]]);
        $sql = "x' OR '1'='1";
        $this->get('/shop?search='.urlencode($sql))->assertOk()->assertDontSee('SQLSTATE');
        $this->actingAs($this->admin());

        foreach (['refunds', 'cod-collections', 'bank-transfers', 'reconciliation', 'cancellations', 'cancelled-orders', 'return-inspections', 'returns-to-origin', 'orders', 'payments', 'products', 'customers'] as $report) {
            $response = $this->get("/admin/reports/$report?search=".urlencode($sql))->assertOk()->assertDontSee('ORD-', true);
        }
        $this->get('/admin/reports/collections?method='.urlencode($sql))->assertSessionHasErrors('method');
    }

    public function test_private_files_have_no_public_address(): void
    {
        $this->assertFalse(Route::has('storage.local'));
        $this->get('/storage/../../.env')->assertNotFound();
    }
}
