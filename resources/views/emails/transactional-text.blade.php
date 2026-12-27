{!! $title !!}

{!! $body !!}
@if ($actionLabel && $actionUrl)

{!! $actionLabel !!}: {!! $actionUrl !!}
@endif
@if ($footnote)

{!! $footnote !!}
@endif

{!! app(\App\Services\Notifications\NotificationTemplates::class)->siteName() !!}
