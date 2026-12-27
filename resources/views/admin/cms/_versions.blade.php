{{-- Draft and history of a page or blog post. $base: route name part (pages, blogs), $content: the record, $draft, $history. --}}
<section class="card mb-4" id="versions">
    <div class="card-header"><h2 class="h5">Draft and history</h2></div>
    <div class="card-body">
        @if ($draft)
            <p><strong>There is an unpublished draft</strong>, saved {{ $draft->updated_at->inStoreTime()->format('d M Y, g:i A') }}{{ $draft->user_name ? ' by '.$draft->user_name : '' }}. The form above shows the draft. Visitors still see the published text.</p>
            <div class="d-flex flex-wrap gap-2 mb-3">
                @adminroute("admin.cms.$base.preview")<a class="btn btn-light-secondary" target="_blank" rel="noopener" href="{{ route("admin.cms.$base.preview", $content) }}">Preview draft</a>@endadminroute
                @adminroute("admin.cms.$base.draft.discard")<form method="POST" action="{{ route("admin.cms.$base.draft.discard", $content) }}" data-confirm="Delete this draft? The published text stays as it is." data-confirm-button="Delete draft">@csrf @method('DELETE')<button class="btn btn-outline-danger">Delete draft</button></form>@endadminroute
            </div>
        @else
            <p>No draft. “Save draft” keeps your changes without showing them to visitors. @adminroute("admin.cms.$base.preview")<a target="_blank" rel="noopener" href="{{ route("admin.cms.$base.preview", $content) }}">Preview the saved text</a>@endadminroute</p>
        @endif
        @if ($history->isNotEmpty())
            <div class="table-responsive"><table class="table mb-0">
                <thead><tr><th>Published</th><th>By</th><th>Title</th><th><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($history as $version)
                        <tr>
                            <td class="text-nowrap">{{ $version->created_at->inStoreTime()->format('d M Y, g:i A') }}</td>
                            <td>{{ $version->user_name ?? 'Before history was kept' }}</td>
                            <td>{{ $version->data['title'] ?? '' }}@if ($loop->first) <small class="text-muted">(current)</small>@endif</td>
                            <td class="text-end">
                                @adminroute("admin.cms.$base.preview")<a class="btn btn-sm btn-light-secondary" target="_blank" rel="noopener" href="{{ route("admin.cms.$base.preview", [$content, 'version' => $version->id]) }}">View<span class="visually-hidden"> version of {{ $version->created_at->inStoreTime()->format('d M Y, g:i A') }}</span></a>@endadminroute
                                @unless ($loop->first) @adminroute("admin.cms.$base.versions.restore")<form class="d-inline" method="POST" action="{{ route("admin.cms.$base.versions.restore", [$content, $version]) }}">@csrf<button class="btn btn-sm btn-light-secondary">Load as draft</button></form>@endadminroute @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
</section>
