<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePageRequest;
use App\Http\Requests\Admin\UpdatePageRequest;
use App\Models\Page;
use App\Services\Content\ContentDrafts;
use App\Support\ImageSizes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PageController extends Controller
{
    public function index(Request $request): View
    {
        $pages = Page::query()
            ->when($request->filled('search'), fn ($query) => $query->where(function ($query) use ($request) {
                $query->where('title', 'like', '%'.$request->string('search').'%')
                    ->orWhere('slug', 'like', '%'.$request->string('search').'%');
            }))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->orderByDesc('updated_at')
            ->paginate(15)
            ->withQueryString();

        return view('admin.cms.pages.index', compact('pages'));
    }

    public function create(): View
    {
        return view('admin.cms.pages.create');
    }

    public function store(StorePageRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($data['title']);
        $data['sort_order'] = $data['sort_order'] ?? 0;

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = ImageSizes::store($request->file('featured_image'), 'pages');
        }

        Page::create($data);

        return redirect()->route('admin.cms.pages.index')->with('success', 'Page created.');
    }

    public function edit(Page $page, ContentDrafts $drafts): View
    {
        $draft = $drafts->draft($page);
        $history = $drafts->history($page);
        $page = $draft ? $drafts->apply($page, $draft) : $page;

        return view('admin.cms.pages.edit', compact('page', 'draft', 'history'));
    }

    public function update(UpdatePageRequest $request, Page $page, ContentDrafts $drafts): RedirectResponse
    {
        $data = $request->validated();
        $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($data['title']);
        $data['sort_order'] = $data['sort_order'] ?? 0;

        // The old picture stays on disk: an earlier version of this page may be brought back.
        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = ImageSizes::store($request->file('featured_image'), 'pages');
        }

        if ($request->input('save') === 'draft') {
            $drafts->save($page, $data, $request->user());

            return redirect()->route('admin.cms.pages.edit', $page)->with('success', 'Draft saved. Visitors still see the published text.');
        }

        $data += array_filter(['featured_image' => $drafts->draft($page)?->data['featured_image'] ?? null]);
        $page->update($data);
        $drafts->discard($page, keepPicture: true);

        return redirect()->route('admin.cms.pages.index')->with('success', 'Page updated.');
    }

    public function destroy(Page $page): RedirectResponse
    {
        if ($page->featured_image) {
            ImageSizes::delete($page->featured_image);
        }

        $page->delete();

        return back()->with('success', 'Page deleted.');
    }
}
