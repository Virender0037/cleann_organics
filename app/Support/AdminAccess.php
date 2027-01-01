<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/**
 * Who may do what in the admin panel, in one place. Permissions are "<module>.<action>" rows of the Spatie tables on
 * the `admin` guard; Super Admins (users.role = superadmin) hold all of them without rows. permissionFor() maps every
 * admin route to one permission. A route that is not mapped is refused for everyone, so a new screen cannot go live
 * without deciding who may use it (AdminAccessTest checks that every route is mapped).
 */
final class AdminAccess
{
    public const GUARD = 'admin';

    /** For routes every signed-in staff member may use: own profile, landing page, search (its results are filtered). */
    public const ANY_STAFF = '*';

    private const CRUD = ['view', 'create', 'update', 'delete'];

    private const FULL = ['view', 'create', 'update', 'delete', 'import', 'export'];

    /** module => [label, actions] */
    public const MODULES = [
        'dashboard' => ['Dashboard figures', ['view']],
        'products' => ['Products', self::FULL],
        'variants' => ['Product variants and prices', self::FULL],
        'categories' => ['Categories', self::FULL],
        'tags' => ['Product tags', self::FULL],
        'reviews' => ['Product reviews', ['view', 'update', 'delete', 'export']],
        'tax_rates' => ['Tax rates', self::CRUD],
        'inventory' => ['Inventory', ['view', 'update', 'export']],
        'orders' => ['Orders', ['view', 'update', 'export']],
        'shipments' => ['Courier shipments', ['create', 'update', 'cancel']],
        'payments' => ['Payments', ['view', 'verify', 'collect', 'export']],
        'cancellations' => ['Cancellation requests', ['view', 'create', 'approve']],
        'returns' => ['Returns', ['view', 'create', 'update', 'approve', 'override', 'export']],
        'refunds' => ['Refunds', ['view', 'create', 'approve', 'process', 'export']],
        'coupons' => ['Coupons', self::FULL],
        'customers' => ['Customers', ['view', 'update', 'delete', 'export']],
        'shipping' => ['Shipping zones, rates and methods', self::FULL],
        'website' => ['Homepage, banners, reels, testimonials', self::CRUD],
        'content' => ['Pages, blog, FAQs, team', self::CRUD],
        'messages' => ['Contact messages', ['view', 'update', 'delete']],
        'reports' => ['Operational reports', ['view', 'export']],
        'financial_reports' => ['Financial reports and revenue figures', ['view', 'export']],
        'site_settings' => ['Store details, offers and SEO settings', ['view', 'manage']],
        'email_settings' => ['Email settings and notifications', ['view', 'manage']],
        'payment_settings' => ['Payment settings, Razorpay and order policies', ['view', 'manage']],
        'integrations' => ['Integrations (NimbusPost, Google Sign-In)', ['view', 'manage']],
        'staff' => ['Staff accounts', ['view', 'create', 'update', 'suspend']],
        'roles' => ['Roles and permissions', ['view', 'manage']],
        'activity_logs' => ['Activity logs', ['view', 'export']],
    ];

    /** Longest matching prefix wins; the action comes from the end of the route name. */
    private const PREFIXES = [
        'catalog.products' => 'products',
        'catalog.variants' => 'variants',
        'catalog.categories' => 'categories',
        'catalog.tags' => 'tags',
        'catalog.reviews' => 'reviews',
        'catalog.tax-rates' => 'tax_rates',
        'inventory' => 'inventory',
        'sales.orders' => 'orders',
        'sales.payments' => 'payments',
        'sales.returns' => 'returns',
        'sales.cancellations' => 'cancellations',
        'sales.refunds' => 'refunds',
        'sales.coupons' => 'coupons',
        'customers' => 'customers',
        'shipping' => 'shipping',
        'cms.banners' => 'website',
        'cms.reels' => 'website',
        'cms.testimonials' => 'website',
        'cms.pages' => 'content',
        'cms.blogs' => 'content',
        'cms.blog-categories' => 'content',
        'cms.blog-tags' => 'content',
        'cms.faqs' => 'content',
        'cms.team-members' => 'content',
        'cms.contact-messages' => 'messages',
        'reports' => 'reports',
        'reports.sales' => 'financial_reports',
        'reports.payments' => 'financial_reports',
        'reports.collections' => 'financial_reports',
        'reports.refunds' => 'financial_reports',
        'reports.cod-collections' => 'financial_reports',
        'reports.bank-transfers' => 'financial_reports',
        'reports.reconciliation' => 'financial_reports',
        'reports.customers' => 'financial_reports', // shows what each customer spent
    ];

    private const ACTIONS = [
        'index' => 'view', 'show' => 'view', 'print' => 'view', 'packing-slip' => 'view',
        'create' => 'create', 'store' => 'create',
        'edit' => 'update', 'update' => 'update', 'toggle' => 'update', 'status' => 'update', 'bulk' => 'update', 'update-status' => 'update',
        'destroy' => 'delete',
        'export' => 'export',
    ];

    /** Routes whose permission does not follow from their name. */
    private const EXACT = [
        'admin' => self::ANY_STAFF,
        'dashboard' => self::ANY_STAFF,
        'search' => self::ANY_STAFF,
        'profile.edit' => self::ANY_STAFF,
        'profile.update' => self::ANY_STAFF,
        'profile.password' => self::ANY_STAFF,
        'profile.theme' => self::ANY_STAFF,
        'profile.avatar.destroy' => self::ANY_STAFF,

        // Parts of a record the person is already editing.
        'catalog.categories.image.destroy' => 'categories.update',
        'catalog.variants.images.destroy' => 'variants.update',
        'catalog.variants.shipping.index' => 'variants.view',
        'catalog.variants.shipping.update' => 'variants.update',
        'catalog.variants.shipping.export' => 'variants.export',
        'catalog.variants.shipping.import' => 'variants.update',
        'catalog.products.marketplace-prices.store' => 'products.update',
        'catalog.products.marketplace-prices.destroy' => 'products.update',
        'cms.review.index' => 'content.view',
        'cms.review.brand' => 'content.update',
        'cms.pages.preview' => 'content.view',
        'cms.pages.versions.restore' => 'content.update',
        'cms.pages.draft.discard' => 'content.update',
        'cms.blogs.preview' => 'content.view',
        'cms.blogs.versions.restore' => 'content.update',
        'cms.blogs.draft.discard' => 'content.update',
        'catalog.products.preview' => 'products.view',
        'catalog.products.relations.index' => 'products.view',
        'catalog.products.relations.store' => 'products.update',
        'catalog.products.relations.update' => 'products.update',
        'catalog.products.relations.destroy' => 'products.update',
        'customers.addresses.index' => 'customers.view',
        'customers.addresses.create' => 'customers.update',
        'customers.addresses.store' => 'customers.update',
        'customers.addresses.destroy' => 'customers.update',
        'customers.wishlists.destroy' => 'customers.update',

        'sales.orders.shipments.store' => 'shipments.create',
        'sales.orders.shipments.refresh' => 'shipments.update',
        'sales.orders.shipments.cancel' => 'shipments.cancel',
        'sales.orders.shipments.release' => 'shipments.cancel',
        'sales.returns.status' => 'returns.approve',
        'sales.returns.review' => 'returns.update',
        'sales.returns.logistics' => 'returns.update',
        'sales.returns.inspect' => 'returns.update',
        'sales.returns.close' => 'returns.update',
        'sales.returns.refund' => 'refunds.create',
        'sales.returns.evidence' => 'returns.view',
        'sales.cancellations.approve' => 'cancellations.approve',
        'sales.cancellations.reject' => 'cancellations.approve',
        'sales.cancellations.recover' => 'cancellations.approve',
        'sales.unpaid.index' => 'payments.view',
        'sales.unpaid.check' => 'cancellations.approve',
        'sales.unpaid.release' => 'cancellations.approve',
        'sales.refunds.approve' => 'refunds.approve',
        'sales.refunds.reject' => 'refunds.approve',
        'sales.refunds.send' => 'refunds.process',
        'sales.refunds.payout' => 'refunds.process',
        'sales.refunds.check' => 'refunds.process',
        'inventory.movements.adjust' => 'inventory.update',
        'settings.order-policies.index' => 'payment_settings.view',
        'settings.order-policies.update' => 'payment_settings.manage',
        'sales.payments.verify' => 'payments.verify',
        'sales.payments.reject' => 'payments.verify',
        'sales.payments.collect' => 'payments.collect',
        'sales.payments.proof' => 'payments.view',

        'settings.general.index' => 'site_settings.view',
        'settings.general.update' => 'site_settings.manage',
        'settings.seo.index' => 'site_settings.view',
        'settings.seo.update' => 'site_settings.manage',
        'settings.storefront.index' => 'site_settings.view',
        'settings.storefront.update' => 'site_settings.manage',
        'settings.email.index' => 'email_settings.view',
        'settings.email.update' => 'email_settings.manage',
        'settings.email.switch' => 'email_settings.manage',
        'settings.email.check' => 'email_settings.manage',
        'settings.email.test' => 'email_settings.manage',
        'settings.email.notifications.index' => 'email_settings.view',
        'settings.email.notifications.edit' => 'email_settings.view',
        'settings.email.notifications.preview' => 'email_settings.manage',
        'settings.email.notifications.update' => 'email_settings.manage',
        'settings.email.notifications.switch' => 'email_settings.manage',
        'settings.email.notifications.reset' => 'email_settings.manage',
        'settings.email.notifications.recipients' => 'email_settings.manage',
        'settings.email.notifications.test' => 'email_settings.manage',
        'settings.email.deliveries.index' => 'email_settings.view',
        'settings.email.deliveries.retry' => 'email_settings.manage',
        'settings.nimbuspost.index' => 'integrations.view',
        'settings.nimbuspost.update' => 'integrations.manage',
        'settings.nimbuspost.switch' => 'integrations.manage',
        'settings.nimbuspost.check' => 'integrations.manage',
        'settings.nimbuspost.serviceability' => 'integrations.manage',
        'settings.payment.index' => 'payment_settings.view',
        'settings.payment.update' => 'payment_settings.manage',
        'settings.payment-gateway.razorpay' => 'payment_settings.view',
        'settings.payment-gateway.razorpay.update' => 'payment_settings.manage',
        'settings.payment-gateway.razorpay.enable' => 'payment_settings.manage',
        'settings.payment-gateway.razorpay.disable' => 'payment_settings.manage',
        'settings.payment-gateway.razorpay.mode' => 'payment_settings.manage',
        'settings.payment-gateway.razorpay.test' => 'payment_settings.manage',
        'settings.integrations.index' => 'integrations.view',
        'settings.integrations.nimbuspost.check' => 'integrations.manage',
        'settings.authentication.google' => 'integrations.view',
        'settings.authentication.google.update' => 'integrations.manage',
        'settings.authentication.google.enable' => 'integrations.manage',
        'settings.authentication.google.disable' => 'integrations.manage',
        'settings.authentication.google.registration' => 'integrations.manage',
        'settings.authentication.google.access' => 'integrations.manage',
        'settings.authentication.google.verify' => 'integrations.manage',

        'administration.users.index' => 'staff.view',
        'administration.users.show' => 'staff.view',
        'administration.users.create' => 'staff.create',
        'administration.users.store' => 'staff.create',
        'administration.users.edit' => 'staff.update',
        'administration.users.update' => 'staff.update',
        'administration.users.password' => 'staff.update',
        'administration.users.suspend' => 'staff.suspend',
        'administration.users.activate' => 'staff.suspend',
        'administration.roles.index' => 'roles.view',
        'administration.permissions.index' => 'roles.view',
        'administration.roles.create' => 'roles.manage',
        'administration.roles.store' => 'roles.manage',
        'administration.roles.edit' => 'roles.manage',
        'administration.roles.update' => 'roles.manage',
        'administration.roles.destroy' => 'roles.manage',
        'administration.activity-logs.index' => 'activity_logs.view',
        'administration.activity-logs.show' => 'activity_logs.view',
        'administration.activity-logs.export' => 'activity_logs.export',
    ];

    /** @return list<string> */
    public static function permissions(): array
    {
        $all = [];

        foreach (self::MODULES as $module => [, $actions]) {
            foreach ($actions as $action) {
                $all[] = $module.'.'.$action;
            }
        }

        return $all;
    }

    /** The permission a route needs, ANY_STAFF, or null when nobody decided (= refused). */
    public static function permissionFor(?string $route): ?string
    {
        if ($route === null || ! str_starts_with($route, 'admin.')) {
            return null;
        }

        $name = substr($route, 6);

        if (isset(self::EXACT[$name])) {
            return self::EXACT[$name];
        }

        $module = null;
        $length = -1;

        foreach (self::PREFIXES as $prefix => $candidate) {
            if (str_starts_with($name, $prefix.'.') && strlen($prefix) > $length) {
                [$module, $length] = [$candidate, strlen($prefix)];
            }
        }

        if ($module === null) {
            return null;
        }

        $rest = substr($name, $length + 1);
        $action = str_contains('.'.$rest.'.', '.import.') ? 'import' : (self::ACTIONS[substr($rest, (int) strrpos('.'.$rest, '.'))] ?? null);
        $permission = $module.'.'.$action;

        return $action !== null && in_array($action, self::MODULES[$module][1], true) ? $permission : null;
    }

    public static function user(): ?User
    {
        $user = Auth::guard(self::GUARD)->user();

        return $user instanceof User ? $user : null;
    }

    public static function allows(string $permission, ?User $user = null): bool
    {
        $user ??= self::user();

        return $user !== null && $user->canAdmin($permission);
    }

    public static function allowsRoute(string $route, ?User $user = null): bool
    {
        $user ??= self::user();
        $permission = self::permissionFor($route);

        return $user !== null && $user->isStaff() && $permission !== null
            && ($permission === self::ANY_STAFF || $user->canAdmin($permission));
    }

    /** For links built from a URL (dashboard cards, breadcrumbs): false only for an admin page this person cannot open. */
    public static function allowsUrl(?string $url, string $method = 'GET'): bool
    {
        if ($url === null || $url === '') {
            return false;
        }

        static $names = [];
        $path = strtok($url, '?#');
        $key = $method.' '.$path;
        $names[$key] ??= rescue(fn () => Route::getRoutes()->match(request()->create($path, $method))->getName(), null, false) ?? '';

        return ! str_starts_with($names[$key], 'admin.') || self::allowsRoute($names[$key]);
    }

    public static function label(string $permission): string
    {
        [$module, $action] = explode('.', $permission, 2) + [1 => ''];

        return (self::MODULES[$module][0] ?? $module).': '.$action;
    }
}
