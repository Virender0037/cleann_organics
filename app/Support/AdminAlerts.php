<?php

namespace App\Support;

use App\Models\ContactMessage;
use App\Models\Payment;
use App\Models\ProductReview;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Services\Admin\DashboardMetrics;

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
            [$returns, 'ph-arrow-counter-clockwise', 'return request', 'return requests', route('admin.sales.returns.index', ['status' => 'requested'])],
            [$reviews, 'ph-star', 'review to approve', 'reviews to approve', route('admin.catalog.reviews.index', ['status' => 'pending'])],
            [$messages, 'ph-envelope-simple', 'unread message', 'unread messages', route('admin.cms.contact-messages.index', ['status' => 'unread'])],
            [$out, 'ph-package', 'variant out of stock', 'variants out of stock', route('admin.inventory.out-of-stock.index')],
        ])->filter(fn (array $row) => $row[0] > 0)->map(fn (array $row) => [
            'icon' => $row[1],
            'text' => $row[0].' '.($row[0] === 1 ? $row[2] : $row[3]),
            'url' => $row[4],
        ])->values()->all();
    }
}
