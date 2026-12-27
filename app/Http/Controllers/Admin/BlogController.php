<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBlogRequest;
use App\Http\Requests\Admin\UpdateBlogRequest;
use App\Models\Blog;
use App\Models\BlogCategory;
use App\Models\BlogTag;
use App\Services\Content\ContentDrafts;
use App\Support\ImageSizes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(Request $request): View
    {
        $blogs = Blog::with('category')
            ->when($request->filled('search'), fn ($query) => $query->where(function ($query) use ($request) {
                $query->where('title', 'like', '%'.$request->string('search').'%')
                    ->orWhere('slug', 'like', '%'.$request->string('search').'%');
            }))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('blog_category_id'), fn ($query) => $query->where('blog_category_id', $request->integer('blog_category_id')))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $categories = BlogCategory::orderBy('name')->get();

        return view('admin.cms.blogs.index', compact('blogs', 'categories'));
    }

    public function create(): View
    {
        $categories = BlogCategory::orderBy('name')->get();
        $tags = BlogTag::orderBy('name')->get();

        return view('admin.cms.blogs.create', compact('categories', 'tags'));
    }

    public function store(StoreBlogRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('tags');
        $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($data['title']);
        $data['is_featured'] = $request->boolean('is_featured');
        $data['user_id'] = $request->user()?->id;

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = ImageSizes::store($request->file('featured_image'), 'blogs');
        }

        $blog = Blog::create($data);
        $blog->tags()->sync($request->input('tags', []));

        return redirect()->route('admin.cms.blogs.index')->with('success', 'Blog created.');
    }

    public function edit(Blog $blog, ContentDrafts $drafts): View
    {
        $categories = BlogCategory::orderBy('name')->get();
        $tags = BlogTag::orderBy('name')->get();
        $blog->load('tags');

        $draft = $drafts->draft($blog);
        $history = $drafts->history($blog);
        $blog = $draft ? $drafts->apply($blog, $draft) : $blog;

        return view('admin.cms.blogs.edit', compact('blog', 'categories', 'tags', 'draft', 'history'));
    }

    public function update(UpdateBlogRequest $request, Blog $blog, ContentDrafts $drafts): RedirectResponse
    {
        $data = $request->safe()->except('tags');
        $data['slug'] = ($data['slug'] ?? null) ?: Str::slug($data['title']);
        $data['is_featured'] = $request->boolean('is_featured');

        // The old picture stays on disk: an earlier version of this post may be brought back.
        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = ImageSizes::store($request->file('featured_image'), 'blogs');
        }

        if ($request->input('save') === 'draft') {
            $drafts->save($blog, $data, $request->user());

            return redirect()->route('admin.cms.blogs.edit', $blog)->with('success', 'Draft saved. Visitors still see the published text.');
        }

        $data += array_filter(['featured_image' => $drafts->draft($blog)?->data['featured_image'] ?? null]);
        $blog->update($data);
        $drafts->discard($blog, keepPicture: true);
        $blog->tags()->sync($request->input('tags', []));

        return redirect()->route('admin.cms.blogs.index')->with('success', 'Blog updated.');
    }

    public function destroy(Blog $blog): RedirectResponse
    {
        if ($blog->featured_image) {
            ImageSizes::delete($blog->featured_image);
        }

        $blog->delete();

        return back()->with('success', 'Blog deleted.');
    }
}
