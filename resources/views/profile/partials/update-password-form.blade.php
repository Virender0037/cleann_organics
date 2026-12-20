<div class="sf-panel">
    <h2 class="sf-panel__title">{{ $user->hasPassword() ? __('Update Password') : __('Set a Password') }}</h2>
    <div class="sf-panel__body">
        <p class="sf-panel__intro">
            @if ($user->hasPassword())
                {{ __('Ensure your account is using a long, random password to stay secure.') }}
            @else
                {{ __('You sign in with Google. If you also set a password, you can sign in with your email address too.') }}
            @endif
        </p>

        @if (session('status') === 'password-updated')
            <span class="sf-saved" role="status">{{ __('Saved.') }}</span>
        @endif

        @if (! $user->hasPassword() && ! $googleConfirmed)
            @include('profile.partials.google-confirm')
        @else
        <form method="post" action="{{ route('password.update') }}">
            @csrf
            @method('put')

            <div class="contact-form__content">
                @if ($user->hasPassword())
                <div class="contact-form-input">
                    <label for="update_password_current_password">{{ __('Current Password') }}</label>
                    <input
                        type="password"
                        id="update_password_current_password"
                        name="current_password"
                        placeholder="{{ __('Current Password') }}"
                        autocomplete="current-password"
                    />
                    @foreach ($errors->updatePassword->get('current_password') as $message)
                        <span class="sf-field-error" role="alert">{{ $message }}</span>
                    @endforeach
                </div>
                @endif

                <div class="contact-form-input">
                    <label for="update_password_password">{{ __('New Password') }}</label>
                    <input
                        type="password"
                        id="update_password_password"
                        name="password"
                        placeholder="{{ __('New Password') }}"
                        autocomplete="new-password"
                    />
                    @foreach ($errors->updatePassword->get('password') as $message)
                        <span class="sf-field-error" role="alert">{{ $message }}</span>
                    @endforeach
                </div>

                <div class="contact-form-input">
                    <label for="update_password_password_confirmation">{{ __('Confirm Password') }}</label>
                    <input
                        type="password"
                        id="update_password_password_confirmation"
                        name="password_confirmation"
                        placeholder="{{ __('Confirm Password') }}"
                        autocomplete="new-password"
                    />
                    @foreach ($errors->updatePassword->get('password_confirmation') as $message)
                        <span class="sf-field-error" role="alert">{{ $message }}</span>
                    @endforeach
                </div>

                <div class="contact-form-btn">
                    <button class="button button--md" type="submit">{{ __('Save') }}</button>
                </div>
            </div>
        </form>
        @endif
    </div>
</div>
