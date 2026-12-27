<?php

namespace Tests\Feature\Admin\Staff;

use App\Models;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\AdminRoles;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** The single gate in front of the panel: every route decided, refused by default, and no page offers what the gate refuses. */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        $user = User::factory()->create(['role' => 'staff']);
        $user->assignRole(Role::findByName($role, AdminAccess::GUARD));

        return $user;
    }

    private function adminRoutes(): Collection
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.') && ! in_array($route->getName(), ['admin.login', 'admin.login.store', 'admin.logout'], true));
    }

    public function test_every_admin_route_has_a_known_permission_and_passes_the_gate(): void
    {
        $known = [...AdminAccess::permissions(), AdminAccess::ANY_STAFF];

        foreach ($this->adminRoutes() as $route) {
            $this->assertContains(AdminAccess::permissionFor($route->getName()), $known, $route->getName().' has no permission, so nobody could use it.');
            $this->assertContains('superadmin', $route->gatherMiddleware(), $route->getName());
        }

        $this->assertNull(AdminAccess::permissionFor('admin.something.new.index'));
        $this->assertNull(AdminAccess::permissionFor('admin.catalog.products.surprise'));
        $this->assertNull(AdminAccess::permissionFor(null));
    }

    public function test_changing_routes_never_need_only_a_view_permission(): void
    {
        foreach ($this->adminRoutes() as $route) {
            if (array_diff($route->methods(), ['GET', 'HEAD']) !== []) {
                $permission = AdminAccess::permissionFor($route->getName());
                $this->assertFalse(str_ends_with((string) $permission, '.view'), $route->getName().' changes data with '.$permission);
            }
        }
    }

    public function test_the_ten_starting_roles(): void
    {
        $this->assertSame(
            ['Administrator', 'Order Manager', 'Product Manager', 'Inventory Manager', 'Finance Manager', 'Shipping Manager', 'Customer Support', 'Marketing Manager', 'Read-only Analyst'],
            Role::where('guard_name', 'admin')->orderBy('id')->pluck('name')->all(),
        );
        $super = User::factory()->create(['role' => 'superadmin']);

        foreach (AdminAccess::permissions() as $permission) {
            $this->assertTrue($super->canAdmin($permission));
        }

        $this->assertFalse($super->canAdmin('made.up'));

        foreach (['Order Manager', 'Product Manager', 'Inventory Manager', 'Shipping Manager', 'Customer Support', 'Marketing Manager'] as $role) {
            $staff = $this->staff($role);

            foreach (['payments.verify', 'payments.collect', 'payment_settings.manage', 'staff.create', 'roles.manage', 'financial_reports.view'] as $no) {
                $this->assertFalse($staff->canAdmin($no), "$role has $no");
            }
        }

        foreach ($this->staff('Read-only Analyst')->getAllPermissions() as $permission) {
            $this->assertStringEndsWith('.view', $permission->name);
        }
    }

    public function test_running_the_role_sync_again_keeps_the_shops_own_changes(): void
    {
        $role = Role::findByName('Customer Support', AdminAccess::GUARD);
        $role->revokePermissionTo('messages.delete');
        AdminRoles::sync();

        $this->assertFalse(Role::findByName('Customer Support', AdminAccess::GUARD)->hasPermissionTo('messages.delete', AdminAccess::GUARD));
        $this->assertSame(9, Role::where('guard_name', 'admin')->count());
    }

    public function test_staff_without_a_role_can_open_only_the_landing_page(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()->assertDontSee('Net revenue');
        $this->actingAs($staff)->get(route('admin.sales.orders.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.profile.edit'))->assertOk();
    }

    public function test_a_refusal_is_enforced_on_direct_requests_and_logged(): void
    {
        $support = $this->staff('Customer Support');

        $this->actingAs($support)->post(route('admin.sales.coupons.store'), ['code' => 'X'])->assertForbidden();
        $this->actingAs($support)->get(route('admin.sales.orders.export'))->assertForbidden();
        $this->actingAs($support)->get(route('admin.settings.payment-gateway.razorpay'))->assertForbidden();

        $this->assertSame(3, ActivityLog::where('user_id', $support->id)->where('outcome', 'denied')->count());
        $this->assertDatabaseCount('coupons', 0);
    }

    public function test_suspending_or_demoting_ends_the_open_session_on_the_next_request(): void
    {
        foreach ([['status' => 'inactive'], ['role' => 'customer']] as $change) {
            $staff = $this->staff('Order Manager');
            $this->actingAs($staff)->get(route('admin.sales.orders.index'))->assertOk();
            User::whereKey($staff->id)->update($change);
            $this->app['auth']->guard('admin')->setUser($staff->fresh());
            $this->get(route('admin.sales.orders.index'))->assertRedirect(route('admin.login'));
        }
    }

    /** Opens every page each role may open, with real records, and follows nothing it may not use. */
    public function test_no_page_offers_a_role_something_it_may_not_do(): void
    {
        $records = $this->records();
        $problems = [];
        $checked = 0;

        foreach (array_keys(AdminRoles::defaults()) as $role) {
            $staff = $this->staff($role);

            foreach ($this->adminRoutes() as $route) {
                $name = $route->getName();

                if (! in_array('GET', $route->methods(), true) || ! AdminAccess::allowsRoute($name, $staff)
                    || str_ends_with($name, 'export') || str_ends_with($name, 'template') || str_ends_with($name, 'proof') || str_ends_with($name, 'evidence')) {
                    continue;
                }

                $parameters = [];

                foreach ($route->parameterNames() as $parameter) {
                    if (! isset($records[$parameter])) {
                        $problems[] = "no sample record for {{$parameter}} on $name";

                        continue 2;
                    }
                    $parameters[$parameter] = $records[$parameter];
                }

                $response = $this->actingAs($staff)->get(route($name, $parameters));

                if ($response->isRedirect()) {
                    continue;
                }

                if ($response->status() !== 200) {
                    $problems[] = "$role: $name → {$response->status()}";

                    continue;
                }

                $checked++;

                foreach ($this->offered($response->getContent()) as $offer) {
                    if (! AdminAccess::allowsRoute($offer, $staff)) {
                        $problems[] = "$role: $name offers $offer";
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($problems)), implode("\n", array_unique($problems)));
        $this->assertGreaterThan(250, $checked);
    }

    /** @return list<string> admin route names linked or posted to by a page */
    private function offered(string $html): array
    {
        $names = [];
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xpath = new DOMXPath($document);

        foreach ($xpath->query('//a[@href] | //form[@action]') as $node) {
            $isForm = $node->nodeName === 'form';

            // A form inside, or made of, a disabled fieldset cannot be sent.
            if ($isForm && $xpath->query('.//fieldset[@disabled] | ancestor::fieldset[@disabled]', $node)->length) {
                continue;
            }

            $method = $isForm ? strtoupper($node->getAttribute('method') ?: 'GET') : 'GET';
            $spoofed = $isForm ? $xpath->query('.//input[@name="_method"]/@value', $node)->item(0) : null;

            try {
                $name = Route::getRoutes()->match(Request::create($node->getAttribute($isForm ? 'action' : 'href'), $spoofed ? strtoupper($spoofed->nodeValue) : $method))->getName();
            } catch (HttpException) {
                continue;
            }

            if (str_starts_with((string) $name, 'admin.') && $name !== 'admin.logout') {
                $names[] = $name;
            }
        }

        return array_unique($names);
    }

    private function records(): array
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Models\Category::create(['name' => 'Bottles', 'slug' => 'bottles', 'status' => 'active']);
        $product = Models\Product::create(['name' => 'Bottle', 'slug' => 'bottle', 'category_id' => $category->id, 'status' => 'active']);
        $variant = $product->variants()->create(['sku' => 'B-1', 'single_price' => 100, 'single_quantity' => 1, 'stock_quantity' => 0, 'low_stock_quantity' => 5, 'stock_status' => 'in_stock', 'status' => 'active', 'is_default' => true]);
        $order = Models\Order::forceCreate(['user_id' => $customer->id, 'order_number' => 'ORD-1', 'subtotal' => 100, 'grand_total' => 100, 'payment_method' => 'bank_transfer', 'payment_status' => 'pending', 'order_status' => 'pending']);
        $item = $order->items()->create(['product_id' => $product->id, 'product_variant_id' => $variant->id, 'product_name' => 'Bottle', 'variant_sku' => 'B-1', 'quantity' => 1, 'total_price' => 100, 'unit_price' => 100]);
        $payment = Models\Payment::forceCreate(['order_id' => $order->id, 'payment_method' => 'bank_transfer', 'amount' => 100, 'status' => 'pending']);
        $return = Models\ReturnRequest::forceCreate(['order_id' => $order->id, 'user_id' => $customer->id, 'return_number' => 'RET-1', 'reason' => 'Damaged', 'status' => 'requested']);
        $zone = Models\ShippingZone::create(['name' => 'Delhi', 'zone_type' => 'city', 'state' => 'Delhi', 'city' => 'Delhi', 'status' => 'active']);
        $method = Models\ShippingMethod::create(['name' => 'Standard', 'code' => 'standard', 'status' => 'active']);

        $blogCategory = Models\BlogCategory::create(['name' => 'C', 'slug' => 'c', 'status' => 'active']);

        return [
            'category' => $category, 'product' => $product, 'variant' => $variant, 'order' => $order, 'payment' => $payment, 'return' => $return,
            'customer' => $customer, 'zone' => $zone, 'method' => $method,
            'tag' => Models\Tag::create(['name' => 'Eco', 'slug' => 'eco', 'status' => 'active']),
            'taxRate' => Models\TaxRate::create(['name' => 'GST', 'percentage' => 18, 'status' => 'active']),
            'rate' => Models\ShippingRate::create(['shipping_zone_id' => $zone->id, 'min_weight' => 0, 'max_weight' => 5, 'shipping_charge' => 60, 'status' => 'active']),
            'coupon' => Models\Coupon::create(['code' => 'A10', 'type' => 'percentage', 'value' => 10, 'status' => 'active', 'start_date' => '2026-01-01', 'end_date' => '2027-01-01']),
            'address' => Models\Address::forceCreate(['user_id' => $customer->id, 'name' => 'A', 'type' => 'shipping', 'phone' => '9999999999', 'address_line_1' => 'x', 'city' => 'Delhi', 'state' => 'Delhi', 'pincode' => '110001']),
            'page' => Models\Page::create(['title' => 'P', 'slug' => 'p', 'content' => 'x', 'status' => 'active']),
            'blog' => Models\Blog::forceCreate(['title' => 'B', 'slug' => 'b', 'content' => 'x', 'status' => 'draft', 'blog_category_id' => $blogCategory->id, 'user_id' => $customer->id]),
            'blogCategory' => $blogCategory,
            'blogTag' => Models\BlogTag::create(['name' => 'T', 'slug' => 't', 'status' => 'active']),
            'faq' => Models\Faq::create(['question' => 'Q', 'answer' => 'A', 'status' => 'active']),
            'teamMember' => Models\TeamMember::create(['name' => 'M', 'designation' => 'D', 'status' => 'active']),
            'testimonial' => Models\Testimonial::create(['name' => 'N', 'message' => 'C', 'rating' => 5, 'status' => 'inactive']),
            'banner' => Models\HomeBanner::create(['section' => 'hero', 'title' => 'H', 'status' => 'active', 'link_type' => 'none', 'image' => 'x.jpg']),
            'reel' => Models\Reel::create(['title' => 'R', 'instagram_url' => 'https://www.instagram.com/reel/abc/', 'status' => 'active']),
            'message' => Models\ContactMessage::create(['name' => 'N', 'email' => 'n@example.com', 'subject' => 'S', 'message' => 'M', 'status' => 'unread']),
            'type' => 'order_placed',
            'version' => Models\ContentVersion::first(),
            'relation' => Models\ProductRelation::create(['product_id' => $product->id, 'related_product_id' => $product->id, 'type' => 'similar']),
            'cancellation' => Models\OrderCancellation::create(['order_id' => $order->id, 'open_order_id' => $order->id, 'reason' => 'x', 'requested_by_type' => 'customer']),
            'refund' => Models\Refund::create(['refund_number' => 'RFD-1', 'request_key' => 'k', 'order_id' => $order->id, 'payment_id' => $payment->id, 'source' => 'manual', 'channel' => 'manual', 'amount_paise' => 100, 'reason' => 'x']),
            'user' => User::factory()->create(['role' => 'superadmin']),
            'role' => Role::findByName('Read-only Analyst', AdminAccess::GUARD),
            'activityLog' => ActivityLog::create(['module' => 'orders', 'action' => 'updated', 'actor_name' => 'X']),
        ];
    }
}
