<?php

namespace Tests\Feature\Auth;

use App\Models\Address;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\Customers\AccountDeletionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Deleting a customer account removes personal data but never orders, payments, returns or shipments. */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create([
            'name' => 'Asha Rao', 'email' => 'asha@example.com', 'phone' => '9876543210', 'role' => 'customer', 'status' => 'active',
        ])->fresh();
    }

    private function paidOrder(User $user): Order
    {
        $address = Address::create([
            'user_id' => $user->id, 'type' => 'shipping', 'name' => 'Asha Rao', 'phone' => '9876543210', 'address_line_1' => '1 Main Road',
            'city' => 'Delhi', 'state' => 'Delhi', 'country' => 'India', 'pincode' => '110001', 'is_default' => true,
        ]);
        $order = Order::create([
            'user_id' => $user->id, 'address_id' => $address->id, 'order_number' => 'ORD-'.uniqid(), 'subtotal' => 400, 'discount_amount' => 0,
            'shipping_amount' => 0, 'tax_amount' => 61.02, 'grand_total' => 400, 'payment_method' => 'razorpay', 'payment_status' => 'paid',
            'order_status' => 'confirmed', 'notes' => 'Ring the bell', 'shipping_name' => 'Asha Rao', 'shipping_phone' => '9876543210',
            'shipping_address_line_1' => '1 Main Road', 'shipping_city' => 'Delhi', 'shipping_state' => 'Delhi', 'shipping_country' => 'India', 'shipping_pincode' => '110001',
        ]);
        Payment::create(['order_id' => $order->id, 'payment_method' => 'razorpay', 'amount' => 400, 'status' => 'paid', 'gateway_payment_id' => 'pay_'.uniqid()]);
        Shipment::create(['order_id' => $order->id, 'provider' => 'nimbuspost', 'status' => 'booked', 'payment_type' => 'prepaid', 'package_weight_grams' => 500]);
        DB::table('returns')->insert(['order_id' => $order->id, 'user_id' => $user->id, 'return_number' => 'RET-'.uniqid(), 'reason' => 'Damaged']);

        return $order;
    }

    private function deleteAccount(User $user)
    {
        return $this->actingAs($user, 'web')->delete('/profile', ['password' => 'password']);
    }

    public function test_financial_records_survive_and_the_account_becomes_anonymous(): void
    {
        $user = $this->customer();
        $order = $this->paidOrder($user);
        $before = DB::table('orders')->find($order->id);
        $oldRememberToken = $user->remember_token;

        $this->deleteAccount($user)->assertRedirect('/');
        $this->assertGuest('web');

        $after = DB::table('orders')->find($order->id);
        $this->assertEquals(array_diff_key((array) $before, ['address_id' => 1]), array_diff_key((array) $after, ['address_id' => 1]), 'only the address back-reference may change');
        $this->assertNull($after->address_id);

        foreach (['orders', 'payments', 'shipments', 'returns'] as $table) {
            $this->assertSame(1, DB::table($table)->count(), $table);
        }

        $row = DB::table('users')->find($user->id);
        $this->assertNotNull($row->anonymized_at);
        $this->assertSame(['Deleted customer', 'inactive', null], [$row->name, $row->status, $row->phone]);
        $this->assertNotSame($oldRememberToken, $row->remember_token); // old "remember me" cookies are dead
        $this->assertSame('deleted-'.$user->id.'@deleted.invalid', $row->email);
        $this->assertStringNotContainsStringIgnoringCase('asha', json_encode($row));
    }

    public function test_personal_rows_tokens_sessions_and_picture_are_removed(): void
    {
        Storage::fake('public');
        config(['session.driver' => 'database']);
        $user = $this->customer();
        $this->paidOrder($user);
        Storage::disk('public')->put('avatars/a.jpg', 'x');
        $user->forceFill(['avatar' => 'avatars/a.jpg'])->save();
        SocialIdentity::create(['user_id' => $user->id, 'provider' => 'google', 'provider_user_id' => '110000000000000000009']);
        DB::table('carts')->insert(['user_id' => $user->id, 'created_at' => now()]);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x', 'created_at' => now()]);
        $user->createToken('phone');
        $voucher = Coupon::create([
            'code' => 'THANKS150', 'type' => 'fixed', 'value' => 150, 'minimum_order_amount' => 0, 'usage_limit' => 1, 'used_count' => 0,
            'start_date' => now()->subDay(), 'end_date' => now()->addYear(), 'status' => 'active',
        ]);
        $voucher->forceFill(['user_id' => $user->id])->save();

        app(AccountDeletionService::class)->delete($user);

        foreach (['addresses', 'carts', 'social_identities', 'personal_access_tokens', 'password_reset_tokens'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }

        $this->assertSame(0, DB::table('sessions')->where('id', 'other-device')->count());
        $this->assertSame('inactive', $voucher->fresh()->status);
        Storage::disk('public')->assertMissing('avatars/a.jpg');
    }

    public function test_a_customer_without_orders_is_deleted_and_their_voucher_does_not_become_public(): void
    {
        $user = $this->customer();
        $voucher = Coupon::create([
            'code' => 'JUSTASHA', 'type' => 'fixed', 'value' => 150, 'minimum_order_amount' => 0, 'usage_limit' => 1, 'used_count' => 0,
            'start_date' => now()->subDay(), 'end_date' => now()->addYear(), 'status' => 'active',
        ]);
        $voucher->forceFill(['user_id' => $user->id])->save();

        $this->deleteAccount($user)->assertRedirect('/');

        $this->assertNull(User::find($user->id));
        $this->assertSame('inactive', $voucher->fresh()->status);
    }

    public function test_the_database_itself_refuses_to_delete_a_customer_with_orders(): void
    {
        $user = $this->customer();
        $this->paidOrder($user);

        $this->expectException(QueryException::class);
        DB::table('users')->where('id', $user->id)->delete();
    }

    public function test_another_device_is_signed_out_and_the_old_login_no_longer_works(): void
    {
        $user = $this->customer();
        $this->paidOrder($user);
        app(AccountDeletionService::class)->delete($user);

        // The other device still holds a session naming this user.
        $this->actingAs($user->fresh(), 'web')->get('/user-dashboard')->assertRedirect(route('sign-in'));
        $this->assertGuest('web');

        $this->post('/login', ['email' => 'asha@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_the_same_email_can_register_again_without_seeing_the_old_orders(): void
    {
        $user = $this->customer();
        $order = $this->paidOrder($user);
        $this->deleteAccount($user);

        $again = $this->customer();

        $this->assertNotSame($user->id, $again->id);
        $this->actingAs($again, 'web')->get('/orders/'.$order->id)->assertNotFound();
        $this->get('/order-history')->assertOk()->assertDontSee($order->order_number);
    }

    public function test_admin_order_and_customer_pages_still_open(): void
    {
        $user = $this->customer();
        $order = $this->paidOrder($user);
        $this->deleteAccount($user);
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active'])->fresh();

        $this->actingAs($admin);
        $this->get(route('admin.sales.orders.show', $order))->assertOk()->assertSee('Deleted customer');
        $this->get(route('admin.customers.show', $user->id))->assertOk();
        $this->delete(route('admin.customers.destroy', $user->id))->assertSessionHas('error');
        $this->assertSame(1, Order::count());
    }

    public function test_an_administrator_cannot_be_deleted_this_way(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active'])->fresh();

        $this->deleteAccount($admin)->assertSessionHas('error');
        $this->actingAs($admin)->delete('/admin/customers/'.$admin->id)->assertNotFound();

        $this->assertNotNull($admin->fresh());
    }

    public function test_deleting_the_shop_account_leaves_an_admin_sign_in_in_the_same_browser(): void
    {
        $admin = User::factory()->create(['role' => 'superadmin', 'status' => 'active'])->fresh();
        $this->actingAsAdmin($admin);

        $this->deleteAccount($this->customer())->assertRedirect('/');

        $this->assertGuest('web');
        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_retention_command_needs_a_configured_period_and_touches_only_old_orders_of_deleted_accounts(): void
    {
        $deleted = $this->customer();
        $old = $this->paidOrder($deleted);
        $recent = Order::create(['user_id' => $deleted->id, 'order_number' => 'ORD-NEW', 'subtotal' => 1, 'grand_total' => 1, 'payment_method' => 'cod',
            'payment_status' => 'pending', 'order_status' => 'pending', 'shipping_name' => 'Asha Rao']);
        $this->deleteAccount($deleted);
        $active = $this->paidOrder($this->customer());
        DB::table('orders')->whereIn('id', [$old->id, $active->id])->update(['created_at' => now()->subMonths(30)]);

        $this->artisan('orders:purge-personal-data', ['--force' => true])->expectsOutputToContain('No retention period is configured')->assertSuccessful();
        $this->assertSame('Asha Rao', $old->fresh()->shipping_name);

        config(['privacy.order_personal_data_retention_months' => '24']);
        $this->artisan('orders:purge-personal-data')->expectsOutputToContain('1 order(s)')->assertSuccessful();
        $this->assertSame('Asha Rao', $old->fresh()->shipping_name);

        $this->artisan('orders:purge-personal-data', ['--force' => true])->assertSuccessful();
        $order = $old->fresh();
        $this->assertSame(['Removed', null, 'Removed', null, 'Delhi', '110001'],
            [$order->shipping_name, $order->shipping_phone, $order->shipping_address_line_1, $order->notes, $order->shipping_state, $order->shipping_pincode]);
        $this->assertEquals(400, $order->grand_total);
        $this->assertSame('paid', $order->payment->status);
        $this->assertSame('Asha Rao', $recent->fresh()->shipping_name);
        $this->assertSame('Asha Rao', $active->fresh()->shipping_name);
    }
}
