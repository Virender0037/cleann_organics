{{-- Shell of every account page: breadcrumb, title, account menu. `actions` sits beside the title. --}}
@props(['title', 'active' => null, 'items' => [], 'actions' => null])
<x-frontend.breadcrumb :items="$items" />
<section class="sf-page">
    <div class="container">
        <div class="sf-account">
            <x-account-nav :active="$active" />
            <div class="sf-account__main">
                <div class="sf-account__head">
                    <h1 class="sf-page-title">{{ $title }}</h1>
                    {{ $actions }}
                </div>
                {{ $slot }}
            </div>
        </div>
    </div>
</section>
