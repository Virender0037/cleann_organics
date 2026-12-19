@props(['payment' => null])
{{-- Razorpay Test Mode: the order looks paid, but no real money was received. --}}
@if ($payment?->isTestMode())
    <span class="badge bg-warning text-dark" data-test-payment title="Paid in Razorpay Test Mode: no real money was received">Test</span>
@endif
