@php
    $money = fn ($value) => '₹'.number_format((float) $value, 2);
    $on = fn ($date, $format = 'd M Y') => $date ? \Illuminate\Support\Carbon::parse($date)->inStoreTime()->format($format) : '—';
@endphp
<x-admin-layout :title="$customer->name">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[
            ['label' => 'Customers', 'url' => route('admin.customers.index')],
            ['label' => $customer->name],
        ]" />
        <x-admin.page-header :title="$customer->name" :subtitle="$customer->anonymized_at ? 'This account was deleted. Only order records remain.' : 'Customer since '.$on($customer->created_at)">
            <x-slot:actions>
                @adminroute('admin.customers.addresses.index')<a href="{{ route('admin.customers.addresses.index', $customer) }}" class="btn btn-light-secondary"><i class="ph ph-map-pin me-1" aria-hidden="true"></i> Addresses</a>@endadminroute
                @unless ($customer->anonymized_at)
                    @adminroute('admin.customers.edit')<a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-primary"><i class="ph ph-pencil-simple me-1" aria-hidden="true"></i> Edit</a>@endadminroute
                @endunless
            </x-slot:actions>
        </x-admin.page-header>

        @include('admin.partials.alerts')

        <div class="ap-kpis ap-kpis--lead">
            <x-admin.kpi label="Total spent" :value="$money($customer->total_spent ?? 0)">Payments received</x-admin.kpi>
            <x-admin.kpi label="Orders" :value="number_format($customer->orders_count)">{{ $paidOrders }} paid</x-admin.kpi>
            <x-admin.kpi label="Average paid order" :value="$money($averageOrder)">Total spent ÷ paid orders</x-admin.kpi>
            <x-admin.kpi label="Last order" :value="$on($lastOrderAt)">{{ $lastOrderAt ? \Illuminate\Support\Carbon::parse($lastOrderAt)->diffForHumans() : 'No orders yet' }}</x-admin.kpi>
        </div>

        <div class="row">
            <div class="col-lg-8">
                <x-admin.table-card title="Orders">
                    <x-slot:head>
                        <th>Order</th>
                        <th>Total</th>
                        <th>Payment</th>
                        <th>Status</th>
                    </x-slot:head>
                    @forelse ($orders as $order)
                        <tr>
                            <td>@adminroute('admin.sales.orders.show')<a href="{{ route('admin.sales.orders.show', $order) }}">@endadminroute<strong>#{{ $order->order_number }}</strong>@adminroute('admin.sales.orders.show')</a>@endadminroute<br><small class="text-muted">{{ $on($order->created_at, 'd M Y, g:i A') }}</small></td>
                            <td>{{ $money($order->grand_total) }}</td>
                            <td><x-admin.status-badge :status="$order->payment_status" /> <x-admin.test-payment-badge :payment="$order->payment" /><br><small class="text-muted">{{ $order->paymentMethodLabel() }}</small></td>
                            <td><x-admin.status-badge :status="$order->order_status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-admin.empty-state>No orders yet.</x-admin.empty-state></td></tr>
                    @endforelse
                    <x-slot:pagination>{{ $orders->links() }}</x-slot:pagination>
                </x-admin.table-card>

                <x-admin.table-card title="Latest payments">
                    <x-slot:head>
                        <th>Order</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Paid at</th>
                        <th><span class="visually-hidden">Actions</span></th>
                    </x-slot:head>
                    @forelse ($payments as $payment)
                        <tr>
                            <td>#{{ $payment->order->order_number ?? '—' }}</td>
                            <td>{{ $money($payment->amount) }}</td>
                            <td><x-admin.status-badge :status="$payment->status" /> <x-admin.test-payment-badge :payment="$payment" /></td>
                            <td>{{ $on($payment->paid_at, 'd M Y, g:i A') }}</td>
                            <td class="text-end">@adminroute('admin.sales.payments.show')<a href="{{ route('admin.sales.payments.show', $payment) }}">@endadminroute Details @adminroute('admin.sales.payments.show')</a>@endadminroute</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-admin.empty-state>No payments yet.</x-admin.empty-state></td></tr>
                    @endforelse
                </x-admin.table-card>

                <x-admin.table-card title="Returns">
                    <x-slot:head><th>Return</th><th>Requested</th><th>Refund</th><th>Status</th></x-slot:head>
                    @forelse ($customer->returns as $return)
                        <tr>
                            <td>@adminroute('admin.sales.returns.show')<a href="{{ route('admin.sales.returns.show', $return) }}">@endadminroute#{{ $return->return_number }}@adminroute('admin.sales.returns.show')</a>@endadminroute</td>
                            <td>{{ $on($return->created_at) }}</td>
                            <td>{{ $money($return->refund_amount) }}</td>
                            <td><x-admin.status-badge :status="$return->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><x-admin.empty-state>No returns.</x-admin.empty-state></td></tr>
                    @endforelse
                </x-admin.table-card>

                <x-admin.table-card title="Wishlist">
                    <x-slot:head><th>Product</th><th>Category</th><th>Added on</th></x-slot:head>
                    @forelse ($customer->wishlists as $wishlist)
                        <tr>
                            <td>{{ $wishlist->product->name ?? '—' }}</td>
                            <td>{{ $wishlist->product->category->name ?? '—' }}</td>
                            <td>{{ $on($wishlist->created_at) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-admin.empty-state>No wishlist items.</x-admin.empty-state></td></tr>
                    @endforelse
                </x-admin.table-card>
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h5>Profile</h5></div>
                    <div class="card-body">
                        <dl class="ap-facts ap-facts--one">
                            <div><dt>Account</dt><dd><x-admin.status-badge :status="$customer->status" /></dd></div>
                            <div><dt>Email</dt><dd>{{ $customer->email }}<small>{{ $customer->email_verified_at ? 'Verified '.$on($customer->email_verified_at) : 'Not verified' }}</small></dd></div>
                            <div><dt>Phone</dt><dd>{{ $customer->phone ?? '—' }}</dd></div>
                            <div><dt>Signs in with</dt><dd>{{ $signIn ? implode(' and ', $signIn) : 'No way to sign in' }}</dd></div>
                            <div><dt>Registered</dt><dd>{{ $on($customer->created_at, 'd M Y, g:i A') }}</dd></div>
                        </dl>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5>Addresses</h5></div>
                    <div class="card-body">
                        @forelse ($customer->addresses as $address)
                            <p @class(['mb-0' => $loop->last])>
                                <strong>{{ $address->name }}</strong>{{ $address->is_default ? ' (default)' : '' }}<br>
                                {{ $address->address_line_1 }}@if ($address->address_line_2), {{ $address->address_line_2 }}@endif<br>
                                {{ $address->city }}, {{ $address->state }}<br>
                                {{ $address->country }} - {{ $address->pincode }}
                            </p>
                        @empty
                            <p class="mb-0 text-muted">No saved addresses.</p>
                        @endforelse
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5>Product reviews</h5></div>
                    <div class="card-body">
                        @forelse ($customer->reviews as $review)
                            <div class="{{ ! $loop->last ? 'border-bottom pb-3 mb-3' : '' }}">
                                <strong>{{ $review->product->name ?? '—' }}</strong>
                                <p class="mb-1">{{ $review->rating }} out of 5 · <x-admin.status-badge :status="$review->status" /></p>
                                <p class="mb-0">{{ $review->review }}</p>
                            </div>
                        @empty
                            <p class="text-muted mb-0">No reviews yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
        <p class="ap-note">Visits, sign-ins and page views are not recorded, so no activity beyond these records can be shown.</p>
    </main>
</x-admin-layout>
