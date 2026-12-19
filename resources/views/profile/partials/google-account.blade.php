{{-- Connect / disconnect Google. Shown while Google Sign-In is offered, and always to customers already connected. --}}
@if ($googleOffered || $googleLinked)
<div class="dashboard__content-card" id="google-account">
    <div class="dashboard__content-card-header">
        <h5 class="font-body--xxl-500">Google Account</h5>
    </div>
    <div class="dashboard__content-card-body">
        <p class="font-body--md-400" style="color:#666666;margin-bottom:24px;">
            @if (! $googleLinked)
                Connect your Google account to sign in without typing your password. This is optional.
            @elseif ($user->hasPassword())
                Your Google account is connected. You can sign in with Google or with your password.
            @else
                Your Google account is connected and is how you sign in. To disconnect it, set a password above first.
            @endif
        </p>

        @if (! $googleLinked || $user->hasPassword())
            <form method="post" action="{{ $googleLinked ? route('account.google.disconnect') : route('account.google.connect') }}">
                @csrf
                @if ($googleLinked)
                    @method('delete')
                @endif
                <div class="contact-form__content">
                    <div class="contact-form-input">
                        <label for="google_current_password">Current Password</label>
                        <input type="password" id="google_current_password" name="current_password" placeholder="Current Password" autocomplete="current-password" required />
                        @foreach ($errors->googleAccount->get('current_password') as $message)
                            <span style="color:#EA4B48;font-size:12px;">{{ $message }}</span>
                        @endforeach
                    </div>
                    <div class="contact-form-btn">
                        @if ($googleLinked)
                            <button class="button button--md" type="submit">Disconnect Google</button>
                        @else
                            <button class="google-btn google-btn--inline" type="submit" data-google-button>
                                <x-frontend.google-logo />
                                <span data-google-label aria-live="polite">Continue with Google</span>
                            </button>
                            <x-frontend.google-button-script />
                        @endif
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>
@endif
