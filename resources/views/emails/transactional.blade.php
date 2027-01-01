@php
    $templates = app(\App\Services\Notifications\NotificationTemplates::class);
    $shop = $templates->siteName();
    $support = $templates->supportEmail();
    $phone = \App\Models\Setting::cached('general')['company_phone'] ?? null;
    $logo = \App\Models\Setting::cached('general')['logo'] ?? null;
    $logoUrl = $logo && \Illuminate\Support\Facades\Storage::disk('public')->exists($logo) ? url(\Illuminate\Support\Facades\Storage::url($logo)) : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f6f3;color:#1a1a1a;font-family:Arial,Helvetica,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f6f3;">
    <tr><td align="center" style="padding:24px 12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #dfe7df;border-radius:8px;">
            <tr><td style="padding:24px 28px;border-bottom:3px solid #2c742f;">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $shop }}" height="40" style="display:block;height:40px;width:auto;max-width:100%;border:0;">
                @else
                    <strong style="font-size:20px;color:#2c742f;">{{ $shop }}</strong>
                @endif
            </td></tr>
            <tr><td style="padding:28px;font-size:16px;line-height:1.6;word-break:break-word;">
                <h1 style="margin:0 0 16px;font-size:20px;line-height:1.35;">{{ $title }}</h1>
                @foreach (preg_split('/\R{2,}/', trim($body)) as $paragraph)
                    <p style="margin:0 0 16px;">{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
                @if ($details ?? null)
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 16px;border:1px solid #dfe7df;border-radius:6px;font-size:14px;line-height:1.5;">
                        @foreach ($details['items'] as [$label, $value])
                            <tr><td style="padding:10px 14px;border-bottom:1px solid #eef3ee;">{{ $label }}</td><td align="right" style="padding:10px 14px;border-bottom:1px solid #eef3ee;white-space:nowrap;vertical-align:top;">{{ $value }}</td></tr>
                        @endforeach
                        @foreach ($details['totals'] as [$label, $value])
                            <tr><td style="padding:6px 14px;background:#f3f6f3;{{ $label === 'Total' ? 'font-weight:bold;' : '' }}">{{ $label }}</td><td align="right" style="padding:6px 14px;background:#f3f6f3;{{ $label === 'Total' ? 'font-weight:bold;' : '' }}">{{ $value }}</td></tr>
                        @endforeach
                    </table>
                    @if ($details['address'])
                        <p style="margin:0 0 16px;font-size:14px;"><strong>Delivery address</strong><br>{!! nl2br(e($details['address'])) !!}</p>
                    @endif
                @endif
                @if ($actionLabel && $actionUrl)
                    <p style="margin:24px 0;"><a href="{{ $actionUrl }}" style="display:inline-block;background:#2c742f;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:6px;">{{ $actionLabel }}</a></p>
                @endif
                @if ($footnote)
                    <p style="margin:0;font-size:14px;color:#555555;">{{ $footnote }}</p>
                @endif
            </td></tr>
            <tr><td style="padding:18px 28px;border-top:1px solid #dfe7df;font-size:13px;line-height:1.5;color:#555555;">
                <strong style="color:#1a1a1a;">{{ $shop }}</strong> · <a href="{{ url('/') }}" style="color:#2c742f;">{{ parse_url(url('/'), PHP_URL_HOST) }}</a><br>
                Questions? <a href="mailto:{{ $support }}" style="color:#2c742f;">{{ $support }}</a>@if ($phone) · <span style="white-space:nowrap;">{{ $phone }}</span>@endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
