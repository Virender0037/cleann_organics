{{-- Cancellation, returns and refunds, each with its own state, in plain words. Only recorded facts are shown. --}}
@php($cancellation = $order->cancellations->first())
@if ($cancellation && ! ($cancellation->status === 'approved' && $cancellation->scope === 'full'))
    <section class="sf-box" aria-labelledby="cancel-state">
        <h2 id="cancel-state">{{ ['requested' => 'Cancellation requested', 'processing' => 'Cancellation in progress', 'approved' => 'Items cancelled', 'rejected' => 'Cancellation not approved'][$cancellation->status] }}</h2>
        <p>
            @switch ($cancellation->status)
                @case ('requested') We received your request on {{ $cancellation->created_at->inStoreTime()->format('d M Y') }} and are checking it. Your order is not cancelled yet. @break
                @case ('processing') We are asking the courier to stop the parcel. @break
                @case ('approved') The items you asked for were taken off this order on {{ $cancellation->decided_at->inStoreTime()->format('d M Y') }}. @break
                @default We could not cancel this order. {{ $cancellation->decision_note }}
            @endswitch
        </p>
    </section>
@endif

@foreach ($order->returns as $return)
    <section class="sf-box" aria-labelledby="return-{{ $return->id }}">
        <h2 id="return-{{ $return->id }}">Return #{{ $return->return_number }}: {{ [
            'requested' => 'request received', 'under_review' => 'being checked', 'approved' => 'approved', 'rejected' => 'not approved', 'pickup_pending' => 'waiting for pickup', 'picked_up' => 'picked up',
            'in_transit' => 'on its way to us', 'received' => 'received by us', 'quality_inspection' => 'inspected', 'refund_pending' => 'refund in progress', 'refunded' => 'refunded', 'closed' => 'closed',
        ][$return->status] ?? $return->status }}</h2>
        @if ($return->customer_message)<p>{{ $return->customer_message }}</p>@endif
        @if ($return->courier_name && ! in_array($return->status, ['received', 'quality_inspection', 'refund_pending', 'refunded', 'closed'], true))
            <p>Courier: {{ $return->courier_name }}{{ $return->courier_reference ? ' · Reference '.$return->courier_reference : '' }}{{ $return->pickup_date ? ' · Pickup '.$return->pickup_date->format('d M Y') : '' }}</p>
        @endif
        @if ($return->evidence->isNotEmpty())
            <p>@foreach ($return->evidence as $photo)<a href="{{ route('orders.return.photo', [$order, $return, $photo]) }}" target="_blank" rel="noopener">Photo {{ $loop->iteration }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>
        @endif
    </section>
@endforeach

@foreach ($order->refunds->where('is_test', false)->whereIn('status', ['pending_approval', 'approved', 'processing', 'processed', 'failed']) as $refund)
    <section @class(['sf-box', 'sf-box--green' => $refund->status === 'processed']) aria-labelledby="refund-{{ $refund->id }}">
        <h2 id="refund-{{ $refund->id }}">Refund of {{ \App\Support\Money::show($refund->amount_paise) }}: {{ ['pending_approval' => 'being checked', 'approved' => 'approved', 'processing' => 'in progress', 'processed' => 'completed', 'failed' => 'delayed'][$refund->status] }}</h2>
        <p>
            @switch ($refund->status)
                @case ('processed') Processed on {{ $refund->processed_at->inStoreTime()->format('d M Y') }}. Your bank decides when it appears in your account. @break
                @case ('failed') The refund did not go through. You do not need to do anything: we are looking into it. @break
                @default We will show here when it is completed.
            @endswitch
            Refund number {{ $refund->refund_number }}.
        </p>
    </section>
@endforeach

@if ($canCancel)
    <details class="sf-box sf-request" @if ($errors->has('reason') || old('scope')) open @endif>
        <summary>Ask to cancel</summary>
        <form method="POST" action="{{ route('orders.cancel', $order) }}" class="contact-form-textarea">
            @csrf
            @if ($canCancelSome)
                <fieldset>
                    <legend>What do you want to cancel?</legend>
                    <label class="sf-request__choice"><input type="radio" name="scope" value="full" @checked(old('scope', 'full') === 'full')> The whole order</label>
                    <label class="sf-request__choice"><input type="radio" name="scope" value="partial" @checked(old('scope') === 'partial')> Only some items:</label>
                    @foreach ($order->items->where('quantity', '>', 0) as $item)
                        <div class="sf-request__item"><input type="number" id="units-{{ $item->id }}" name="units[{{ $item->id }}]" min="0" max="{{ $item->quantity }}" value="{{ old('units.'.$item->id, 0) }}" inputmode="numeric"><label for="units-{{ $item->id }}">of {{ $item->quantity }} × {{ $item->product_name }}</label></div>
                    @endforeach
                </fieldset>
            @endif
            <label for="cancel-reason">Why do you want to cancel?</label>
            <textarea id="cancel-reason" name="reason" rows="3" maxlength="500" required @error('reason') aria-invalid="true" aria-describedby="cancel-reason-error" @enderror>{{ old('reason') }}</textarea>
            @error('reason')<span class="sf-field-error" id="cancel-reason-error" role="alert">{{ $message }}</span>@enderror
            <p class="sf-totals__note">We check every request. Your order stays as it is until we reply.</p>
            <button type="submit" class="button button--md">Send request</button>
        </form>
    </details>
@endif

@if ($canReturn)
    <p style="margin: 16px 0;"><a class="button button--md button--outline" href="{{ route('orders.return', $order) }}">Return items</a></p>
@endif
