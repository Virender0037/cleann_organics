<x-layouts.app :noindex="true" meta-title="Return items from order #{{ $order->order_number }}">
    <x-frontend.account-page title="Return items" active="orders" :items="[['My account', route('user-dashboard')], ['Orders', route('order-history')], ['#'.$order->order_number, route('orders.show', $order)], ['Return', route('orders.return', $order)]]">
        <p class="sf-account__who"><strong>Order #{{ $order->order_number }}</strong> <span>Choose what you want to send back. We check every request before anything is collected.</span></p>
        <form method="POST" action="{{ route('orders.return.store', $order) }}" enctype="multipart/form-data" class="sf-request contact-form-textarea">
            @csrf
            <ul class="sf-lines sf-lines--review">
                @foreach ($order->items->where('quantity', '>', 0) as $item)
                    @php($rule = $eligibility[$item->id])
                    <li class="sf-line">
                        <span class="sf-line__img"><img src="{{ storage_image_url($item->product?->thumbnailImage()?->image, asset('images/placeholders/product.svg')) }}" {{ image_sizes($item->product?->thumbnailImage()?->image, '64px') }} alt="" width="64" height="64" loading="lazy"></span>
                        <div class="sf-line__text">
                            <h2 class="sf-request__name">{{ $item->product_name }}</h2>
                            @if ($rule['blocked'])
                                <p>{{ $rule['blocked'] }}</p>
                            @else
                                <div class="sf-request__item"><input type="number" id="line-{{ $item->id }}" name="lines[{{ $item->id }}][quantity]" min="0" max="{{ $rule['units'] }}" value="{{ old('lines.'.$item->id.'.quantity', 0) }}" inputmode="numeric"><label for="line-{{ $item->id }}">of {{ $rule['units'] }} to return, until {{ $rule['until']->inStoreTime()->format('d M Y') }}</label></div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @error('lines')<span class="sf-field-error" role="alert">{{ $message }}</span>@enderror
            <label for="return-reason">What is wrong with the items?</label>
            <textarea id="return-reason" name="reason" rows="4" maxlength="1000" required @error('reason') aria-invalid="true" aria-describedby="return-reason-error" @enderror>{{ old('reason') }}</textarea>
            @error('reason')<span class="sf-field-error" id="return-reason-error" role="alert">{{ $message }}</span>@enderror
            <label for="return-photos">Photos (optional)</label>
            <input type="file" id="return-photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="return-photos-help">
            <p class="sf-totals__note" id="return-photos-help">Up to 4 photos, 4 MB each. Only you and our staff can see them.</p>
            @foreach (['photos', 'photos.*'] as $field)@error($field)<span class="sf-field-error" role="alert">{{ $message }}</span>@enderror @endforeach
            <button type="submit" class="button button--lg">Send return request</button>
        </form>
    </x-frontend.account-page>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
