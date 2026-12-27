<x-admin-layout title="Content review">
    <main id="ap-main" class="pc-container-edit">
        <x-admin.breadcrumb :items="[['label' => 'Content'], ['label' => 'Content review']]" />
        <x-admin.page-header title="Content review" subtitle="Texts visible in the shop that a person should confirm or correct" />
        @include('admin.partials.alerts')

        <div class="ap-kpis">
            @foreach (\App\Services\Content\ContentReview::CHECKS as $key => [$label, $why])
                <x-admin.kpi :label="$label" :value="number_format($counts[$key] ?? 0)" :href="route('admin.cms.review.index', ['check' => $key])">{{ $why }}</x-admin.kpi>
            @endforeach
        </div>

        @if (($counts['brand'] ?? 0) > 0)
            @adminroute('admin.cms.review.brand')
            <form method="POST" action="{{ route('admin.cms.review.brand') }}" class="mb-4" data-confirm="Change the brand spelling to “Cleann Organics” in all pages, posts, FAQs, products, banners, testimonials and team texts? Web and email addresses stay as they are." data-confirm-button="Correct spelling">@csrf<button class="btn btn-light-secondary">Correct the brand spelling everywhere</button></form>
            @endadminroute
        @endif

        <x-admin.table-card :title="$check ? \App\Services\Content\ContentReview::CHECKS[$check][0] : 'Everything found'">
            <x-slot:toolbar>@if ($check)<p><a href="{{ route('admin.cms.review.index') }}">Show everything</a></p>@endif</x-slot:toolbar>
            <x-slot:head><th>What</th><th>Where</th><th>Text</th><th><span class="visually-hidden">Open</span></th></x-slot:head>
            @forelse ($findings as $finding)
                <tr>
                    <td>{{ \App\Services\Content\ContentReview::CHECKS[$finding['check']][0] }}</td>
                    <td>{{ $finding['where'] }}<br><small class="text-muted">{{ $finding['field'] }}</small></td>
                    <td>{{ $finding['found'] }}</td>
                    <td class="text-end">@if ($finding['url'] && \App\Support\AdminAccess::allowsUrl($finding['url']))<a class="btn btn-sm btn-light-secondary" href="{{ $finding['url'] }}">Open<span class="visually-hidden"> {{ $finding['where'] }}</span></a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="4"><x-admin.empty-state icon="ph ph-check-circle">Nothing found.</x-admin.empty-state></td></tr>
            @endforelse
            <x-slot:pagination>{{ $findings->links() }}</x-slot:pagination>
        </x-admin.table-card>
        <p class="ap-note">Found by looking for certain words. An entry is a question for you, not a verdict, and a text that is not listed may still need a check. Nothing here is legal advice.</p>
    </main>
</x-admin-layout>
