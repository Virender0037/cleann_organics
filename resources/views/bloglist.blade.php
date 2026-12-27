<x-layouts.app meta-title="Blog | Cleann Organics" meta-description="Tips and news from Cleann Organics about cleaning and caring for your home." :canonical-url="route('bloglist')" :noindex="request()->filled('search')">
    <x-frontend.breadcrumb-data :items="[['Blog', route('bloglist')]]" />
    <!-- breedcrumb section start  -->
    <div class="section breedcrumb">
      <div class="breedcrumb__img-wrapper">
        <div class="container">
          <ul class="breedcrumb__content">
            <li><a href="{{ route('home') }}">Home<span>/</span></a></li>
            <li class="active"><a href="{{ route('bloglist') }}">Blog</a></li>
          </ul>
        </div>
      </div>
    </div>
    <!-- breedcrumb section end   -->

    <!-- Blog-list section start  -->
    <section class="blog-list sf-page sf-blog">
      <div class="container">
        <h1 class="sf-page-title">Blog</h1>
        <div class="sf-blog__layout">
          <div class="sf-blog__side"><div>
              
              <div class="blog__sidebar">
                <!-- Search Field  -->
                <div class="blog__sidebar--item">
                  <form action="{{ route('bloglist') }}" method="GET" class="blog__search-field">
                    <input type="text" id="blog-sidebar-search" name="search" value="{{ $search }}" placeholder="Search posts" aria-label="Search posts" />
                    <button type="submit" class="icon" aria-label="Search">
                      <svg
                        width="20"
                        height="20"
                        viewBox="0 0 20 20"
                        fill="none"
                        xmlns="http://www.w3.org/2000/svg"
                      >
                        <path
                          d="M9.80577 17.2971C13.9428 17.2971 17.2966 13.9433 17.2966 9.80626C17.2966 5.66919 13.9428 2.31543 9.80577 2.31543C5.6687 2.31543 2.31494 5.66919 2.31494 9.80626C2.31494 13.9433 5.6687 17.2971 9.80577 17.2971Z"
                          stroke="#1A1A1A"
                          stroke-width="1.5"
                          stroke-linecap="round"
                          stroke-linejoin="round"
                        />
                        <path
                          d="M15.0149 15.4043L17.9516 18.3335"
                          stroke="#1A1A1A"
                          stroke-width="1.5"
                          stroke-linecap="round"
                          stroke-linejoin="round"
                        />
                      </svg>
                    </button>
                  </form>
                </div>
                <!-- Top Categories  -->
                @if ($categories->isNotEmpty())
                  <div class="blog__sidebar--item">
                    <h5 class="font-body--xxl-500">Top Categories</h5>
                    <div class="blog__top-categories">
                      @foreach ($categories as $category)
                        <a href="{{ route('bloglist', ['category' => $category->slug]) }}" class="blog__top-categories-item">
                          <p class="font-body--md-400">{{ $category->name }}</p>
                          <p class="font-body--md-400 number">({{ $category->blogs_count }})</p>
                        </a>
                      @endforeach
                    </div>
                  </div>
                @endif
                <!-- Popular Tags  -->
                @if ($tags->isNotEmpty())
                  <div class="blog__sidebar--item">
                    <h5 class="font-body--xxl-500">Popular tags</h5>
                    <div class="blog__popular-tags">
                      @foreach ($tags as $tag)
                        <a href="{{ route('bloglist', ['tag' => $tag->slug]) }}">
                          <span class="blog__popular-tags-item {{ request('tag') === $tag->slug ? 'active' : '' }}">{{ $tag->name }}</span>
                        </a>
                      @endforeach
                    </div>
                  </div>
                @endif

                <!-- Recent Added Products  -->
                @if ($recentBlogs->isNotEmpty())
                  <div class="blog__sidebar--item">
                    <h5 class="font-body--xxl-500">Recently Added</h5>
                    <div class="blog__recent-product">
                      @foreach ($recentBlogs as $recent)
                        <a
                          href="{{ route('singleblog', $recent->slug) }}"
                          class="blog__recent-product__item"
                        >
                          <div class="blog__recent-product__img-wrapper">
                            <img
                              src="{{ storage_image_url($recent->featured_image, asset('images/blogs/blog-recent-1.png')) }}"
                              {{ image_sizes($recent->featured_image, '100px') }}
                              alt="{{ $recent->title }}" loading="lazy"
                            />
                          </div>
                          <div class="blog__recent-product__item-info">
                            <h5 class="font-body--lg-500">
                              {{ Str::limit($recent->title, 55) }}
                            </h5>
                            <div class="date">
                              <span class="icon">
                                <svg
                                  width="18"
                                  height="19"
                                  viewBox="0 0 18 19"
                                  fill="none"
                                  xmlns="http://www.w3.org/2000/svg"
                                >
                                  <path
                                    d="M14.25 3.5H3.75C2.92157 3.5 2.25 4.17157 2.25 5V15.5C2.25 16.3284 2.92157 17 3.75 17H14.25C15.0784 17 15.75 16.3284 15.75 15.5V5C15.75 4.17157 15.0784 3.5 14.25 3.5Z"
                                    stroke="#00B307"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                  />
                                  <path
                                    d="M12 2V5"
                                    stroke="#00B307"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                  />
                                  <path
                                    d="M6 2V5"
                                    stroke="#00B307"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                  />
                                  <path
                                    d="M2.25 8H15.75"
                                    stroke="#00B307"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                  />
                                </svg>
                              </span>
                              <p>{{ $recent->published_at?->inStoreTime()->format('M d, Y') ?? $recent->created_at->inStoreTime()->format('M d, Y') }}</p>
                            </div>
                          </div>
                        </a>
                      @endforeach
                    </div>
                  </div>
                @endif
              </div>
            </div>
          </div>
          <div class="sf-blog__main">
            <div class="sf-blog__bar">
              <p>{{ $blogs->total() }} {{ Str::plural('post', $blogs->total()) }}@if ($search) for “{{ $search }}”@endif @if ($search || request()->hasAny(['category', 'tag']))<a href="{{ route('bloglist') }}">Show all</a>@endif</p>
              <form action="{{ route('bloglist') }}" method="GET">
                @foreach (['search', 'category', 'tag'] as $keep)
                  @if (is_string(request($keep)) && request($keep) !== '')<input type="hidden" name="{{ $keep }}" value="{{ request($keep) }}">@endif
                @endforeach
                <label for="sort">Sort by</label>
                <select id="sort" name="sort" onchange="this.form.requestSubmit()">
                  <option value="latest">Newest first</option>
                  <option value="oldest" @selected(request('sort') === 'oldest')>Oldest first</option>
                </select>
              </form>
            </div>
            @if ($blogs->isEmpty())
              <div class="sf-empty">
                <p>@if ($search) No blog posts match "{{ $search }}". @else No blog posts have been published yet. Check back soon! @endif</p>
              </div>
            @else
              <div class="sf-blog__grid">
                @foreach ($blogs as $blog)
                  <x-frontend.blog-card :blog="$blog" />
                @endforeach
              </div>
            @endif
            <!-- Pagination   -->
            {{ $blogs->onEachSide(2)->links('vendor.pagination.shop') }}
          </div>
        </div>
      </div>
    </section>
    <!-- Blog-list section  end  -->



    <!-- Shopping Cart sidebar  start  -->

    <!-- Shopping Cart sidebar  end -->

    <!-- Scripts Content Goes Here -->
    <script src="{{ asset('lib/js/jquery.min.js') }}"></script>
    <script src="{{ asset('lib/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ admin_asset('js/main.js') }}"></script>
</x-layouts.app>
