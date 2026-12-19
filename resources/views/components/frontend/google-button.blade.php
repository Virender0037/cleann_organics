@props(['label' => 'Sign in with Google'])
{{--
    "Sign in with Google" for guests. Renders nothing unless Google Sign-In is offered to this visitor
    (GoogleSignInConfig::isOfferedTo(); the route checks the same thing). A plain link, so it works without
    JavaScript; the script adds the loading state and blocks a second click.
--}}
@if (app(\App\Services\Auth\Google\GoogleSignInConfig::class)->isOfferedTo(request()))
    <div class="google-signin">
        <div class="google-signin__divider"><span>or</span></div>
        <a href="{{ route('google.redirect') }}" class="google-btn" rel="nofollow" data-google-button>
            <x-frontend.google-logo />
            <span data-google-label aria-live="polite">{{ $label }}</span>
        </a>
    </div>
    <x-frontend.google-button-script />
@endif
