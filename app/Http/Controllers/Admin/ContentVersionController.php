<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PageController as PublicPageController;
use App\Http\Controllers\Storefront\BlogController as PublicBlogController;
use App\Models\Blog;
use App\Models\ContentVersion;
use App\Models\Page;
use App\Services\Content\ContentDrafts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\View as ViewFactory;
use Illuminate\View\View;

/** Preview, history and drafts of pages and blog posts. Editing itself stays in PageController and BlogController. */
class ContentVersionController extends Controller
{
    public function __construct(private ContentDrafts $drafts) {}

    /** The storefront page as it would look: the draft, a chosen version, or the saved text. Seen by staff only. */
    public function page(Request $request, Page $page): Response
    {
        return $this->preview($request, $page, fn (Page $page) => app(PublicPageController::class)->viewFor($page));
    }

    public function blog(Request $request, Blog $blog): Response
    {
        return $this->preview($request, $blog, fn (Blog $blog) => app(PublicBlogController::class)->viewFor($blog));
    }

    public function restorePage(Request $request, Page $page, ContentVersion $version): RedirectResponse
    {
        return $this->restore($request, $page, $version, 'admin.cms.pages.edit');
    }

    public function restoreBlog(Request $request, Blog $blog, ContentVersion $version): RedirectResponse
    {
        return $this->restore($request, $blog, $version, 'admin.cms.blogs.edit');
    }

    public function discardPage(Page $page): RedirectResponse
    {
        $this->drafts->discard($page);

        return redirect()->route('admin.cms.pages.edit', $page)->with('success', 'Draft deleted. The published page was not changed.');
    }

    public function discardBlog(Blog $blog): RedirectResponse
    {
        $this->drafts->discard($blog);

        return redirect()->route('admin.cms.blogs.edit', $blog)->with('success', 'Draft deleted. The published post was not changed.');
    }

    private function preview(Request $request, Model $content, \Closure $view): Response
    {
        $version = $request->filled('version') ? $this->own($content, ContentVersion::findOrFail($request->integer('version'))) : $this->drafts->draft($content);
        $shown = $version ? $this->drafts->apply($content, $version) : $content;
        $label = match (true) {
            ! $version => 'the saved text',
            $version->is_draft => 'the draft',
            default => 'the version of '.$version->created_at->inStoreTime()->format('d M Y, g:i A'),
        };

        return self::staffOnly($view($shown), $label);
    }

    /** Never indexed or cached, and marked as a preview (components/layouts/header). */
    public static function staffOnly(View $view, string $label): Response
    {
        ViewFactory::share('previewLabel', $label);

        try {
            $html = $view->render();
        } finally {
            ViewFactory::share('previewLabel', null);
        }

        return response($html)
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'private, no-store');
    }

    private function restore(Request $request, Model $content, ContentVersion $version, string $edit): RedirectResponse
    {
        $this->own($content, $version);
        $this->drafts->save($content, $version->data, $request->user());

        return redirect()->route($edit, $content)->with('success', 'The old version was loaded as a draft. Check it, then publish it.');
    }

    private function own(Model $content, ContentVersion $version): ContentVersion
    {
        abort_unless($version->subject_type === ContentDrafts::type($content) && $version->subject_id === $content->getKey(), 404);

        return $version;
    }
}
