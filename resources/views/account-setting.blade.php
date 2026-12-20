<x-layouts.app :noindex="true" meta-title="Account settings">
    <x-frontend.account-page title="Account Settings" active="settings" :items="[['My account', route('user-dashboard')], ['Account settings', route('account-setting')]]">
        @include('profile.partials.update-profile-information-form')

              @include('profile.partials.update-password-form')

              @include('profile.partials.google-account')

              <!-- My Addresses (Phase I — CRUD unchanged, surfaced here for Phase J) -->
              <div class="sf-panel" id="addresses">
                <h2 class="sf-panel__title">My Addresses</h2>
                <div class="sf-panel__body">
                  @php
                      // Address forms and the profile form share the default
                      // error bag on this page; these keys only ever come
                      // from an address form, so a failed profile/password
                      // save doesn't light this section up.
                      $addressFailed = collect(['type', 'address_line_1', 'address_line_2', 'pincode'])
                          ->contains(fn ($k) => $errors->has($k));
                  @endphp
                  @if ($addressFailed)
                    <div style="margin-bottom:16px;">
                      @foreach ($errors->all() as $error)
                        <p class="font-body--md-400" style="color:#EA4B48;">{{ $error }}</p>
                      @endforeach
                    </div>
                  @endif
                  @forelse ($addresses as $savedAddress)
                    <div class="sf-address">
                      <div class="sf-address__top">
                        <div>
                          <p class="font-body--md-500">
                            {{ $savedAddress->name }}
                            <span class="font-body--md-400" >({{ ucfirst($savedAddress->type) }})</span>
                            @if ($savedAddress->is_default)
                              <span class="font-body--md-400" >&middot; Default</span>
                            @endif
                          </p>
                          <p class="font-body--md-400">
                            {{ $savedAddress->address_line_1 }}@if ($savedAddress->address_line_2), {{ $savedAddress->address_line_2 }}@endif,
                            {{ $savedAddress->city }}, {{ $savedAddress->state }} {{ $savedAddress->pincode }}, {{ $savedAddress->country }}
                          </p>
                          <p class="font-body--md-400">{{ $savedAddress->phone }}</p>
                        </div>
                        <form action="{{ route('addresses.destroy', $savedAddress) }}" method="POST" data-confirm="Delete this address?" data-confirm-button="Delete" class="sf-address__delete">
                          @csrf
                          @method('DELETE')
                          <button type="submit" class="sf-textbtn" aria-label="Delete the address for {{ $savedAddress->name }}">Delete</button>
                        </form>
                      </div>
                      <details class="sf-add">
                        <summary>Edit this address</summary>
                        <form action="{{ route('addresses.update', $savedAddress) }}" method="POST" style="margin-top:16px;">
                          @csrf
                          @method('PUT')
                          @include('partials.address-fields', ['address' => $savedAddress, 'prefix' => 'edit-'.$savedAddress->id])
                          <div class="contact-form-btn">
                            <button class="button button--md" type="submit">Save Address</button>
                          </div>
                        </form>
                      </details>
                    </div>
                  @empty
                    <p class="font-body--md-400" style="margin-bottom:16px;">You haven't saved any addresses yet.</p>
                  @endforelse

                  <details class="sf-add" @if ($addresses->isEmpty()) open @endif>
                    <summary>Add a new address</summary>
                    <form action="{{ route('addresses.store') }}" method="POST" style="margin-top:16px;">
                      @csrf
                      @include('partials.address-fields', ['address' => null, 'prefix' => 'new'])
                      <div class="contact-form-btn">
                        <button class="button button--md" type="submit">Save Address</button>
                      </div>
                    </form>
                  </details>
                </div>
              </div>

              @include('profile.partials.delete-user-form')
    </x-frontend.account-page>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
