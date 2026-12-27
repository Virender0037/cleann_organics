<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use App\Support\AdminAccess;
use App\Support\AdminNavigation;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** One search box for orders, customers, products and admin pages. */
class AdminSearchController extends Controller
{
    private const LIMIT = 8;

    public function __invoke(Request $request): View
    {
        $q = $request->query('q');
        $q = is_string($q) ? mb_substr(trim($q), 0, 100) : '';
        $results = ['orders' => collect(), 'customers' => collect(), 'products' => collect(), 'pages' => collect()];

        if (mb_strlen($q) >= 2) {
            $like = '%'.addcslashes(ltrim($q, '#'), '%_\\').'%';

            $results['orders'] = ! AdminAccess::allows('orders.view') ? collect() : Order::with('user')
                ->where(fn ($query) => $query
                    ->where('order_number', 'like', $like)
                    ->orWhereIn('id', Shipment::where('awb_number', 'like', $like)->select('order_id'))
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like)))
                ->latest()->limit(self::LIMIT)->get();

            $results['customers'] = ! AdminAccess::allows('customers.view') ? collect() : User::where('role', 'customer')
                ->where(fn ($query) => $query->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like))
                ->latest()->limit(self::LIMIT)->get();

            $results['products'] = ! AdminAccess::allows('products.view') ? collect() : Product::with('category')
                ->where(fn ($query) => $query->where('name', 'like', $like)
                    ->orWhereHas('variants', fn ($variant) => $variant->where('sku', 'like', $like)))
                ->orderBy('name')->limit(self::LIMIT)->get();

            $results['pages'] = collect(AdminNavigation::groups())
                ->flatMap(fn (array $group) => collect($group['items'])->map(fn (array $item) => $item + ['group' => $group['label']]))
                ->filter(fn (array $item) => str_contains(mb_strtolower($item['group'].' '.$item['label']), mb_strtolower($q)))
                ->take(self::LIMIT)->values();
        }

        return view('admin.search', ['q' => $q, 'results' => $results]);
    }
}
