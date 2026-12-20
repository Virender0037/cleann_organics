{{-- Deliberately standalone: no database, session, settings or stylesheet, so it renders even when one of those failed. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') | {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; box-sizing: border-box; background: #faf8f3; color: #1c2a1f; font: 17px/1.6 Poppins, system-ui, -apple-system, "Segoe UI", sans-serif; text-align: center; }
        main { max-width: 520px; }
        svg { color: #2c742f; }
        h1 { margin: 16px 0 8px; font-size: clamp(26px, 5vw, 36px); line-height: 1.2; font-weight: 600; }
        p { margin: 0 0 24px; color: #4d5a50; }
        a { display: inline-flex; align-items: center; min-height: 48px; margin: 4px; padding: 0 26px; border: 1px solid #2c742f; border-radius: 999px; background: #2c742f; color: #fff; font-weight: 600; text-decoration: none; }
        a + a { background: transparent; color: #2c742f; }
        a:focus-visible { outline: 3px solid #1d5321; outline-offset: 3px; }
        small { display: block; margin-top: 24px; color: #667168; }
    </style>
</head>
<body>
    <main>
        <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 19c0-9 5-14 15-14 0 10-5 15-13 14"/><path d="M4 21c2-6 6-9 11-11"/></svg>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        @section('links')
            <a href="{{ url('/') }}">Go to the homepage</a><a href="{{ url('/shop') }}">Browse products</a>
        @show
        <small>Error @yield('code')</small>
    </main>
</body>
</html>
