<x-layouts.app :noindex="true" meta-title="Connect your Google account">
    <!-- breedcrumb section start  -->
    <div class="section breedcrumb">
      <div class="breedcrumb__img-wrapper">
        <img src="{{ asset('images/banner/breedcrumb.jpg') }}" alt="breedcrumb">
        <div class="container">
          <ul class="breedcrumb__content">
            <li>
              <a href="{{ route('home') }}">
                <svg width="18" height="19" viewBox="0 0 18 19" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path
                    d="M1 8L9 1L17 8V18H12V14C12 13.2044 11.6839 12.4413 11.1213 11.8787C10.5587 11.3161 9.79565 11 9 11C8.20435 11 7.44129 11.3161 6.87868 11.8787C6.31607 12.4413 6 13.2044 6 14V18H1V8Z"
                    stroke="#808080" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <span> > </span>
              </a>
            </li>
            <li><a href="{{ route('sign-in') }}">Sign in<span> > </span></a></li>
            <li class="active"><a href="{{ route('google.link') }}">Connect Google</a></li>
          </ul>
        </div>
      </div>
    </div>
    <!-- breedcrumb section end   -->

    <section class="sign-in section section--xl">
      <div class="container">
        <div class="form-wrapper">
          <h1 class="font-title--sm" style="text-align:center;margin-bottom:20px;">Connect Google</h1>
          <p class="font-body--md-400 google-link__email" style="color:#666666;text-align:center;margin-bottom:24px;">
            You already have an account with <strong>{{ $email }}</strong>. Enter its password once to connect your Google account. Your orders, addresses and wishlist stay as they are.
          </p>

          <form action="{{ route('google.link.store') }}" method="POST">
            @csrf
            {{-- Lets password managers offer the right password. The server uses the address from the session. --}}
            <input type="text" name="username" value="{{ $email }}" autocomplete="username" readonly hidden />
            <div class="form-input @error('password') error @enderror">
              <label for="password" class="visually-hidden">Password</label>
              <input type="password" name="password" id="password" placeholder="Password" required autofocus autocomplete="current-password"
                     @error('password') aria-invalid="true" aria-describedby="password-error" @enderror />
              <button type="button" class="icon icon-eye" aria-label="Show password" onclick="showPassword('password',this)">
                <svg width="20" height="21" viewBox="0 0 20 21" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <path d="M1.66663 10.5003C1.66663 10.5003 4.69663 4.66699 9.99996 4.66699C15.3033 4.66699 18.3333 10.5003 18.3333 10.5003C18.3333 10.5003 15.3033 16.3337 9.99996 16.3337C4.69663 16.3337 1.66663 10.5003 1.66663 10.5003Z"
                    stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                  <path d="M10 13C10.663 13 11.2989 12.7366 11.7678 12.2678C12.2366 11.7989 12.5 11.163 12.5 10.5C12.5 9.83696 12.2366 9.20107 11.7678 8.73223C11.2989 8.26339 10.663 8 10 8C9.33696 8 8.70107 8.26339 8.23223 8.73223C7.76339 9.20107 7.5 9.83696 7.5 10.5C7.5 11.163 7.76339 11.7989 8.23223 12.2678C8.70107 12.7366 9.33696 13 10 13V13Z"
                    stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </button>
            </div>
            @error('password')
              <span id="password-error" role="alert" style="color:#EA4B48;font-size:12px;">{{ $message }}</span>
            @enderror
            <div class="form-button">
              <button class="button button--md w-100" type="submit">Connect and sign in</button>
            </div>
            <div class="form-register" style="text-transform:none;">
              Don't know the password? <a href="{{ route('password.request') }}">Reset it</a>, then sign in with Google again.
            </div>
            <div class="form-register" style="text-transform:none;margin-top:8px;">
              <a href="{{ route('sign-in') }}">Back to sign in</a>
            </div>
          </form>
        </div>
      </div>
    </section>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/swiper-bundle.min.js') }}"></script>
    <script src="{{ asset('lib/js/bvselect.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
