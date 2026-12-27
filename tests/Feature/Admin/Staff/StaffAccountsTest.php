<?php

namespace Tests\Feature\Admin\Staff;

use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Setting;
use App\Models\User;
use App\Services\Admin\ActivityLogger;
use App\Services\Admin\Staff\StaffAccounts;
use App\Support\AdminAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function super(): User
    {
        return User::factory()->create(['role' => 'superadmin']);
    }

    private function role(string $name): Role
    {
        return Role::findByName($name, AdminAccess::GUARD);
    }

    private function staff(string $role): User
    {
        return tap(User::factory()->create(['role' => 'staff']), fn (User $user) => $user->assignRole($this->role($role)));
    }

    /** Staff management without being a Super Admin. */
    private function staffManager(): User
    {
        $role = Role::create(['name' => 'Office', 'guard_name' => 'admin']);
        $role->givePermissionTo(['staff.view', 'staff.create', 'staff.update', 'staff.suspend', 'roles.view', 'roles.manage', 'orders.view']);

        return $this->staff('Office');
    }

    private function payload(array $with = []): array
    {
        return $with + ['name' => 'Asha', 'email' => 'asha@example.com', 'phone' => '', 'role' => (string) $this->role('Order Manager')->id,
            'password' => 'A-long-pass-9', 'password_confirmation' => 'A-long-pass-9', 'current_password' => 'password'];
    }

    public function test_a_super_admin_creates_staff_who_can_sign_in_and_do_only_their_job(): void
    {
        $this->actingAs($this->super())->post(route('admin.administration.users.store'), $this->payload())->assertSessionHasNoErrors();
        $asha = User::where('email', 'asha@example.com')->firstOrFail();
        $this->assertSame('staff', $asha->role);
        $this->assertTrue(Hash::check('A-long-pass-9', $asha->password));

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post(route('admin.login.store'), ['email' => 'asha@example.com', 'password' => 'A-long-pass-9'])->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.sales.orders.index'))->assertOk();
        $this->get(route('admin.administration.users.index'))->assertForbidden();
    }

    public function test_the_own_password_is_required_and_nothing_is_saved_without_it(): void
    {
        $super = $this->super();

        foreach (['', 'wrong'] as $password) {
            $this->actingAs($super)->post(route('admin.administration.users.store'), $this->payload(['current_password' => $password]))->assertSessionHasErrors('current_password');
        }

        $this->assertDatabaseMissing('users', ['email' => 'asha@example.com']);
    }

    public function test_a_customer_address_cannot_be_turned_into_staff(): void
    {
        $customer = User::factory()->create(['email' => 'asha@example.com']);
        $this->actingAs($this->super())->post(route('admin.administration.users.store'), $this->payload())->assertSessionHasErrors('email');
        $this->assertSame('customer', $customer->fresh()->role);
        $this->actingAs($this->super())->get(route('admin.administration.users.show', $customer))->assertNotFound();
        $this->actingAs($this->super())->post(route('admin.administration.users.suspend', $customer), ['current_password' => 'password'])->assertNotFound();
    }

    public function test_nobody_hands_out_access_they_do_not_have(): void
    {
        $manager = $this->staffManager();

        foreach (['superadmin', (string) $this->role('Finance Manager')->id, '99999', 'staff'] as $role) {
            $this->actingAs($manager)->post(route('admin.administration.users.store'), $this->payload(['role' => $role]))->assertSessionHasErrors('role');
        }

        $this->assertDatabaseMissing('users', ['email' => 'asha@example.com']);

        // Nor by making a role with more access, or by widening their own.
        $role = ['name' => 'Sneaky', 'permissions' => ['payments.verify'], 'current_password' => 'password'];
        $this->actingAs($manager)->post(route('admin.administration.roles.store'), $role)->assertSessionHasErrors('permissions');
        $this->actingAs($manager)->put(route('admin.administration.roles.update', $manager->roles->first()), ['name' => 'Office', 'permissions' => ['orders.view'], 'current_password' => 'password'])->assertForbidden();
        $this->actingAs($manager)->put(route('admin.administration.roles.update', $this->role('Administrator')), ['name' => 'Administrator', 'permissions' => [], 'current_password' => 'password'])->assertForbidden();
        $this->assertDatabaseMissing('roles', ['name' => 'Sneaky']);
    }

    public function test_accounts_with_more_access_are_out_of_reach(): void
    {
        $manager = $this->staffManager();
        $super = $this->super();
        $finance = $this->staff('Finance Manager');

        foreach ([$super, $finance] as $target) {
            $this->actingAs($manager)->post(route('admin.administration.users.suspend', $target), ['current_password' => 'password'])->assertSessionHasErrors('staff');
            $this->actingAs($manager)->put(route('admin.administration.users.password', $target), ['password' => 'Another-pass-1', 'password_confirmation' => 'Another-pass-1', 'current_password' => 'password'])->assertSessionHasErrors('staff');
            $this->actingAs($manager)->get(route('admin.administration.users.edit', $target))->assertForbidden();
            $this->assertSame('active', $target->fresh()->status);
            $this->assertTrue(Hash::check('password', $target->fresh()->password));
        }
    }

    public function test_the_last_active_super_admin_stays(): void
    {
        $service = app(StaffAccounts::class);
        [$a, $b] = [$this->super(), $this->super()];

        $service->suspend($a, $b);
        $this->assertSame('inactive', $b->fresh()->status);

        // $b is suspended, so it can no longer act, and $a cannot act on itself.
        foreach ([[$b, $a], [$a, $a]] as [$actor, $target]) {
            try {
                $service->suspend($actor->fresh(), $target);
                $this->fail('The last Super Admin was suspended.');
            } catch (ValidationException) {
                $this->assertSame('active', $a->fresh()->status);
            }
        }

        $service->activate($a, $b);
        $service->update($a, $b, ['name' => 'B', 'email' => $b->email, 'role' => (string) $this->role('Order Manager')->id]);
        $this->assertSame('staff', $b->fresh()->role);
        $this->assertSame(1, User::where('role', 'superadmin')->count());
    }

    public function test_a_role_in_use_cannot_be_deleted_and_an_edit_applies_at_once(): void
    {
        $super = $this->super();
        $staff = $this->staff('Shipping Manager');
        $role = $this->role('Shipping Manager');

        $this->actingAs($super)->delete(route('admin.administration.roles.destroy', $role), ['current_password' => 'password'])->assertSessionHas('error');
        $this->actingAs($super)->put(route('admin.administration.roles.update', $role), ['name' => 'Shipping Manager', 'permissions' => ['shipping.view'], 'current_password' => 'password'])->assertSessionHasNoErrors();

        $this->assertFalse($staff->fresh()->canAdmin('orders.view'));
        $this->assertTrue($staff->fresh()->canAdmin('shipping.view'));
        $log = ActivityLog::where('module', 'roles')->where('action', 'updated')->firstOrFail();
        $this->assertContains('orders.view', $log->old_values['removed']);
    }

    // ------------------------------------------------------------ Activity log

    public function test_a_change_is_logged_with_before_and_after(): void
    {
        $super = $this->super();
        $coupon = Coupon::create(['code' => 'TEN', 'type' => 'percentage', 'value' => 10, 'status' => 'active', 'start_date' => '2026-01-01', 'end_date' => '2027-01-01']);
        $this->assertDatabaseCount('activity_logs', 0); // not an admin request

        $this->actingAs($super)->put(route('admin.sales.coupons.update', $coupon), ['code' => 'TEN', 'type' => 'percentage', 'value' => 15, 'status' => 'active', 'start_date' => '2026-01-01', 'end_date' => '2027-01-01'])->assertSessionHasNoErrors();

        $log = ActivityLog::where('subject_type', 'Coupon')->firstOrFail();
        $this->assertSame(['coupons', 'updated', 'TEN', $super->id, 'Super Admin'], [$log->module, $log->action, $log->subject_label, $log->user_id, $log->actor_role]);
        $this->assertEquals(10, $log->old_values['value']);
        $this->assertEquals(15, $log->new_values['value']);
        $this->assertNotEmpty($log->correlation_id);
    }

    public function test_secrets_and_customer_details_never_reach_the_log(): void
    {
        $super = $this->super();
        $customer = User::factory()->create(['email' => 'private@example.com', 'phone' => '9876543210']);

        $this->actingAs($super)->put(route('admin.customers.update', $customer), ['name' => $customer->name, 'email' => 'newprivate@example.com', 'phone' => '9123456780', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->actingAs($super)->post(route('admin.administration.users.store'), $this->payload());

        $this->actingAs($super);
        app(ActivityLogger::class)->record('settings', 'updated', new Setting(['key' => 'k']), old: [], new: [
            'smtp_password' => 'hunter2-secret', 'razorpay_key_id' => 'rzp_live_1', 'nested' => ['api_token' => 'tok-123'], 'email' => 'x@y.example', 'site_name' => 'Shop',
        ]);

        $all = json_encode(ActivityLog::all()->map->getAttributes());

        foreach (['private@example.com', '9876543210', '9123456780', 'A-long-pass-9', 'hunter2-secret', 'rzp_live_1', 'tok-123', 'x@y.example', '$2y$'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
        $this->assertStringContainsString('Shop', $all);
    }

    public function test_sign_ins_exports_and_refused_forms_are_logged(): void
    {
        $super = $this->super();
        $this->post(route('admin.login.store'), ['email' => $super->email, 'password' => 'nope']);
        $this->post(route('admin.login.store'), ['email' => $super->email, 'password' => 'password']);
        $this->assertSame(['failed', 'success'], ActivityLog::where('action', 'sign_in')->orderBy('id')->pluck('outcome')->all());

        $this->actingAs($super)->get(route('admin.sales.orders.export'))->assertOk();
        $this->assertDatabaseHas('activity_logs', ['module' => 'orders', 'action' => 'exported', 'outcome' => 'success']);

        $this->actingAs($super)->post(route('admin.sales.coupons.store'), [])->assertSessionHasErrors();
        $this->assertDatabaseHas('activity_logs', ['module' => 'coupons', 'action' => 'sales.coupons.store', 'outcome' => 'failed']);
    }

    public function test_log_rows_cannot_be_changed_and_the_screens_filter_and_export(): void
    {
        $super = $this->super();
        $log = ActivityLog::create(['module' => 'orders', 'action' => 'updated', 'actor_name' => '=HYPERLINK("x")', 'subject_label' => 'ORD-7', 'outcome' => 'success', 'created_at' => now()]);
        ActivityLog::create(['module' => 'products', 'action' => 'deleted', 'actor_name' => 'Ravi', 'subject_label' => 'Soap', 'outcome' => 'success', 'created_at' => now()]);

        $this->actingAs($super)->get(route('admin.administration.activity-logs.index', ['module' => 'orders']))->assertOk()->assertSee('ORD-7')->assertDontSee('Soap');
        $this->actingAs($super)->get(route('admin.administration.activity-logs.show', $log))->assertOk()->assertSee('ORD-7');
        $csv = $this->actingAs($super)->get(route('admin.administration.activity-logs.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);

        foreach ([fn () => $log->update(['action' => 'x']), fn () => $log->delete()] as $change) {
            try {
                $change();
                $this->fail('A log row was changed.');
            } catch (LogicException) {
                $this->assertSame('updated', $log->fresh()->action);
            }
        }
    }
}
