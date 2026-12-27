<!doctype html>
@php($theme = in_array(auth('admin')->user()?->admin_theme, ['dark', 'system'], true) ? auth('admin')->user()->admin_theme : 'light')
<html lang="en" data-ap-theme="{{ $theme }}" data-bs-theme="{{ $theme === 'dark' ? 'dark' : 'light' }}">
  <head>
    {{-- Before any style is applied, so a dark page never flashes white. --}}
    <script>
      (function (page) {
        var dark = window.matchMedia('(prefers-color-scheme: dark)');
        page.apTheme = function () {
          var chosen = page.getAttribute('data-ap-theme');
          page.setAttribute('data-bs-theme', chosen === 'dark' || (chosen === 'system' && dark.matches) ? 'dark' : 'light');
        };
        page.apTheme();
        dark.addEventListener('change', page.apTheme);
      })(document.documentElement);
    </script>
    <title>{{ filled($title ?? null) ? $title.' · ' : '' }}Cleann Organics admin</title>
    <!-- [Meta] -->
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="description" content="Cleann Organics admin panel." />
    <meta name="robots" content="noindex, nofollow" />
    <!-- [Favicon] icon -->
    <!-- Favicon -->
    <link rel="icon" href="{{ asset('assets/images/favicon.svg') }}" type="image/x-icon" />
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
    <!-- Phosphor Icons -->
    <link rel="stylesheet" href="{{ admin_asset('assets/fonts/phosphor/regular/style.css') }}" />
    <!-- Tabler Icons -->
    <link rel="stylesheet" href="{{ admin_asset('assets/fonts/tabler-icons.min.css') }}" />
    <!-- Template CSS -->
    <link rel="stylesheet" href="{{ admin_asset('assets/css/style.css') }}" id="main-style-link" />
    <link rel="stylesheet" href="{{ admin_asset('assets/css/style-preset.css') }}" />
    <!-- Cleann Organics Admin Design System -->
    <link rel="stylesheet" href="{{ admin_asset('assets/css/admin-custom.css') }}" />
    <link rel="stylesheet" href="{{ admin_asset('assets/css/admin-panel.css') }}" />
</head>