{{--
    Packing slip (A4) for the person who packs the parcel. Standalone like print.blade.php. Never add prices, payment
    details, email, phone or billing address: the slip may travel in the box. Names and variants come from the stored
    order lines, so a product renamed later does not change an old slip.
--}}
@php
    $siteName = $company['site_name'] ?? 'Cleann Organics';
    $logo = storage_image_url($company['logo'] ?? null, asset('images/vertical-logo.jpeg'));
    $to = $order->shippingSnapshot();
    $shipment = $order->activeShipment;
    $address = array_filter([
        $to['address_line_1'], $to['address_line_2'],
        trim($to['city'].($to['state'] ? ', '.$to['state'] : ''), ', '),
        trim($to['country'].($to['pincode'] ? ' - '.$to['pincode'] : ''), ' -'),
    ], fn ($line) => filled($line));
    $checks = ['Every item and quantity matches this slip', 'Nothing is damaged, open or leaking', 'Bottles are closed tightly and stand upright', 'Fragile items are padded', 'Parcel is sealed', 'Name and pincode on the courier label match this slip'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Packing slip {{ $order->order_number }} — {{ $siteName }}</title>
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef0f2; color: #000; font: 14px/1.45 "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
        .toolbar { max-width: 210mm; margin: 12px auto 0; padding: 0 12px; display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; }
        .toolbar button, .toolbar a { font: inherit; padding: 8px 16px; border-radius: 6px; border: 1px solid #1a1a1a; background: #fff; color: #000; cursor: pointer; text-decoration: none; }
        .toolbar button.primary { background: #2f7d32; border-color: #2f7d32; color: #fff; font-weight: 600; }
        .sheet { width: 210mm; max-width: 100%; margin: 12px auto 24px; padding: 14mm; background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .12); }
        header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 16px; align-items: flex-start; border-bottom: 2px solid #000; padding-bottom: 12px; }
        header img { display: block; max-height: 64px; max-width: 220px; width: auto; height: auto; }
        header p { margin: 4px 0 0; font-weight: 600; }
        h1 { margin: 0 0 4px; font-size: 24px; }
        h2 { margin: 0 0 4px; font-size: 13px; }
        .stop { margin: 14px 0 0; border: 3px solid #b42318; color: #b42318; padding: 10px; font-weight: 700; text-align: center; }
        .cols { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 14px; }
        .box { border: 1px solid #000; padding: 8px 10px; overflow-wrap: anywhere; }
        .box strong.name { font-size: 16px; }
        table { width: 100%; margin-top: 16px; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; page-break-inside: avoid; }
        th, td { border: 1px solid #000; padding: 7px 8px; text-align: left; vertical-align: top; overflow-wrap: anywhere; }
        th { font-size: 13px; overflow-wrap: normal; }
        .tick { width: 19mm; text-align: center; }
        .qty { width: 20mm; text-align: center; font-size: 17px; font-weight: 700; }
        .sq { display: inline-block; width: 5mm; height: 5mm; border: 1.5px solid #000; vertical-align: middle; }
        .total { margin: 8px 0 0; text-align: right; font-weight: 700; }
        .checklist { margin-top: 16px; border: 1px solid #000; padding: 10px 12px; break-inside: avoid; page-break-inside: avoid; }
        .checklist ul { list-style: none; margin: 6px 0 0; padding: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 6px 16px; }
        .checklist li { display: flex; gap: 8px; align-items: flex-start; }
        .checklist .sq { flex: none; }
        .sign { display: flex; flex-wrap: wrap; gap: 24px; margin-top: 18px; }
        .sign span { flex: 1; min-width: 40mm; border-bottom: 1px solid #000; padding-bottom: 2px; }
        @media (max-width: 640px) {
            .sheet { padding: 12px; }
            .cols, .checklist ul { grid-template-columns: 1fr; }
            th, td { padding: 6px 4px; font-size: 13px; }
            .tick, .qty { width: auto; }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; max-width: none; margin: 0; padding: 0; box-shadow: none; }
            .cols, .checklist ul { grid-template-columns: 1fr 1fr; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">Print</button>
        <a href="{{ route('admin.sales.orders.show', $order) }}">Back to order</a>
    </div>

    <main class="sheet">
        <header>
            <div>
                <img src="{{ $logo }}" alt="">
                <p>{{ $siteName }}</p>
            </div>
            <div>
                <h1>Packing slip</h1>
                <div>Order <strong>{{ $order->order_number }}</strong></div>
                <div>Ordered on {{ $order->created_at->inStoreTime()->format('d M Y') }}</div>
            </div>
        </header>

        @if ($warning)
            <p class="stop">Do not send yet. {{ $warning }}</p>
        @endif

        <div class="cols">
            <section class="box">
                <h2>Deliver to</h2>
                <strong class="name">{{ $to['name'] }}</strong><br>
                @foreach ($address as $line)
                    {{ $line }}<br>
                @endforeach
            </section>
            <section class="box">
                <h2>Shipment</h2>
                @if ($shipment && ($shipment->awb_number || $shipment->provider_shipment_id))
                    @if ($shipment->courier_name)Courier: {{ $shipment->courier_name }}<br>@endif
                    @if ($shipment->awb_number)Tracking number: <strong>{{ $shipment->awb_number }}</strong><br>@endif
                    @if ($shipment->provider_shipment_id)Shipment reference: {{ $shipment->provider_shipment_id }}@endif
                @else
                    No courier booked yet.
                @endif
            </section>
        </div>

        <table>
            <thead>
                <tr><th scope="col" class="tick">Packed</th><th scope="col">Product</th><th scope="col">SKU</th><th scope="col">Variant</th><th scope="col" class="qty">Qty</th></tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    @php
                        $variant = array_filter([
                            $item->variant_size,
                            $item->variant_color,
                            $item->variant_pack_quantity > 1 ? 'Pack of '.$item->variant_pack_quantity : null,
                        ]);
                    @endphp
                    <tr>
                        <td class="tick"><span class="sq"></span></td>
                        <td>{{ $item->product_name }}@if ($item->cancelled_quantity > 0)<br><small>{{ $item->cancelled_quantity }} cancelled, already left out of the quantity</small>@endif</td>
                        <td>{{ $item->variant_sku ?: '–' }}</td>
                        <td>{{ $variant ? implode(', ', $variant) : ($item->variant?->variant_name ?: '–') }}</td>
                        <td class="qty">{{ $item->quantity }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">Nothing to pack: every item was cancelled.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="total">{{ $items->sum('quantity') }} {{ $items->sum('quantity') === 1 ? 'unit' : 'units' }} in total</p>

        <section class="checklist">
            <h2>Before the parcel leaves</h2>
            <ul>
                @foreach ($checks as $check)
                    <li><span class="sq"></span>{{ $check }}</li>
                @endforeach
            </ul>
            <div class="sign"><span>Packed by:</span><span>Date:</span></div>
        </section>
    </main>
</body>
</html>
