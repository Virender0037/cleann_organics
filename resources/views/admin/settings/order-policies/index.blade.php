<x-admin-layout title="Order policies">
<main id="ap-main" class="pc-container-edit">
    <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Order policies']]" />
    <x-admin.page-header title="Order policies" subtitle="Your own rules for cancelling, returning and refunding" />
    @include('admin.partials.alerts')

    <x-admin.form-card title="Rules" :action="route('admin.settings.order-policies.update')" method="PUT">
        <h3 class="h6">Unpaid online orders</h3>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="unpaid_release" name="unpaid_release" value="1" @checked($policies->on('unpaid_release')) aria-describedby="unpaid_release-help">
                <label class="form-check-label" for="unpaid_release">Online orders have to be paid in time</label>
                <small class="d-block text-muted" id="unpaid_release-help">After that Razorpay is asked. Only if nothing was paid, the order closes and its items go back in stock. Cash on Delivery and bank transfer have no time limit.</small>
            </div>
            <div class="mb-3">
                <label for="unpaid_minutes" class="form-label">Time to pay, in minutes</label>
                <input type="number" id="unpaid_minutes" name="unpaid_minutes" class="form-control @error('unpaid_minutes') is-invalid @enderror" min="10" max="1440" step="1" required value="{{ old('unpaid_minutes', $policies->all()['unpaid_minutes']) }}" aria-describedby="unpaid_minutes-help">
                @error('unpaid_minutes') <div class="invalid-feedback" role="alert">{{ $message }}</div> @enderror
                <small class="text-muted" id="unpaid_minutes-help">10 to 1440. A change counts for new orders; customers keep the time they were shown.</small>
            </div>
        <h3 class="h6">Cancelling</h3>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="customer_cancellation" name="customer_cancellation" value="1" @checked($policies->on('customer_cancellation')) aria-describedby="customer_cancellation-help">
                <label class="form-check-label" for="customer_cancellation">Customers can ask to cancel</label>
                <small class="d-block text-muted" id="customer_cancellation-help">Shows a cancellation request on the order page. Staff still decide each request.</small>
            </div>
            <div class="mb-3">
                <label for="cancel_until" class="form-label">Until when</label>
                <select id="cancel_until" name="cancel_until" class="form-select">@foreach (\App\Services\Orders\OrderPolicies::CANCEL_UNTIL as $key => $label)<option value="{{ $key }}" @selected($policies->all()['cancel_until'] === $key)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="cancel_cod" name="cancel_cod" value="1" @checked($policies->on('cancel_cod')) aria-describedby="cancel_cod-help">
                <label class="form-check-label" for="cancel_cod">Cash on Delivery orders</label>
                <small class="d-block text-muted" id="cancel_cod-help">Only matters while customers can ask to cancel.</small>
            </div>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="cancel_prepaid" name="cancel_prepaid" value="1" @checked($policies->on('cancel_prepaid')) aria-describedby="cancel_prepaid-help">
                <label class="form-check-label" for="cancel_prepaid">Orders paid online or by bank transfer</label>
                <small class="d-block text-muted" id="cancel_prepaid-help">Only matters while customers can ask to cancel.</small>
            </div>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="partial_cancellation" name="partial_cancellation" value="1" @checked($policies->on('partial_cancellation')) aria-describedby="partial_cancellation-help">
                <label class="form-check-label" for="partial_cancellation">Allow cancelling some items of an order</label>
                <small class="d-block text-muted" id="partial_cancellation-help">For staff, and for customers if they can ask to cancel. The shipping charge is not changed.</small>
            </div>
        <h3 class="h6">Returns</h3>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="customer_returns" name="customer_returns" value="1" @checked($policies->on('customer_returns')) aria-describedby="customer_returns-help">
                <label class="form-check-label" for="customer_returns">Customers can request returns</label>
                <small class="d-block text-muted" id="customer_returns-help">Which products, and for how many days, is set on each product (Returnable, Return days). Check that this matches your return policy page first.</small>
            </div>
        <h3 class="h6">Refunds</h3>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="refund_second_person" name="refund_second_person" value="1" @checked($policies->on('refund_second_person')) aria-describedby="refund_second_person-help">
                <label class="form-check-label" for="refund_second_person">A second person approves refunds</label>
                <small class="d-block text-muted" id="refund_second_person-help">On: whoever requested a refund cannot approve it. Off: one person with the right to approve refunds may do both steps, for shops with a single administrator. Every step is recorded either way.</small>
            </div>
            <div class="form-check form-switch mb-3">
                <input type="checkbox" role="switch" class="form-check-input" id="razorpay_refunds" name="razorpay_refunds" value="1" @checked($policies->on('razorpay_refunds')) aria-describedby="razorpay_refunds-help">
                <label class="form-check-label" for="razorpay_refunds">Refunds can be sent through Razorpay</label>
                <small class="d-block text-muted" id="razorpay_refunds-help">While this is off, no money can leave from this panel. Add refund.processed and refund.failed to the Razorpay webhook before switching it on.</small>
            </div>
        @include('admin.administration.users._confirm', ['id' => 'policies'])
        <x-slot:actions><button type="submit" class="btn btn-primary">Save policies</button></x-slot:actions>
    </x-admin.form-card>
</main>
</x-admin-layout>
