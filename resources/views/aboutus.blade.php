@php
    // The text comes from Admin → Pages → About Us. The built-in text is kept only for a page without a real text yet.
    $text = app(\App\Services\Storefront\StorefrontSettings::class)->fillTokens((string) $page->content);
    $blocks = mb_strlen($text) > 200 && ! preg_match('/placeholder/i', $text) ? \App\Support\TextBlocks::parse($text) : [];
    $split = collect($blocks)->search(fn ($block) => $block['type'] !== 'paragraph');
    $intro = $split === false ? $blocks : array_slice($blocks, 0, $split);
    $more = $split === false ? [] : array_slice($blocks, $split);
@endphp
<x-layouts.app
    :meta-title="$page->meta_title ?: $page->title.' | Cleann Organics'"
    :meta-description="$page->meta_description"
    :canonical-url="$page->canonical_url">
    <x-frontend.breadcrumb-data :items="[['About', route('aboutus')]]" />
        <h1 class="visually-hidden">{{ $page->title }}</h1>
        <!-- breedcrumb section start  -->
        <div class="section breedcrumb">
            <div class="breedcrumb__img-wrapper">
                <div class="container">
                    <ul class="breedcrumb__content">
                        <li><a href="{{ route('home') }}">Home<span>/</span></a></li>
                        <li class="active"><a href="{{ route('aboutus') }}">About</a></li>
                    </ul>
                </div>
            </div>
        </div>
        <!-- breedcrumb section end   -->

        <!-- Hero Section start  -->
        <section class="hero section--xl section">
            <div class="container">
                <div class="row hero__content">
                    <div class="col-lg-9 col-xl-8 mx-auto about-story">
                        <div class="hero__text-content">
                            <h5>
                               Where Nature Meets Your Home
                            </h5>
                            @if ($blocks)
                                @foreach ($intro as $block)<p class="info reading-text">{{ $block['text'] }}</p>@endforeach
                            @else
                            <p class="info reading-text">
                                At Cleann Organics, we believe that the products you use every day should be as pure and honest as the values you live by. Founded in 2022 by Himanshu Garg, Cleann Organics was born from a simple but powerful realisation — most household and personal care products on the market are filled with harsh chemicals, synthetic fragrances, and toxic ingredients that silently harm our families, our homes, and our planet.
                            </p>
                            <p class="info reading-text">
                                We set out to change that.
                            </p>
                            <p class="info reading-text">
                                Inspired by the wisdom of Ayurveda, the power of bio-enzymes, and an unwavering commitment to sustainability, we created a range of products that are 100% natural, plant-based, and completely safe for the people you love and the world you live in.
                            </p>
                            <p class="info reading-text">
                                Today, Cleann Organics proudly offers a thoughtfully curated range of organic home cleaning and personal care products — from bio-enzyme floor cleaners and Ayurvedic dental care to plastic-free alternatives for everyday living.
                            </p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <!-- Hero Section End  -->

        <x-frontend.home-benefits :items="$benefits" :threshold="$freeShippingLabel" />

        <!-- Hero Three  Section start  -->
        <section class="hero section--xl section">
            <div class="container">
                <div class="row hero__content">
                    <div class="col-lg-9 col-xl-8 mx-auto about-story">
                        <div class="hero__text-content">
                            @if ($blocks)
                                @foreach ($more as $block)
                                    @if ($block['type'] === 'heading')
                                        <h6>{{ $block['text'] }}</h6>
                                    @elseif ($block['type'] === 'list')
                                        <ul class="hero__list-info">
                                            @foreach ($block['items'] as $item)<li><span class="icon"><svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><rect opacity="0.1" width="20" height="20" rx="10" fill="#00B307" /><path d="M14.4168 7.125L8.68766 12.8542L6.0835 10.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" /></svg></span><p>{{ $item }}</p></li>@endforeach
                                        </ul>
                                    @else
                                        <p class="info--two reading-text">{{ $block['text'] }}</p>
                                    @endif
                                @endforeach
                            @else
                            <h6>
                                OUR PROMISE TO YOU:
                            </h6>
                            <ul class="hero__list-info">
                                <li>
                                    <span class="icon">
                                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect opacity="0.1" width="20" height="20" rx="10" fill="#00B307" />
                                            <path d="M14.4168 7.125L8.68766 12.8542L6.0835 10.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <p>No harsh chemicals. No synthetic dyes. No toxic additives.</p>
                                </li>
                                <li>
                                    <span class="icon">
                                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect opacity="0.1" width="20" height="20" rx="10" fill="#00B307" />
                                            <path d="M14.4168 7.125L8.68766 12.8542L6.0835 10.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <p>100% natural, plant-based &amp; Ayurvedic ingredients.</p>
                                </li>
                                <li>
                                    <span class="icon">
                                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect opacity="0.1" width="20" height="20" rx="10" fill="#00B307" />
                                            <path d="M14.4168 7.125L8.68766 12.8542L6.0835 10.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <p>Eco-friendly, biodegradable &amp; sustainably sourced.</p>
                                </li>
                                <li>
                                    <span class="icon">
                                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect opacity="0.1" width="20" height="20" rx="10" fill="#00B307" />
                                            <path d="M14.4168 7.125L8.68766 12.8542L6.0835 10.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <p>Safe for your family, children, pets &amp; the environment.</p>
                                </li>
                                <li>
                                    <span class="icon">
                                        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect opacity="0.1" width="20" height="20" rx="10" fill="#00B307" />
                                            <path d="M14.4168 7.125L8.68766 12.8542L6.0835 10.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                        </svg>
                                    </span>
                                    <p>Made in India — with love and purpose.</p>
                                </li>
                            </ul>
                            <p class="info--two reading-text">
                                At Cleann Organics, we are not just selling products. We are building a movement — one household at a time — towards a cleaner, greener, and healthier India. Join us on this journey.
                            </p>
                            @endif
                            <a href="{{ route('shop') }}" class="button button--md">
                                Shop now
                                <span>
                                    <svg width="17" height="15" viewBox="0 0 17 15" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M16 7.50049H1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                                        <path d="M9.95001 1.47559L16 7.49959L9.95001 13.5246" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                                    </svg>
                                </span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <!-- Hero Three  Section End  -->

        <!-- Members Section Start  -->
        @if ($teamMembers->isNotEmpty())
        <section class="members members--two section section--lg">
            <div class="container">
                <div class="section__head section__head--one justify-content-center">
                    <h2 class="section--title-one font-title--xl">Meet Our Team</h2>
                </div>
                <div class="row justify-content-center about-team">
                    @foreach ($teamMembers as $member)
                        <div class="col-xl-3 col-lg-4 col-sm-6 mb-4">
                            <div class="cards-mb">
                                <div class="cards-mb__img-wrapper">
                                    <img src="{{ storage_image_url($member->image, asset('images/user/img-01.png')) }}" {{ image_sizes($member->image, '(max-width: 767px) 90vw, 320px') }} alt="{{ $member->name }}" loading="lazy" style="max-width:100%;" />
                                    <div class="cards-mb__img-wrapper--social">
                                        @if ($member->facebook_url)
                                            <span><a href="{{ $member->facebook_url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $member->name }} on Facebook"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg></a></span>
                                        @endif
                                        @if ($member->twitter_url)
                                            <span><a href="{{ $member->twitter_url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $member->name }} on X / Twitter"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4l16 16M20 4L4 20"/></svg></a></span>
                                        @endif
                                        @if ($member->instagram_url)
                                            <span><a href="{{ $member->instagram_url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $member->name }} on Instagram"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor"/></svg></a></span>
                                        @endif
                                        @if ($member->linkedin_url)
                                            <span><a href="{{ $member->linkedin_url }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $member->name }} on LinkedIn"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9v11M6 4v1M11 20v-7a3 3 0 0 1 6 0v7M11 11v9"/></svg></a></span>
                                        @endif
                                    </div>
                                </div>
                                <div class="cards-mb__designation">
                                    <h5 class="font-body--xl-500">{{ $member->name }}</h5>
                                    @if ($member->designation)<span class="font-body--md-400">{{ $member->designation }}</span>@endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
        @endif
        <!-- Members Section End   -->

        <!--  Testimonial start  -->
        <section class="testimonial testimonial--five section section--gray-0 section--xxl">
            <div class="container">
                <div class="section__head">
                    <h2 class="section--title-one font-title--xl">Client Testimonials</h2>
                    <div class="arrows">
                        <button class="arrows__btn swiper-button--prev">
                            <svg width="17" height="14" viewBox="0 0 17 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M1.25 7.22607H16.25" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                <path d="M7.30005 1.20117L1.25005 7.22517L7.30005 13.2502" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
                            </svg>
                        </button>
                        <button class="arrows__btn swiper-button--next">
                            <svg width="17" height="15" viewBox="0 0 17 15" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M16 7.50049H1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                                <path d="M9.95001 1.47559L16 7.49959L9.95001 13.5246" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </div>
                </div>
                <x-frontend.testimonials />
            </div>
        </section>
        <!--  Testimonial end  -->

        <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
        <script src="{{ asset('lib/js/swiper-bundle.min.js') }}"></script>
        <script src="{{ admin_asset('js/main.js') }}"></script>
        <script src="{{ admin_asset('js/home1.js') }}"></script>{{-- lays out the benefits strip --}}
</x-layouts.app>

