{!! $title !!}

{!! $body !!}
@if ($details ?? null)

@foreach ($details['items'] as [$label, $value])
{!! $label !!}: {!! $value !!}
@endforeach
@foreach ($details['totals'] as [$label, $value])
{!! $label !!}: {!! $value !!}
@endforeach
@if ($details['address'])

Delivery address:
{!! $details['address'] !!}
@endif
@endif
@if ($actionLabel && $actionUrl)

{!! $actionLabel !!}: {!! $actionUrl !!}
@endif
@if ($footnote)

{!! $footnote !!}
@endif

{!! app(\App\Services\Notifications\NotificationTemplates::class)->siteName() !!} · {!! url('/') !!}
Questions? {!! app(\App\Services\Notifications\NotificationTemplates::class)->supportEmail() !!}
