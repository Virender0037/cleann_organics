{{-- For customers without a password: choosing their Google account again replaces "current password". --}}
<form method="post" action="{{ route('account.google.confirm') }}">
    @csrf
    <p class="font-body--md-400" style="margin-bottom:16px;">
        @if ($googleOffered)
            First, confirm it is you with the Google account connected to your profile.
        @else
            Google Sign-In is not available at the moment. To choose a password, sign out and use "Forget Password" on the sign-in page.
        @endif
    </p>
    @if ($googleOffered)
        <button type="submit" class="google-btn google-btn--inline" data-google-button>
            <x-frontend.google-logo />
            <span data-google-label aria-live="polite">Continue with Google</span>
        </button>
    @endif
</form>
<x-frontend.google-button-script />
