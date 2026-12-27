<x-layouts.app meta-title="Frequently asked questions | Cleann Organics" meta-description="Answers about products, orders, payment, delivery and returns at Cleann Organics." :canonical-url="route('faq')">
    <x-frontend.breadcrumb-data :items="[['FAQ', route('faq')]]" />
    <!-- breedcrumb section start  -->
    <section class="section breedcrumb">
      <div class="breedcrumb__img-wrapper">
        <div class="container">
          <ul class="breedcrumb__content">
            <li><a href="{{ route('home') }}">Home<span>/</span></a></li>
            <li class="active"><a href="{{ route('faq') }}">FAQ</a></li>
          </ul>
        </div>
      </div>
    </section>
    <!-- breedcrumb section end   -->

    <section class="section section--xl faq">
      <div class="container">
        <div class="row faq__content">
          <div class="col-lg-6 order-lg-0 order-1">
            <div class="faq__accordion">
              <h1 class="font-title--xl">Frequently asked questions</h1>

              @if ($faqs->isEmpty())
                <div class="faq__empty-state">No FAQs are available at the moment.</div>
              @else
                <div class="faq__toolbar">
                  <div class="faq__search-field">
                    <span class="icon">
                      <svg width="18" height="18" viewBox="0 0 18 18" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="8" cy="8" r="6.25" stroke="#808080" stroke-width="1.5" />
                        <path d="M16 16L12.5 12.5" stroke="#808080" stroke-width="1.5" stroke-linecap="round" />
                      </svg>
                    </span>
                    <input type="text" id="faqSearchInput" aria-label="Search FAQs" placeholder="Search FAQs..." autocomplete="off">
                  </div>

                  <div class="faq__filters" id="faqFilters">
                    <button type="button" class="faq__filter-btn button active" data-topic="all">All</button>
                    @foreach ($topics as $topic)
                      <button type="button" class="faq__filter-btn button button--outline" data-topic="{{ $topic }}">{{ $topic }}</button>
                    @endforeach
                  </div>

                  <p class="faq__count" id="faqCount"></p>
                </div>

                <div class="accordion" id="faq-accordion">
                  @foreach ($faqs as $index => $faq)
                    <div class="accordion-item faq__item" data-topic="{{ $faq->topic ?? '' }}" data-search="{{ Str::lower($faq->question.' '.$faq->answer) }}">
                      <h2 class="accordion-header" id="faq-heading-{{ $faq->id }}">
                        <button
                          class="accordion-button @if ($index !== 0) collapsed @endif"
                          type="button"
                          data-bs-toggle="collapse"
                          data-bs-target="#faq-collapse-{{ $faq->id }}"
                          aria-expanded="{{ $index === 0 ? 'true' : 'false' }}"
                          aria-controls="faq-collapse-{{ $faq->id }}"
                        >
                          {{ $faq->question }}
                          <span class="icon">
                            <svg
                              width="32"
                              height="32"
                              viewBox="0 0 32 32"
                              fill="none"
                              xmlns="http://www.w3.org/2000/svg"
                            >
                              <rect
                                width="32"
                                height="32"
                                rx="16"
                                fill="currentColor"
                              />
                              <path
                                d="M12.0001 16H20.0001M16.0001 12V20V12Z"
                                stroke="#1A1A1A"
                                stroke-width="1.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                              />
                            </svg>
                          </span>
                        </button>
                      </h2>
                      <div
                        id="faq-collapse-{{ $faq->id }}"
                        class="accordion-collapse collapse @if ($index === 0) show @endif"
                        aria-labelledby="faq-heading-{{ $faq->id }}"
                        data-bs-parent="#faq-accordion"
                      >
                        <div class="accordion-body">{{ $faq->answer }}</div>
                      </div>
                    </div>
                  @endforeach
                </div>

                <div class="faq__empty-state" id="faqNoTopicResults" hidden>No FAQs found for this topic.</div>
                <div class="faq__empty-state" id="faqNoSearchResults" hidden>No FAQs matched your search.</div>
              @endif
            </div>
          </div>
          <div class="col-lg-6 order-lg-0 order-2">
            <div class="faq__img-wrapper">
              {{-- Admin → Settings → General → FAQ Page Image; the frame keeps the same 4:5 area whatever is uploaded. --}}
              <div class="faq__img-frame">
                <img src="{{ $faqImage }}" {{ image_sizes($faqImagePath ?? null, '(max-width: 991px) 92vw, 500px') }} alt="Fresh organic produce" width="800" height="1000" loading="lazy" decoding="async" />
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/swiper-bundle.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
    <script src="{{ asset('js/faq-filter.js') }}"></script>
</x-layouts.app>
