<?php

namespace App\Observers;

use App\Models;
use App\Services\Admin\ActivityLogger;
use App\Support\AdminAccess;
use Illuminate\Database\Eloquent\Model;

/** Logs every record an admin adds, changes or deletes through the panel. Storefront and scheduled writes are not logged here. */
class AdminActivityObserver
{
    /** model => module shown in the log */
    public const MODELS = [
        Models\Product::class => 'products',
        Models\ProductSpecification::class => 'products',
        Models\ProductRelation::class => 'products',
        Models\ProductMarketplacePrice::class => 'products',
        Models\ProductVariant::class => 'variants',
        Models\ProductVariantImage::class => 'variants',
        Models\Category::class => 'categories',
        Models\Tag::class => 'tags',
        Models\ProductReview::class => 'reviews',
        Models\TaxRate::class => 'tax_rates',
        Models\Order::class => 'orders',
        Models\Payment::class => 'payments',
        Models\Shipment::class => 'shipments',
        Models\ReturnRequest::class => 'returns',
        Models\ReturnItem::class => 'returns',
        Models\OrderCancellation::class => 'cancellations',
        Models\Refund::class => 'refunds',
        Models\StockMovement::class => 'inventory',
        Models\Coupon::class => 'coupons',
        Models\User::class => 'customers',
        Models\Address::class => 'customers',
        Models\Wishlist::class => 'customers',
        Models\ShippingZone::class => 'shipping',
        Models\ShippingRate::class => 'shipping',
        Models\ShippingMethod::class => 'shipping',
        Models\HomeBanner::class => 'website',
        Models\Reel::class => 'website',
        Models\Testimonial::class => 'website',
        Models\Page::class => 'content',
        Models\Blog::class => 'content',
        Models\ContentVersion::class => 'content',
        Models\BlogCategory::class => 'content',
        Models\BlogTag::class => 'content',
        Models\Faq::class => 'content',
        Models\TeamMember::class => 'content',
        Models\ContactMessage::class => 'messages',
        Models\Setting::class => 'settings',
        Models\PaymentGatewaySetting::class => 'payment_settings',
        Models\AuthProviderSetting::class => 'integrations',
    ];

    public function created(Model $model): void
    {
        $this->write($model, 'created', [], $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $changes = array_diff_key($model->getChanges(), ['updated_at' => 1]);

        if ($changes !== []) {
            $this->write($model, 'updated', array_intersect_key($model->getRawOriginal(), $changes), $changes);
        }
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', $model->getRawOriginal(), []);
    }

    private function write(Model $model, string $action, array $old, array $new): void
    {
        $user = AdminAccess::user();

        if (! $user || ! request()->routeIs('admin.*')) {
            return;
        }

        // Signing in rewrites remember_token and the like; that is not a change anyone made.
        if ($model instanceof Models\User && array_diff(array_keys($new + $old), ['remember_token', 'updated_at']) === []) {
            return;
        }

        $module = $model instanceof Models\User && $model->isStaff() ? 'staff' : self::MODELS[$model::class];

        // A setting row is {key, value}: judge the value by its key, so secrets saved as settings stay hidden.
        if ($model instanceof Models\Setting) {
            $key = (string) $model->key;
            $old = array_key_exists('value', $old) ? [$key => $old['value']] : [];
            $new = array_key_exists('value', $new) ? [$key => $new['value']] : [];
        }

        app(ActivityLogger::class)->record($module, $action, $model, null, $old, $new);
    }
}
