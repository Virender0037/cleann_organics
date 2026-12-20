@php($when = fn ($date) => $date ? $date->inStoreTime()->format('d M Y, g:i A') : 'never')
<x-admin-layout title="Integrations">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Settings'], ['label' => 'Integrations']]" />
        <x-admin.page-header title="Integrations" subtitle="Outside services this shop uses, and what is still missing" />

        @include('admin.partials.alerts')

        <div class="ap-integrations">
            <section class="card">
                <header>
                    <h2>Razorpay <small>Online payments</small></h2>
                    @if (! $razorpay['enabled'])
                        <x-admin.status-badge status="inactive" label="Off" />
                    @elseif ($razorpay['mode'] === 'live')
                        <x-admin.status-badge status="active" label="Live Mode" />
                    @else
                        <x-admin.status-badge status="pending" label="Test Mode" />
                    @endif
                </header>
                <dl class="ap-facts">
                    <div><dt>Last connection check</dt><dd>
                        @if ($razorpay['connection'] === 'connected') Connected ({{ $razorpay['connection_mode'] }} keys)
                        @elseif ($razorpay['connection'] === 'failed') Failed ({{ $razorpay['connection_mode'] }} keys)
                        @else Never checked @endif
                        <small>{{ $razorpay['checked_at'] ? $when($razorpay['checked_at']) : '' }}</small></dd></div>
                    <div><dt>{{ ucfirst($razorpay['mode']) }} webhook secret</dt><dd>{{ $razorpay['webhook'] ? 'Saved' : 'Missing' }}</dd></div>
                </dl>
                @if ($razorpay['enabled'] && $razorpay['mode'] !== 'live')
                    <p>Customers cannot pay real money online yet. Test payments never count as sales.</p>
                @endif
                <a class="btn btn-light-secondary" href="{{ route('admin.settings.payment-gateway.razorpay') }}">Open Razorpay settings</a>
            </section>

            <section class="card">
                <header>
                    <h2>NimbusPost <small>Courier booking and tracking</small></h2>
                    @if (! $nimbus['configured'])
                        <x-admin.status-badge status="inactive" label="Not Configured" />
                    @elseif ($nimbus['check'] && $nimbus['check']['ok'])
                        <x-admin.status-badge status="active" label="Connected" />
                    @elseif ($nimbus['check'])
                        <x-admin.status-badge status="failed" label="Check failed" />
                    @else
                        <x-admin.status-badge status="pending" label="Set up, not checked" />
                    @endif
                </header>
                @if ($nimbus['configured'])
                    <p>{{ $nimbus['check'] ? $nimbus['check']['message'].' Checked '.$when($nimbus['check']['at']).'.' : 'All settings are filled in, but no connection check has run yet.' }}</p>
                    <form method="POST" action="{{ route('admin.settings.integrations.nimbuspost.check') }}">
                        @csrf
                        <button type="submit" class="btn btn-light-secondary">Check connection</button>
                    </form>
                    <p class="ap-note">The check only reads your list of warehouses. It books nothing and costs nothing.</p>
                @else
                    <p>Shipments can't be booked from orders, and customers see no PIN code check, until these are set in the server's <code>.env</code> file:</p>
                    <p>@foreach ($nimbus['missing'] as $name)<code>{{ $name }}</code>{{ $loop->last ? '' : ', ' }}@endforeach</p>
                    <button type="button" class="btn btn-light-secondary" disabled>Check connection (set it up first)</button>
                @endif
            </section>

            <section class="card">
                <header>
                    <h2>Google Sign-In <small>Customer accounts</small></h2>
                    @if (! $google['enabled'])
                        <x-admin.status-badge status="inactive" label="Off" />
                    @elseif ($google['everyone'])
                        <x-admin.status-badge status="active" label="Open to everyone" />
                    @else
                        <x-admin.status-badge status="pending" label="Testers only" />
                    @endif
                </header>
                <p>{{ $google['credentials'] ? 'Credentials are saved.' : 'No Google credentials are saved.' }} {{ $google['enabled'] && ! $google['everyone'] ? $google['testers'].' test '.($google['testers'] === 1 ? 'account' : 'accounts').' can use it.' : '' }}</p>
                <a class="btn btn-light-secondary" href="{{ route('admin.settings.authentication.google') }}">Open Google settings</a>
            </section>

            <section class="card">
                <header>
                    <h2>Email <small>Password resets and verification</small></h2>
                    @if ($mail['problem'])
                        <x-admin.status-badge status="failed" label="Not sending" />
                    @else
                        <x-admin.status-badge status="pending" label="Set up" />
                    @endif
                </header>
                <p>{{ $mail['problem'] ?? 'A mail server is set. Only a received message proves that delivery works.' }}</p>
                <p class="ap-note">Email is configured in the server's <code>.env</code> file (<code>MAIL_*</code>). To send yourself a test, run <code>php artisan mail:check --to=you@example.com</code> on the server.</p>
            </section>
        </div>
    </main>
</x-admin-layout>
