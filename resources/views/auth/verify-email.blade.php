<x-layouts.app>
    <!-- breedcrumb section start  -->
    <div class="section breedcrumb">
      <div class="breedcrumb__img-wrapper">
        <div class="container">
          <ul class="breedcrumb__content">
            <li><a href="{{ route('home') }}">Home<span>/</span></a></li>
            <li class="active"><a href="#">Verify Email</a></li>
          </ul>
        </div>
      </div>
    </div>
    <!-- breedcrumb section end   -->

    <!-- Verify Email Section Start  -->
    <section class="sign-in section section--xl">
      <div class="container">
        <div class="form-wrapper">
          <h1 class="font-title--sm">Verify Your Email</h1>

          <p class="font-body--md-400" style="color:#666666;text-align:center;margin-bottom:24px;">
            {{ __('Thanks for signing up! Before getting started, could you verify your email address by clicking on the link we just emailed to you? If you didn\'t receive the email, we will gladly send you another.') }}
          </p>

          @if (session('status') == 'verification-link-sent')
            <p class="sf-form-ok" role="status">
              {{ __('A new verification link has been sent to the email address you provided during registration.') }}
            </p>
          @endif

          <div style="display:flex;align-items:center;justify-content:space-between;gap:16px;">
            <form method="POST" action="{{ route('verification.send') }}">
              @csrf
              <button class="button button--md" type="submit">{{ __('Resend Verification Email') }}</button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
              @csrf
              <button type="submit" class="button button--md button--disable">{{ __('Log Out') }}</button>
            </form>
          </div>
        </div>
      </div>
    </section>
    <!-- Verify Email Section end  -->

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/swiper-bundle.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
