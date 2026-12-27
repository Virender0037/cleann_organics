<x-admin-layout title="Order Details">
    <main id="ap-main" class="pc-container-edit admin-content-padded">

        <x-admin.breadcrumb :items="[
            ['label' => 'Sales'],
            ['label' => 'Orders', 'url' => route('admin.sales.orders.index')],
            ['label' => 'Order Details'],
        ]" />
        <x-admin.page-header title="Order #{{ $order->order_number }}" :subtitle="'Placed '.$order->created_at->inStoreTime()->format('d M Y, g:i A').' · '.$order->paymentMethodLabel()">
            <x-slot:actions>
                @adminroute('admin.sales.orders.print')<a href="{{ route('admin.sales.orders.print', $order) }}" target="_blank" rel="noopener" class="btn btn-light-secondary me-2" title="Opens the printable invoice — choose &quot;Save as PDF&quot; in the print dialog">
                    <i class="ph ph-download-simple me-1"></i>
                    Invoice
                </a>@endadminroute

                @adminroute('admin.sales.orders.print')<a href="{{ route('admin.sales.orders.print', [$order, 'auto' => 1]) }}" target="_blank" rel="noopener" class="btn btn-success me-2">
                    <i class="ph ph-printer me-1"></i>
                    Print
                </a>@endadminroute

                @if (! in_array($order->order_status, ['delivered', 'cancelled'], true))
                    <a href="#update-status" class="btn btn-primary">
                        <i class="ph ph-arrows-clockwise me-1"></i>
                        Update Status
                    </a>
                @endif
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        <div class="row">

            <div class="col-lg-8">

                @if (! in_array($order->order_status, ['delivered', 'cancelled'], true))
                    @php
                        $sequence = ['pending', 'confirmed', 'packed', 'shipped', 'delivered'];
                        $nextSteps = array_slice($sequence, array_search($order->order_status, $sequence, true) + 1);
                    @endphp
                    <div class="card mb-4" id="update-status">
                        <div class="card-header"><h5>Update Fulfilment Status</h5></div>
                        <div class="card-body">
                            @adminroute('admin.sales.orders.status.update')<form action="{{ route('admin.sales.orders.status.update', $order) }}" method="POST" class="d-flex flex-wrap align-items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <span class="me-2">Current: <strong>{{ ucfirst($order->order_status) }}</strong></span>
                                <select name="status" class="form-select w-auto" aria-label="New status">
                                    @foreach ($nextSteps as $step)
                                        <option value="{{ $step }}">{{ ucfirst($step) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary">Update</button>
                            </form>@endadminroute
                            <p class="text-muted small mb-0 mt-2">Marking an order Delivered unlocks customer reviews and, for orders that qualify, issues the earned voucher.</p>
                            @if ($order->payment_method !== 'cod' && $order->fulfilmentBlockedReason())
                                <div class="alert alert-warning small mb-0 mt-2">Payment gate: {{ $order->fulfilmentBlockedReason() }} Status changes are blocked until then.</div>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($order->earnedVoucher)
                    <div class="alert alert-success mb-4">
                        Voucher issued for this order: <strong>{{ $order->earnedVoucher->code }}</strong>
                        (₹{{ number_format((float) $order->earnedVoucher->value, 2) }}, valid until {{ $order->earnedVoucher->end_date->format('d M Y') }},
                        {{ $order->earnedVoucher->used_count > 0 ? 'already used' : 'unused' }}).
                    </div>
                @endif

                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Order Timeline</h5>
                    </div>

                    <div class="card-body">
                        @if ($order->order_status === 'cancelled')
                            <p class="text-danger mb-0">
                                <strong>Order Cancelled</strong>
                                @if ($order->cancelled_at)
                                    — {{ $order->cancelled_at->inStoreTime()->format('d M Y, h:i A') }}
                                @endif
                            </p>
                            @if ($order->cancellation_reason)
                                <p class="text-muted mb-0 mt-2">{{ $order->cancellation_reason }}</p>
                            @endif
                        @else
                            @php
                                $stages = [
                                    'Placed' => $order->created_at,
                                    'Confirmed' => $order->confirmed_at,
                                    'Packed' => $order->packed_at,
                                    'Shipped' => $order->shipped_at,
                                    'Delivered' => $order->delivered_at,
                                ];
                            @endphp
                            {{-- Wraps on phones: five fixed columns are wider than a 320px screen. --}}
                            <div class="d-flex flex-wrap justify-content-between text-center gap-2">
                                @foreach ($stages as $label => $timestamp)
                                    <div>
                                        <span class="badge {{ $timestamp ? 'bg-success' : 'bg-light text-dark' }} rounded-pill mb-2">
                                            {{ $timestamp ? '✓' : '○' }}
                                        </span>
                                        <p class="mb-0 fw-bold">{{ $label }}</p>
                                        <small>{{ $timestamp ? $timestamp->inStoreTime()->format('d M Y') : 'Pending' }}</small>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <x-admin.table-card title="Ordered Products" class="mb-4">
                    <x-slot:head>
                        <th>Product</th>
                        <th>Variant</th>
                        <th>SKU</th>
                        <th>Qty</th>
                        <th>Price</th>
                        <th>Tax</th>
                        <th>Total</th>
                    </x-slot:head>

                    @forelse ($order->items as $item)
                        <tr>
                            <td>
                                <strong>{{ $item->product_name }}</strong>
                            </td>
                            <td>{{ $item->variant_size ?? $item->variant_color ?? $item->variant_pack_quantity ?? '—' }}</td>
                            <td>{{ $item->variant_sku ?? '—' }}</td>
                            <td>{{ $item->quantity }}@if ($item->cancelled_quantity)<br><small class="text-danger">{{ $item->cancelled_quantity }} cancelled</small>@endif</td>
                            <td>₹{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td>₹{{ number_format((float) $item->tax_amount, 2) }}</td>
                            <td>₹{{ number_format((float) $item->total_price, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state>No items on this order.</x-admin.empty-state>
                            </td>
                        </tr>
                    @endforelse
                </x-admin.table-card>

                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Payment</h5>
                        @if ($order->payment)@adminroute('admin.sales.payments.show')<a href="{{ route('admin.sales.payments.show', $order->payment) }}">@endadminroute Payment details @adminroute('admin.sales.payments.show')</a>@endadminroute @endif
                    </div>
                    <div class="card-body">
                        @if ($order->payment)
                            <dl class="ap-facts">
                                <div><dt>Status</dt><dd><x-admin.status-badge :status="$order->payment->status" /> <x-admin.test-payment-badge :payment="$order->payment" /></dd></div>
                                <div><dt>Method</dt><dd>{{ $order->paymentMethodLabel() }}</dd></div>
                                <div><dt>Amount</dt><dd>₹{{ number_format((float) $order->payment->amount, 2) }}</dd></div>
                                <div><dt>Paid at</dt><dd>{{ $order->payment->paid_at ? $order->payment->paid_at->inStoreTime()->format('d M Y, h:i A') : '—' }}</dd></div>
                                <div><dt>Transaction ID</dt><dd>{{ $order->payment->transaction_id ?? '—' }}</dd></div>
                            </dl>
                            @if ($order->payment_method === 'cod' && $order->payment_status === 'pending')
                                <p class="ap-note">{!! $order->order_status === 'delivered' ? 'Cash received? <a href="'.e(route('admin.sales.payments.show', $order->payment)).'#cash">Record it on the payment page</a> so it counts as revenue.' : 'Cash can be recorded once the order is delivered.' !!}</p>
                            @endif
                        @else
                            <p class="text-muted mb-0">No payment record found.</p>
                        @endif
                    </div>
                </div>

                @include('admin.sales.orders._fulfilment')

                <div class="card mb-4">
                    <div class="card-header"><h5>History</h5></div>
                    <div class="card-body">
                        <ol class="ap-history">
                            @foreach ($order->history() as $event)
                                <li>
                                    <time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->inStoreTime()->format('d M Y, g:i A') }}</time>
                                    <span><strong>{{ $event['text'] }}</strong>@if (filled($event['detail']))<small>{{ $event['detail'] }}</small>@endif @if (filled($event['by']))<small>{{ $event['by'] }}</small>@endif</span>
                                </li>
                            @endforeach
                        </ol>
                        <p class="ap-note">Built from saved dates only. For older steps "Staff" means that the person's name was not recorded; Activity logs has the names from now on.</p>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header"><h5>Internal note</h5></div>
                    <div class="card-body">
                        @adminroute('admin.sales.orders.note.update')<form action="{{ route('admin.sales.orders.note.update', $order) }}" method="POST">
                            @csrf
                            @method('PATCH')
                            <label class="form-label" for="order-notes">Only staff can see this</label>
                            <textarea id="order-notes" name="notes" rows="3" maxlength="2000" class="form-control mb-2 @error('notes') is-invalid @enderror">{{ old('notes', $order->notes) }}</textarea>
                            @error('notes')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                            <button type="submit" class="btn btn-light-secondary">Save note</button>
                        </form>@endadminroute
                    </div>
                </div>



            </div>

            <div class="col-lg-4">

                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Order Summary</h5>
                    </div>

                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Subtotal</span>
                            <strong>₹{{ number_format((float) $order->subtotal, 2) }}</strong>
                        </div>

                        <div class="d-flex justify-content-between mb-2">
                            <span>Discount</span>
                            <strong class="text-success">-₹{{ number_format((float) $order->discount_amount, 2) }}</strong>
                        </div>

                        <div class="d-flex justify-content-between mb-2">
                            <span>Shipping</span>
                            <strong>₹{{ number_format((float) $order->shipping_amount, 2) }}</strong>
                        </div>

                        <div class="d-flex justify-content-between mb-2">
                            <span>Tax</span>
                            <strong>₹{{ number_format((float) $order->tax_amount, 2) }}</strong>
                        </div>

                        <hr>

                        <div class="d-flex justify-content-between">
                            <h5>Total</h5>
                            <h5>₹{{ number_format((float) $order->grand_total, 2) }}</h5>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Customer</h5>
                    </div>

                    <div class="card-body">
                        <p class="mb-1"><strong>@if ($order->user && $order->user->role === 'customer')@adminroute('admin.customers.show')<a href="{{ route('admin.customers.show', $order->user) }}">@endadminroute{{ $order->user->name }}@adminroute('admin.customers.show')</a>@endadminroute @else{{ $order->user->name ?? '—' }}@endif</strong></p>
                        <p class="mb-1">{{ $order->user->email ?? '—' }}</p>
                        <p class="mb-0">{{ $order->user->phone ?? '—' }}</p>
                    </div>
                </div>

                @php
                    // The address frozen onto the order at checkout. The live `address` relation can be edited or
                    // deleted by the customer afterwards, so it is only a fallback for legacy orders without a snapshot.
                    $ship = $order->shippingSnapshot();
                    if (blank($ship['address_line_1']) && $order->address) {
                        $ship = $order->address->only(['name', 'phone', 'address_line_1', 'address_line_2', 'city', 'state', 'country', 'pincode']);
                    }
                    $bill = $order->billingSnapshot();
                @endphp
                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Delivery Address</h5>
                    </div>

                    <div class="card-body">
                        @if (filled($ship['address_line_1'] ?? null))
                            <p class="mb-0">
                                <strong>{{ $ship['name'] }}</strong><br>
                                {{ $ship['address_line_1'] }}{{ filled($ship['address_line_2'] ?? null) ? ', '.$ship['address_line_2'] : '' }}<br>
                                {{ $ship['city'] }}, {{ $ship['state'] }}<br>
                                {{ $ship['country'] }} - {{ $ship['pincode'] }}
                                {!! filled($ship['phone'] ?? null) ? '<br>Phone: '.e($ship['phone']) : '' !!}
                            </p>
                            {!! filled($order->shipping_zone_name) ? '<p class="text-muted small mt-2 mb-0">Shipping zone: '.e($order->shipping_zone_name).'</p>' : '' !!}
                        @else
                            <p class="text-muted mb-0">No address on file for this order.</p>
                        @endif
                    </div>
                </div>

                @if (! $order->billing_same_as_shipping && filled($bill['address_line_1'] ?? null))
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5>Billing Address</h5>
                        </div>

                        <div class="card-body">
                            <p class="mb-0">
                                <strong>{{ $bill['name'] }}</strong><br>
                                {{ $bill['address_line_1'] }}{{ filled($bill['address_line_2'] ?? null) ? ', '.$bill['address_line_2'] : '' }}<br>
                                {{ $bill['city'] }}, {{ $bill['state'] }}<br>
                                {{ $bill['country'] }} - {{ $bill['pincode'] }}
                            </p>
                        </div>
                    </div>
                @endif
                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Documents</h5>
                    </div>

                    <div class="card-body">
                        <p class="mb-3">
                            <strong>Invoice Number:</strong> {{ $order->invoice_number ?? '—' }}<br>
                            <strong>Invoice Date:</strong> {{ $order->invoice_date ? $order->invoice_date->format('d M Y') : '—' }}
                        </p>
                        <div class="d-grid gap-2">
                            @adminroute('admin.sales.orders.print')<a href="{{ route('admin.sales.orders.print', $order) }}" target="_blank" rel="noopener" class="btn btn-light-primary" title="Opens the printable invoice — choose &quot;Save as PDF&quot; in the print dialog">
                                <i class="ph ph-file-pdf me-1"></i>
                                Invoice (Print / Save as PDF)
                            </a>@endadminroute

                            @adminroute('admin.sales.orders.packing-slip')<a href="{{ route('admin.sales.orders.packing-slip', $order) }}" target="_blank" rel="noopener" class="btn btn-light-secondary">
                                <i class="ph ph-package me-1" aria-hidden="true"></i>
                                Print Packing Slip
                            </a>@endadminroute

                            @if ($order->activeShipment?->label_url)
                                <a href="{{ $order->activeShipment->label_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-light-primary">
                                    <i class="ph ph-truck me-1"></i>
                                    Shipping Label (NimbusPost)
                                </a>
                            @else
                                <button class="btn btn-light-secondary" disabled aria-disabled="true" title="Available once a NimbusPost shipment is booked">
                                    <i class="ph ph-truck me-1"></i>
                                    Shipping Label <small>(book a shipment first)</small>
                                </button>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="card mb-4" id="after-order">
                    <div class="card-header"><h2 class="h5">Cancellations, returns and refunds</h2></div>
                    <div class="card-body">
                        @if ($order->original_totals)
                            <p>Originally ordered for ₹{{ number_format((float) $order->original_totals['grand_total'], 2) }}. Items were cancelled since.</p>
                        @endif
                        <ul class="list-unstyled mb-0">
                            @foreach ($order->cancellations as $cancellation)
                                <li class="mb-2">Cancellation ({{ $cancellation->scope === 'partial' ? 'some items' : 'whole order' }}) <x-admin.status-badge :status="$cancellation->status" :map="['processing' => 'warning']" /> @adminroute('admin.sales.cancellations.show')<a href="{{ route('admin.sales.cancellations.show', $cancellation) }}">Open</a>@endadminroute</li>
                            @endforeach
                            @foreach ($order->returns as $return)
                                <li class="mb-2">Return #{{ $return->return_number }} <x-admin.status-badge :status="$return->status" :label="$return->statusLabel()" /> @adminroute('admin.sales.returns.show')<a href="{{ route('admin.sales.returns.show', $return) }}">Open</a>@endadminroute</li>
                            @endforeach
                            @foreach ($order->refunds as $refund)
                                <li class="mb-2">Refund {{ \App\Support\Money::show($refund->amount_paise) }} <x-admin.status-badge :status="$refund->status" :label="$refund->statusLabel()" :map="['pending_approval' => 'warning', 'processing' => 'info', 'processed' => 'success']" /> @adminroute('admin.sales.refunds.show')<a href="{{ route('admin.sales.refunds.show', $refund) }}">Open</a>@endadminroute</li>
                            @endforeach
                        </ul>
                        @if ($order->cancellations->isEmpty() && $order->returns->isEmpty() && $order->refunds->isEmpty())
                            <p class="text-muted mb-0">Nothing was cancelled, returned or refunded.</p>
                        @endif
                        @if ($cancelBlocked === null)
                            @adminroute('admin.sales.cancellations.store')
                            <details class="mt-3" @if ($errors->has('reason') || old('units')) open @endif>
                                <summary>Ask to cancel this order{{ $partialCancellation ? ' or some items' : '' }}</summary>
                                <form method="POST" action="{{ route('admin.sales.cancellations.store', $order) }}" class="mt-3">@csrf
                                    @if ($partialCancellation)
                                        <p class="ap-note">Leave every quantity at 0 to cancel the whole order.</p>
                                        @foreach ($order->items->where('quantity', '>', 0) as $item)
                                            <div class="d-flex gap-2 align-items-center mb-2"><input type="number" class="form-control" style="width:5.5rem" id="cancel-{{ $item->id }}" name="units[{{ $item->id }}]" min="0" max="{{ $item->quantity }}" value="{{ old('units.'.$item->id, 0) }}"><label for="cancel-{{ $item->id }}">of {{ $item->quantity }} × {{ $item->product_name }}</label></div>
                                        @endforeach
                                    @endif
                                    <label for="cancel-reason" class="form-label">Reason</label>
                                    <textarea id="cancel-reason" name="reason" class="form-control mb-2 @error('reason') is-invalid @enderror" rows="2" maxlength="500" required>{{ old('reason') }}</textarea>
                                    @error('reason') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                                    <button type="submit" class="btn btn-light-secondary">Open cancellation request</button>
                                </form>
                            </details>
                            @endadminroute
                        @endif
                        @if ($order->order_status === 'delivered')
                            @adminroute('admin.sales.returns.create')<a class="btn btn-light-secondary mt-3" href="{{ route('admin.sales.returns.create', ['order' => $order->id]) }}">Open a return for the customer</a>@endadminroute
                        @endif
                    </div>
                </div>

            </div>

        </div>

    </main>
</x-admin-layout>