<?php

namespace App\Support;

use App\Models\ContactMessage;
use App\Models\OrderCancellation;
use App\Models\Payment;
use App\Models\ProductReview;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Services\Admin\DashboardMetrics;
use App\Services\Orders\UnpaidOrders;
use App\Services\Storefront\StorefrontSettings;

/** Real work waiting for an admin, counted from the database. Shown in the top bar's bell menu. */
class AdminAlerts
{
    /** @return list<array{icon: string, text: string, url: string}> */
    public static function all(): array
    {
        $proofs = Payment::whereIn('payment_method', ['manual_upi', 'bank_transfer'])->where('status', 'pending')->count();
        $unconfirmed = Shipment::where('status', Shipment::CREATION_UNCONFIRMED)->count();
        $returns = ReturnRequest::where('status', 'requested')->count();
        $reviews = ProductReview::where('status', 'pending')->count();
        $messages = ContactMessage::where('status', 'unread')->count();
        $out = DashboardMetrics::outOfStock()->count();

        return collect([
            [$unconfirmed, 'ph-warning', 'shipment to check in NimbusPost', 'shipments to check in NimbusPost', route('admin.sales.orders.index', ['shipping_status' => Shipment::CREATION_UNCONFIRMED])],
            [$proofs, 'ph-bank', 'payment to verify', 'payments to verify', route('admin.sales.payments.index', ['status' => 'pending'])],
            [UnpaidOrders::waiting()->whereNotNull('payment_review')->count(), 'ph-warning', 'online payment to check', 'online payments to check', route('admin.sales.unpaid.index', ['show' => 'review'])],
            [OrderCancellation::whereIn('status', ['requested', 'processing'])->count(), 'ph-x-circle', 'cancellation to decide', 'cancellations to decide', route('admin.sales.cancellations.index')],
            [Refund::where('status', Refund::PENDING)->count(), 'ph-hand-coins', 'refund to approve', 'refunds to approve', route('admin.sales.refunds.index', ['status' => Refund::PENDING])],
            [Refund::where('status', Refund::PROCESSING)->where('outcome_unknown', true)->count(), 'ph-warning', 'refund to check with Razorpay', 'refunds to check with Razorpay', route('admin.sales.refunds.index', ['status' => Refund::PROCESSING])],
            [$returns, 'ph-arrow-counter-clockwise', 'return request', 'return requests', route('admin.sales.returns.index', ['status' => 'requested'])],
            [$reviews, 'ph-star', 'review to approve', 'reviews to approve', route('admin.catalog.reviews.index', ['status' => 'pending'])],
            [$messages, 'ph-envelope-simple', 'unread message', 'unread messages', route('admin.cms.contact-messages.index', ['status' => 'unread'])],
            // Orders are still charged (StorefrontSettings defaults), but nobody has confirmed the amounts.
            [(int) app(StorefrontSettings::class)->shippingNeedsSaving(), 'ph-truck', 'shipping setting to confirm: built-in amounts are used until you save', '', route('admin.settings.storefront.index')],
            [$out, 'ph-package', 'variant out of stock', 'variants out of stock', route('admin.inventory.out-of-stock.index')],
        ])->filter(fn (array $row) => $row[0] > 0 && AdminAccess::allowsUrl($row[4]))->map(fn (array $row) => [
            'icon' => $row[1],
            'text' => $row[0].' '.($row[0] === 1 ? $row[2] : $row[3]),
            'url' => $row[4],
        ])->values()->all();
    }
}
