<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Orders\OrderPolicies;
use App\Services\Orders\UnpaidOrders;
use App\Support\AdminAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Online orders waiting for money, the stock they hold, and payments nobody is sure about. */
class UnpaidOrderController extends Controller
{
    public const TABS = ['waiting' => 'Waiting for payment', 'review' => 'To check', 'expired' => 'Expired', 'stock' => 'Reserved stock'];

    public function __construct(private UnpaidOrders $unpaid, private OrderPolicies $policies) {}

    public function index(Request $request): View
    {
        $show = $request->validate(['show' => ['nullable', 'in:'.implode(',', array_keys(self::TABS))]])['show'] ?? 'waiting';
        $held = fn () => OrderItem::query()->whereNotNull('product_variant_id')->whereIn('order_id', UnpaidOrders::waiting()->select('id'));
        $orders = match ($show) {
            'expired' => Order::where('payment_method', 'razorpay')->whereNotNull('expired_at')->latest('expired_at'),
            'review' => UnpaidOrders::waiting()->whereNotNull('payment_review')->oldest('id'),
            'stock' => null,
            default => UnpaidOrders::waiting()->latest('id'),
        };

        return view('admin.sales.unpaid.index', [
            'show' => $show,
            'orders' => $orders?->with(['user', 'payment'])->withSum('items as units', 'quantity')->paginate(20)->withQueryString(),
            'stock' => $show === 'stock' ? $held()->selectRaw('product_variant_id, SUM(quantity) as units, COUNT(DISTINCT order_id) as orders')->groupBy('product_variant_id')->orderByDesc('units')->with('variant.product')->paginate(20)->withQueryString() : null,
            'counts' => ['waiting' => UnpaidOrders::waiting()->count(), 'review' => UnpaidOrders::waiting()->whereNotNull('payment_review')->count(), 'expired' => Order::whereNotNull('expired_at')->count(), 'stock' => (int) $held()->sum('quantity')],
            'minutes' => $this->policies->on('unpaid_release') ? $this->unpaid->minutes() : null,
        ]);
    }

    /** Asks Razorpay now. Releases the order only if it is overdue and Razorpay says that nothing was paid. */
    public function check(Order $order): RedirectResponse
    {
        return $this->outcome($order, $this->unpaid->settle($order, AdminAccess::user()));
    }

    /** For a payment that stays unclear: a person has looked in the Razorpay Dashboard and says why it can be released. */
    public function release(Request $request, Order $order): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:5', 'max:150']], ['note.required' => 'Say what you checked in the Razorpay Dashboard.'])['note'];

        return $this->outcome($order, $this->unpaid->settle($order, AdminAccess::user(), $note));
    }

    private function outcome(Order $order, string $result): RedirectResponse
    {
        $number = '#'.$order->order_number;

        return match ($result) {
            UnpaidOrders::PAID => back()->with('success', "Order $number is paid. Nothing was released."),
            UnpaidOrders::RELEASED => back()->with('success', "Nothing was paid for order $number. It is closed and its items are back in stock."),
            UnpaidOrders::KEPT => back()->with('warning', "Order $number stays open: ".$order->fresh()->payment_review),
            default => back()->with('error', "Order $number cannot be released now: the customer still has time to pay, or the order is already closed."),
        };
    }
}
