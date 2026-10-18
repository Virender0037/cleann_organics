<?php

namespace Tests\Feature\Storefront;

use App\Models\Address;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bank Transfer: the order page shows the merchant account from Admin → Settings → Payment (or the "our team will
 * share bank details" fallback), and an admin verifies/rejects it in Sales → Payments — the same
 * ManualUpiPaymentService::verify()/reject() path legacy Manual UPI uses.
 */
class BankTransferPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function bankTransferOrder(User $user, array $overrides = []): Order
    {
        $address = Address::create([
            'user_id' => $user->id,
            'type' => 'shipping',
            'name' => 'Jane Doe',
            'phone' => '9876543210',
            'address_line_1' => '221B Baker Street',
            'city' => 'Delhi',
            'state' => 'Delhi',
            'country' => 'India',
            'pincode' => '110001',
            'is_default' => true,
        ]);

        $order = Order::create(array_merge([
            'user_id' => $user->id,
            'address_id' => $address->id,
            'order_number' => 'ORD-BANK-'.uniqid(),
            'subtotal' => 250,
            'grand_total' => 250,
            'payment_method' => 'bank_transfer',
            'payment_status' => 'pending',
            'order_status' => 'pending',
            'shipping_name' => $address->name,
            'shipping_phone' => $address->phone,
            'shipping_address_line_1' => $address->address_line_1,
            'shipping_city' => $address->city,
            'shipping_state' => $address->state,
            'shipping_country' => $address->country,
            'shipping_pincode' => $address->pincode,
            'billing_same_as_shipping' => true,
        ], $overrides));

        Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'bank_transfer',
            'amount' => 250,
            'status' => 'pending',
        ]);

        return $order->fresh('payment');
    }

    private function configureBank(): void
    {
        Setting::setMany('payment', [
            'bank_account_name' => 'Cleann Organics Pvt Ltd',
            'bank_name' => 'HDFC Bank',
            'bank_account_number' => '50200012345678',
            'bank_ifsc' => 'HDFC0001234',
            'bank_branch' => 'Connaught Place',
            'bank_instructions' => 'Mention your order number in the remarks.',
        ]);
        Setting::forget('payment');
    }

    public function test_order_page_shows_configured_bank_details_for_an_unpaid_bank_transfer(): void
    {
        $this->configureBank();
        $user = User::factory()->create();
        $order = $this->bankTransferOrder($user);

        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Bank Transfer Details')
            ->assertSee('Cleann Organics Pvt Ltd')
            ->assertSee('HDFC Bank')
            ->assertSee('50200012345678')
            ->assertSee('HDFC0001234')
            ->assertSee('Connaught Place')
            ->assertSee('Mention your order number in the remarks.')
            ->assertDontSee('Our team will share bank details with you');
    }

    public function test_order_page_falls_back_when_bank_details_are_not_configured(): void
    {
        $user = User::factory()->create();
        $order = $this->bankTransferOrder($user);

        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Our team will share bank details with you')
            ->assertDontSee('Account Number');
    }

    public function test_bank_details_are_hidden_once_paid_and_on_other_payment_methods(): void
    {
        $this->configureBank();
        $user = User::factory()->create();

        $paid = $this->bankTransferOrder($user, ['payment_status' => 'paid', 'order_status' => 'confirmed']);
        $this->actingAs($user)->get(route('orders.show', $paid))->assertOk()->assertDontSee('50200012345678');

        $cod = $this->bankTransferOrder($user, ['payment_method' => 'cod']);
        $this->actingAs($user)->get(route('orders.show', $cod))->assertOk()->assertDontSee('50200012345678');
    }

    public function test_admin_can_verify_a_bank_transfer(): void
    {
        $order = $this->bankTransferOrder(User::factory()->create());
        $admin = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($admin)
            ->patch(route('admin.sales.payments.verify', $order->payment), ['admin_note' => 'NEFT ref 12345'])
            ->assertRedirect(route('admin.sales.payments.show', $order->payment));

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertSame('paid', $order->payment->status);
        $this->assertSame('NEFT ref 12345', $order->payment->admin_note);
    }

    public function test_admin_can_reject_a_bank_transfer_with_a_note(): void
    {
        $user = User::factory()->create();
        $order = $this->bankTransferOrder($user);
        $admin = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($admin)
            ->patch(route('admin.sales.payments.reject', $order->payment))
            ->assertSessionHasErrors('admin_note');

        $this->actingAs($admin)
            ->patch(route('admin.sales.payments.reject', $order->payment), ['admin_note' => 'No matching credit found'])
            ->assertRedirect(route('admin.sales.payments.show', $order->payment));

        $order->refresh();
        $this->assertSame('rejected', $order->payment->status);
        $this->assertSame('pending', $order->payment_status);

        // The customer sees why, and the bank transfer stays payable.
        $this->actingAs($user)->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('No matching credit found');
    }
}
