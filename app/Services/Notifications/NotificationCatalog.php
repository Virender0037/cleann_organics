<?php

namespace App\Services\Notifications;

/**
 * Every optional email the shop can send. All are off until an admin switches them on. Text here is the default; an
 * admin may reword it with the listed {placeholders} only. Password reset and email verification are not in this list:
 * they are not optional and no switch here affects them.
 */
final class NotificationCatalog
{
    public const CUSTOMER = 'customer';

    public const ADMIN = 'admin';

    /** placeholder => [what it means, example used in previews and tests] */
    public const VARIABLES = [
        'customer_name' => ['Customer name', 'Asha Verma'],
        'order_number' => ['Order number', 'ORD-1024'],
        'order_amount' => ['Order total', '₹549.00'],
        'payment_method' => ['Payment method', 'Cash on Delivery'],
        'product_name' => ['Product name', 'Bamboo Steel Bottle'],
        'sku' => ['Variant SKU', 'BSB-500'],
        'stock_quantity' => ['Units left', '3'],
        'courier' => ['Courier', 'Example Courier'],
        'tracking_reference' => ['Tracking (AWB) number', 'AWB000000000'],
        'return_number' => ['Return number', 'RET-1024'],
        'refund_number' => ['Refund number', 'RFD-1024'],
        'refund_amount' => ['Refund amount', '₹100.00'],
        'reason' => ['Reason or note', 'Ordered by mistake'],
        'result' => ['Result', '1 item accepted, 0 items not accepted'],
        'service' => ['Outside service', 'NimbusPost'],
        'order_url' => ['Link to the order', 'https://cleannorganics.com/order-history'],
        'support_email' => ['Support email', 'support@example.com'],
        'site_name' => ['Shop name', 'Cleann Organics'],
    ];

    /** Available in every message. */
    private const COMMON = ['site_name', 'support_email', 'order_url'];

    /** @return array<string, array{audience: string, label: string, subject: string, body: string, button: string, variables: list<string>}> */
    public static function all(): array
    {
        $order = ['customer_name', 'order_number', 'order_amount', 'payment_method'];
        $return = ['customer_name', 'order_number', 'return_number', 'reason'];
        $refund = ['customer_name', 'order_number', 'refund_number', 'refund_amount'];
        $c = fn (string $label, string $subject, string $body, array $vars, string $button = 'View your order') => ['audience' => self::CUSTOMER, 'label' => $label, 'subject' => $subject, 'body' => "Hello {customer_name},\n\n".$body, 'button' => $button, 'variables' => [...$vars, ...self::COMMON]];
        $a = fn (string $label, string $subject, string $body, array $vars, string $button = 'Open in admin') => ['audience' => self::ADMIN, 'label' => $label, 'subject' => $subject, 'body' => $body, 'button' => $button, 'variables' => [...$vars, ...self::COMMON]];

        return [
            'order_placed' => $c('Order received', 'We have received your order {order_number}', "Thank you for your order {order_number}. The total is {order_amount}, payment method: {payment_method}.\n\nWe will email you again when it ships.", $order),
            'payment_received' => $c('Payment received', 'Payment received for order {order_number}', 'We have received your payment of {order_amount} for order {order_number}.', $order),
            'order_shipped' => $c('Order shipped', 'Your order {order_number} has shipped', "Order {order_number} is on its way.\n\nCourier: {courier}\nTracking number: {tracking_reference}", [...$order, 'courier', 'tracking_reference']),
            'order_delivered' => $c('Order delivered', 'Your order {order_number} was delivered', "Order {order_number} is recorded as delivered. We hope you like it.\n\nIf something is wrong with it, reply to this email or write to {support_email}.", $order),

            'cancellation_requested' => $c('Cancellation request received', 'We have received your cancellation request for order {order_number}', 'We have received your request to cancel order {order_number} and will check it. Your order has not been cancelled yet; we will email you with the decision.', [...$order, 'reason']),
            'cancellation_approved' => $c('Cancellation approved', 'Your cancellation for order {order_number} is approved', 'Your cancellation request for order {order_number} has been approved. If you have already paid, we will email you separately about the refund.', [...$order, 'reason']),
            'cancellation_rejected' => $c('Cancellation not approved', 'Your cancellation request for order {order_number}', "We could not cancel order {order_number}.\n\nReason: {reason}", [...$order, 'reason']),

            'return_requested' => $c('Return request received', 'We have received your return request {return_number}', 'We have received return request {return_number} for order {order_number} and will check it. Please keep the items and their packaging until you hear from us.', $return),
            'return_approved' => $c('Return approved', 'Your return {return_number} is approved', 'Return {return_number} for order {order_number} has been approved. We will let you know how the items will be collected or sent back.', $return),
            'return_rejected' => $c('Return not approved', 'Your return request {return_number}', "We could not accept return {return_number} for order {order_number}.\n\nReason: {reason}", $return),
            'return_pickup' => $c('Return pickup update', 'Update on the pickup of return {return_number}', "There is an update on return {return_number}.\n\nCourier: {courier}\nReference: {tracking_reference}", [...$return, 'courier', 'tracking_reference']),
            'return_received' => $c('Returned items received', 'We have received your return {return_number}', 'The items of return {return_number} have reached us. We will inspect them next.', $return),
            'return_inspected' => $c('Return inspection result', 'Your return {return_number} was inspected', "We have inspected return {return_number}.\n\nResult: {result}", [...$return, 'result']),

            'refund_requested' => $c('Refund being reviewed', 'A refund for order {order_number} is being reviewed', 'A refund of {refund_amount} for order {order_number} has been requested and is waiting for approval. Refund number: {refund_number}.', $refund),
            'refund_initiated' => $c('Refund started', 'Your refund for order {order_number} has started', 'We have started the refund of {refund_amount} for order {order_number}. We will email you when it is processed. Refund number: {refund_number}.', $refund),
            'refund_processed' => $c('Refund processed', 'Your refund for order {order_number} is processed', 'The refund of {refund_amount} for order {order_number} has been processed. Your bank decides when it appears in your account. Refund number: {refund_number}.', $refund),
            'refund_failed' => $c('Refund not completed', 'Your refund for order {order_number} needs our attention', 'The refund of {refund_amount} for order {order_number} could not be completed. You do not need to do anything: we are looking into it. Refund number: {refund_number}.', $refund),

            'admin_new_order' => $a('New order', 'New order {order_number}', 'Order {order_number} was placed. Total {order_amount}, payment method: {payment_method}.', ['order_number', 'order_amount', 'payment_method']),
            'admin_cancellation_requested' => $a('New cancellation request', 'Cancellation requested for order {order_number}', "A cancellation of order {order_number} is waiting for a decision.\n\nReason: {reason}", ['order_number', 'reason']),
            'admin_return_requested' => $a('New return request', 'New return request {return_number}', "Return {return_number} for order {order_number} is waiting for a decision.\n\nReason: {reason}", ['order_number', 'return_number', 'reason']),
            'admin_return_inspection' => $a('Return ready for inspection', 'Return {return_number} is ready for inspection', 'The items of return {return_number} (order {order_number}) have been received and need an inspection.', ['order_number', 'return_number']),
            'admin_refund_approval' => $a('Refund needs approval', 'Refund {refund_number} needs approval', 'A refund of {refund_amount} for order {order_number} is waiting for approval.', ['order_number', 'refund_number', 'refund_amount']),
            'admin_refund_failed' => $a('Refund failed', 'Refund {refund_number} failed', 'The refund of {refund_amount} for order {order_number} failed. Open it to see what to do next.', ['order_number', 'refund_number', 'refund_amount']),
            'admin_shipment_cancel_failed' => $a('Courier cancellation failed', 'Shipment of order {order_number} could not be cancelled', "NimbusPost did not confirm the cancellation of the shipment for order {order_number}. The order was not cancelled.\n\nAWB: {tracking_reference}", ['order_number', 'tracking_reference']),
            'admin_low_stock' => $a('Low stock', 'Low stock: {product_name}', '{product_name} ({sku}) has {stock_quantity} left.', ['product_name', 'sku', 'stock_quantity']),
            'admin_integration_failure' => $a('Integration problem', '{service} is not working', "{service} refused or did not answer a request from the shop.\n\nDetails: {reason}", ['service', 'reason']),
        ];
    }

    public static function get(string $type): ?array
    {
        return self::all()[$type] ?? null;
    }
}
