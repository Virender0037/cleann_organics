<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\AdminRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PackingSlipTest extends TestCase
{
    use RefreshDatabase;

    private function order(array $values = []): Order
    {
        $order = Order::create($values + [
            'user_id' => User::factory()->create(['email' => 'buyer'.uniqid().'@example.test'])->id, 'order_number' => 'ORD-'.strtoupper(uniqid()),
            'subtotal' => 731, 'discount_amount' => 13, 'shipping_amount' => 17, 'tax_amount' => 0, 'grand_total' => 735,
            'payment_method' => 'cod', 'payment_status' => 'pending', 'order_status' => 'confirmed', 'notes' => 'private note',
            'shipping_name' => 'Asha <b>Verma</b>', 'shipping_phone' => '9876543210', 'shipping_address_line_1' => '221B Baker Street',
            'shipping_city' => 'Delhi', 'shipping_state' => 'Delhi', 'shipping_country' => 'India', 'shipping_pincode' => '110001', 'billing_same_as_shipping' => true,
        ]);
        $order->items()->create(['product_name' => 'Rose Floor Cleaner', 'variant_sku' => 'RFC-500', 'variant_size' => '500 ml', 'variant_color' => 'Pink', 'variant_pack_quantity' => 3, 'quantity' => 2, 'unit_price' => 311, 'total_price' => 622]);
        $order->items()->create(['product_name' => 'Bamboo Brush', 'variant_sku' => 'BB-1', 'quantity' => 1, 'unit_price' => 109, 'total_price' => 109]);

        return $order;
    }

    private function open(Order $order, ?User $as = null)
    {
        return $this->actingAs($as ?? User::factory()->create(['role' => 'superadmin']))->get(route('admin.sales.orders.packing-slip', $order));
    }

    public function test_it_shows_what_to_pack_and_where_it_goes_and_no_money_or_contact_data(): void
    {
        Setting::setMany('general', ['site_name' => 'Cleann Organics', 'gst_number' => '07AAAAA0000A1Z5']);
        $order = $this->order();
        Payment::create(['order_id' => $order->id, 'payment_method' => 'cod', 'amount' => 735, 'status' => 'pending', 'transaction_id' => 'TXN-SECRET']);

        $this->open($order)->assertOk()
            ->assertSee('Cleann Organics')->assertSee($order->order_number)->assertSee($order->created_at->inStoreTime()->format('d M Y'))
            ->assertSee('Asha <b>Verma</b>')->assertDontSee('Asha <b>Verma</b>', false)
            ->assertSee('221B Baker Street')->assertSee('110001')
            ->assertSee('Rose Floor Cleaner')->assertSee('RFC-500')->assertSee('500 ml, Pink, Pack of 3')->assertSee('3 units in total')
            ->assertSee('No courier booked yet.')->assertSee('Before the parcel leaves')->assertSee('size: A4', false)
            ->assertDontSee('₹')->assertDontSee('735')->assertDontSee('311')->assertDontSee('TXN-SECRET')->assertDontSee('Cash on Delivery')
            ->assertDontSee('9876543210')->assertDontSee($order->user->email)->assertDontSee('07AAAAA0000A1Z5')->assertDontSee('private note')
            ->assertDontSee('Do not send yet');
    }

    public function test_the_booked_courier_is_shown_but_not_a_cancelled_one(): void
    {
        $order = $this->order();
        $shipment = Shipment::forceCreate(['order_id' => $order->id, 'active_order_id' => $order->id, 'provider' => 'nimbuspost', 'status' => 'booked', 'payment_type' => 'cod',
            'awb_number' => 'AWB777', 'provider_shipment_id' => 'NP-55', 'courier_name' => 'Fast Courier', 'package_weight_grams' => 600, 'package_length_cm' => 10, 'package_width_cm' => 8, 'package_height_cm' => 20]);

        $this->open($order)->assertSee('AWB777')->assertSee('NP-55')->assertSee('Fast Courier')->assertDontSee('No courier booked yet.');
        $shipment->forceFill(['status' => 'cancelled', 'active_order_id' => null])->save();
        $this->open($order->fresh())->assertDontSee('AWB777')->assertSee('No courier booked yet.');
    }

    public function test_cancelled_units_are_left_out(): void
    {
        $order = $this->order();
        OrderItem::where('variant_sku', 'RFC-500')->update(['quantity' => 1, 'cancelled_quantity' => 1]);
        OrderItem::where('variant_sku', 'BB-1')->update(['quantity' => 0, 'cancelled_quantity' => 1]);

        $this->open($order)->assertSee('1 cancelled, already left out')->assertSee('1 unit in total')->assertDontSee('Bamboo Brush');
    }

    public function test_an_order_that_must_not_leave_says_so(): void
    {
        $this->open($this->order(['order_status' => 'cancelled']))->assertSee('Do not send yet. This order is cancelled.');
        $this->open($this->order(['payment_method' => 'bank_transfer']))->assertSee('Do not send yet. The bank transfer has not been verified yet');
    }

    public function test_only_staff_who_may_see_orders_can_open_it(): void
    {
        $order = $this->order();
        $url = route('admin.sales.orders.packing-slip', $order);
        $this->get($url)->assertRedirect('/admin/login');
        $this->actingAs($order->user)->get($url)->assertRedirect('/admin/login');
        $this->open($order)->assertOk();
        $this->get('/admin/sales/orders/999999/packing-slip')->assertNotFound();

        foreach (AdminRoles::defaults() as $name => $definition) {
            $staff = User::factory()->create(['role' => 'staff', 'email' => uniqid().'@example.test']);
            $staff->syncRoles([Role::findByName($name, 'admin')]);
            $this->open($order, $staff)->assertStatus(in_array('orders.view', AdminRoles::expand($definition[1]), true) ? 200 : 403);
        }
        $this->assertSame('orders.view', AdminAccess::permissionFor('admin.sales.orders.packing-slip'));
    }

    public function test_the_order_page_links_to_it(): void
    {
        $order = $this->order();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']))->get(route('admin.sales.orders.show', $order))->assertOk()
            ->assertSee(route('admin.sales.orders.packing-slip', $order), false)->assertSee('Print Packing Slip')->assertDontSee('not available yet');
    }
}
