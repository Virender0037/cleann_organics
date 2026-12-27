<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The ten starting roles. Super Admin is not a row in `roles`: it is users.role = superadmin, holds every permission
 * and cannot be edited or limited. The other nine are ordinary editable roles, created once and never overwritten.
 */
final class AdminRoles
{
    public const SUPER_ADMIN = 'Super Admin';

    /** @return array<string, array{0: string, 1: list<string>}> name => [what it is for, permissions ("module.*" = all)] */
    public static function defaults(): array
    {
        return [
            'Administrator' => ['Runs the shop day to day. No staff, role, credential or activity-log-export access.', [
                'dashboard.*', 'products.*', 'variants.*', 'categories.*', 'tags.*', 'reviews.*', 'tax_rates.*', 'inventory.*',
                'orders.*', 'shipments.*', 'payments.view', 'cancellations.*', 'returns.view', 'returns.create', 'returns.update', 'returns.approve', 'returns.export', 'refunds.view', 'refunds.create', 'coupons.*', 'customers.view', 'customers.update',
                'shipping.*', 'website.*', 'content.*', 'messages.*', 'reports.*', 'financial_reports.view',
                'site_settings.*', 'email_settings.view', 'payment_settings.view', 'integrations.view', 'staff.view', 'roles.view', 'activity_logs.view',
            ]],
            'Order Manager' => ['Processes orders, cancellations and returns.', [
                'dashboard.view', 'orders.*', 'shipments.*', 'payments.view', 'cancellations.*', 'returns.view', 'returns.create', 'returns.update', 'returns.approve', 'returns.export', 'refunds.view', 'refunds.create', 'customers.view', 'inventory.view', 'reports.view',
            ]],
            'Product Manager' => ['Maintains the catalogue and prices.', [
                'dashboard.view', 'products.*', 'variants.*', 'categories.*', 'tags.*', 'reviews.*', 'tax_rates.view', 'inventory.view', 'reports.view',
            ]],
            'Inventory Manager' => ['Keeps stock correct and inspects returned items.', [
                'dashboard.view', 'inventory.*', 'products.view', 'variants.view', 'orders.view', 'returns.view', 'returns.update', 'reports.*',
            ]],
            'Finance Manager' => ['Verifies payments, approves and pays refunds, reads financial reports.', [
                'dashboard.view', 'orders.view', 'orders.export', 'payments.*', 'cancellations.view', 'returns.view', 'refunds.*', 'customers.view', 'coupons.view', 'tax_rates.view',
                'reports.*', 'financial_reports.*', 'payment_settings.view',
            ]],
            'Shipping Manager' => ['Books and tracks couriers.', [
                'dashboard.view', 'orders.view', 'orders.update', 'shipments.*', 'shipping.*', 'returns.view', 'reports.view', 'integrations.view',
            ]],
            'Customer Support' => ['Answers customers and opens cancellation and return requests for them. Decides none.', [
                'orders.view', 'payments.view', 'cancellations.view', 'cancellations.create', 'returns.view', 'returns.create', 'refunds.view', 'customers.view', 'products.view', 'inventory.view', 'messages.*', 'reviews.view',
            ]],
            'Marketing Manager' => ['Offers, homepage and content.', [
                'dashboard.view', 'products.view', 'categories.view', 'coupons.*', 'website.*', 'content.*', 'reviews.view', 'reviews.update', 'reports.view',
                'site_settings.view',
            ]],
            'Read-only Analyst' => ['Reads figures and reports. Changes and exports nothing.', [
                'dashboard.view', 'products.view', 'variants.view', 'categories.view', 'inventory.view', 'orders.view', 'reports.view', 'financial_reports.view',
            ]],
        ];
    }

    /** @return list<string> */
    public static function expand(array $patterns): array
    {
        return array_values(array_filter(AdminAccess::permissions(), function (string $permission) use ($patterns) {
            return in_array($permission, $patterns, true) || in_array(strtok($permission, '.').'.*', $patterns, true);
        }));
    }

    /**
     * Adds missing permission rows and, on first use, the starting roles. Safe to run again: a role that exists keeps
     * exactly the permissions the shop gave it, apart from permissions that are new in this release and that its
     * starting definition includes.
     */
    public static function sync(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $existing = Permission::where('guard_name', AdminAccess::GUARD)->pluck('name')->all();
        $new = array_values(array_diff(AdminAccess::permissions(), $existing));

        foreach ($new as $name) {
            Permission::create(['name' => $name, 'guard_name' => AdminAccess::GUARD]);
        }

        foreach (self::defaults() as $name => [, $patterns]) {
            $role = Role::where('name', $name)->where('guard_name', AdminAccess::GUARD)->first();
            $created = $role === null;
            $role ??= Role::create(['name' => $name, 'guard_name' => AdminAccess::GUARD]);
            $grant = $created ? self::expand($patterns) : array_values(array_intersect(self::expand($patterns), $new));

            if ($grant !== [] && ($created || $existing !== [])) {
                $role->givePermissionTo($grant);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
