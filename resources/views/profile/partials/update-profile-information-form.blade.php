<div class="sf-panel">
    <h2 class="sf-panel__title">{{ __('Profile Information') }}</h2>
    <div class="sf-panel__body">
        <p class="sf-panel__intro">
            {{ __("Update your account's profile information and email address.") }}
        </p>

        @if (session('status') === 'profile-updated')
            <span class="sf-saved" role="status">{{ __('Saved.') }}</span>
        @endif

        {{-- Kept for the email-verification resend button below; unchanged. --}}
        <form id="send-verification" method="post" action="{{ route('verification.send') }}">
            @csrf
        </form>

        <form method="post" action="{{ route('profile.update') }}">
            @csrf
            @method('patch')

            <div class="contact-form__content">
                <div class="contact-form-input">
                    <label for="name">{{ __('Name') }}</label>
                    <input
                        type="text"
                        id="name"
                        name="name"
                        value="{{ old('name', $user->name) }}"
                        placeholder="{{ __('Name') }}"
                        required
                        autocomplete="name"
                    />
                    @error('name')
                        <span class="sf-field-error" role="alert">{{ $message }}</span>
                    @enderror
                </div>

                <div class="contact-form-input">
                    <label for="email">{{ __('Email') }}</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="{{ old('email', $user->email) }}"
                        placeholder="{{ __('Email') }}"
                        required
                        autocomplete="username"
                    />
                    @error('email')
                        <span class="sf-field-error" role="alert">{{ $message }}</span>
                    @enderror

                    @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                        <p class="font-body--md-400" style="margin-top:8px;">
                            {{ __('Your email address is unverified.') }}
                            <button form="send-verification" type="submit" style="background:none;border:0;padding:0;text-decoration:underline;color:#00B207;cursor:pointer;">
                                {{ __('Click here to re-send the verification email.') }}
                            </button>
                        </p>

                        @if (session('status') === 'verification-link-sent')
                            <span class="sf-saved" role="status">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </span>
                        @endif
                    @endif
                </div>

                <div class="contact-form-input">
                    <label for="phone">{{ __('Phone') }} <span>({{ __('optional') }})</span></label>
                    <input
                        type="text"
                        id="phone"
                        name="phone"
                        value="{{ old('phone', $user->phone) }}"
                        placeholder="{{ __('Phone number') }}"
                        maxlength="20"
                        autocomplete="tel"
                    />
                    @error('phone')
                        <span class="sf-field-error" role="alert">{{ $message }}</span>
                    @enderror
                </div>

                <div class="contact-form-btn">
                    <button class="button button--md" type="submit">{{ __('Save') }}</button>
                </div>
            </div>
        </form>
    </div>
</div>
