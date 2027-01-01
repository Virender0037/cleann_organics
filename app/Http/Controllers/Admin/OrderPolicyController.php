<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Orders\OrderPolicies;
use App\Support\ConfirmsAdminPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderPolicyController extends Controller
{
    use ConfirmsAdminPassword;

    public function __construct(private OrderPolicies $policies) {}

    public function index(): View
    {
        return view('admin.settings.order-policies.index', ['policies' => $this->policies]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'cancel_until' => ['required', 'in:'.implode(',', array_keys(OrderPolicies::CANCEL_UNTIL))],
            'unpaid_minutes' => ['required', 'integer', 'between:10,1440'],
        ], [], ['unpaid_minutes' => 'time to pay']);
        $this->confirmAdminPassword($request);
        $values = ['cancel_until' => $request->input('cancel_until'), 'unpaid_minutes' => (string) $request->integer('unpaid_minutes')];

        foreach (array_keys($this->policies->all()) as $key) {
            $values[$key] ??= $request->boolean($key) ? '1' : '0';
        }

        $this->policies->save($values);

        return back()->with('success', 'Order policies saved.');
    }
}
