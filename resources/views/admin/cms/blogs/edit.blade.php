<x-admin-layout title="Edit Blog">

    <main id="ap-main" class="pc-container-edit">

        <x-admin.breadcrumb :items="[
            ['label' => 'CMS'],
            ['label' => 'Blogs', 'url' => route('admin.cms.blogs.index')],
            ['label' => 'Edit Blog'],
        ]" />
        <x-admin.page-header title="Edit Blog" subtitle="Update blog article details">
            <x-slot:actions>
                @adminroute('admin.cms.blogs.index')<a href="{{ route('admin.cms.blogs.index') }}" class="btn btn-light">
                    <i class="ph ph-arrow-left me-1"></i>
                    Back
                </a>@endadminroute
            </x-slot:actions>
        </x-admin.page-header>


        @include('admin.partials.alerts')

        @adminroute('admin.cms.blogs.update')<form action="{{ route('admin.cms.blogs.update', $blog) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <div class="card mb-4">
                <div class="card-header">
                    <h5>Blog Information</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-title" class="form-label">Blog Title <span class="text-danger">*</span></label>
                            <input id="fld-title" type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $blog->title) }}">
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-slug" class="form-label">Slug</label>
                            <input id="fld-slug" type="text" name="slug" class="form-control @error('slug') is-invalid @enderror" value="{{ old('slug', $blog->slug) }}">
                            @error('slug') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-blog-category-id" class="form-label">Category <span class="text-danger">*</span></label>
                            <select id="fld-blog-category-id" name="blog_category_id" class="form-select @error('blog_category_id') is-invalid @enderror">
                                <option value="">Select Category</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((int) old('blog_category_id', $blog->blog_category_id) === $category->id)>
                                        {{ $category->name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('blog_category_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-status" class="form-label">Status</label>
                            <select id="fld-status" name="status" class="form-select @error('status') is-invalid @enderror">
                                <option value="published" @selected(old('status', $blog->status) === 'published')>Published</option>
                                <option value="draft" @selected(old('status', $blog->status) === 'draft')>Draft</option>
                                <option value="archived" @selected(old('status', $blog->status) === 'archived')>Archived</option>
                            </select>
                            @error('status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-featured-image" class="form-label">Featured Image</label>
                            <input id="fld-featured-image" type="file" name="featured_image" class="form-control @error('featured_image') is-invalid @enderror" accept="image/*">
                            @error('featured_image') <div class="invalid-feedback">{{ $message }}</div> @enderror

                            @if ($blog->featured_image)
                                <div class="mt-2">
                                    <img src="{{ storage_image_url($blog->featured_image, asset('images/placeholders/product.svg')) }}"
                                         class="rounded border"
                                         width="100"
                                         height="70"
                                         alt="Blog">
                                </div>
                            @endif
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-published-at" class="form-label">Published Date</label>
                            <input id="fld-published-at" type="date" name="published_at" class="form-control @error('published_at') is-invalid @enderror" value="{{ old('published_at', $blog->published_at?->inStoreTime()->format('Y-m-d')) }}">
                            @error('published_at') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <div class="form-check">
                                <input type="checkbox" name="is_featured" value="1" class="form-check-input" id="is_featured" @checked(old('is_featured', $blog->is_featured))>
                                <label class="form-check-label" for="is_featured">Featured Blog</label>
                            </div>
                        </div>

                        <div class="col-md-12 mb-3">
                            <label class="form-label">Tags</label>
                            <div>
                                @foreach ($tags as $tag)
                                    <div class="form-check form-check-inline">
                                        <input type="checkbox" name="tags[]" value="{{ $tag->id }}" class="form-check-input" id="tag-{{ $tag->id }}" @checked(collect(old('tags', $blog->tags->pluck('id')))->contains($tag->id))>
                                        <label class="form-check-label" for="tag-{{ $tag->id }}">{{ $tag->name }}</label>
                                    </div>
                                @endforeach
                            </div>
                            @error('tags') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-short-description" class="form-label">Short Description</label>
                            <textarea id="fld-short-description" name="short_description" class="form-control @error('short_description') is-invalid @enderror" rows="3">{{ old('short_description', $blog->short_description) }}</textarea>
                            @error('short_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-content" class="form-label">Content <span class="text-danger">*</span></label>
                            <textarea id="fld-content" name="content" class="form-control @error('content') is-invalid @enderror" rows="8">{{ old('content', $blog->content) }}</textarea>
                            @error('content') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <span class="text-muted small">Views: {{ number_format($blog->view_count) }}</span>
                        </div>

                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5>SEO Information</h5>
                </div>

                <div class="card-body">
                    <div class="row">

                        <div class="col-md-6 mb-3">
                            <label for="fld-meta-title" class="form-label">Meta Title</label>
                            <input id="fld-meta-title" type="text" name="meta_title" class="form-control @error('meta_title') is-invalid @enderror" value="{{ old('meta_title', $blog->meta_title) }}">
                            @error('meta_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6 mb-3">
                            <label for="fld-canonical-url" class="form-label">Canonical URL</label>
                            <input id="fld-canonical-url" type="text" name="canonical_url" class="form-control @error('canonical_url') is-invalid @enderror" value="{{ old('canonical_url', $blog->canonical_url) }}">
                            @error('canonical_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-12 mb-3">
                            <label for="fld-meta-description" class="form-label">Meta Description</label>
                            <textarea id="fld-meta-description" name="meta_description" class="form-control @error('meta_description') is-invalid @enderror" rows="3">{{ old('meta_description', $blog->meta_description) }}</textarea>
                            @error('meta_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                    </div>
                </div>
            </div>

            <div class="text-end mb-4">
                @adminroute('admin.cms.blogs.index')<a href="{{ route('admin.cms.blogs.index') }}" class="btn btn-light">Cancel</a>@endadminroute

                <button type="submit" name="save" value="draft" class="btn btn-light-secondary">Save draft</button>
                <button type="submit" class="btn btn-primary">
                    <i class="ph ph-floppy-disk me-1" aria-hidden="true"></i>
                    {{ $draft ? 'Publish draft' : 'Save and publish' }}
                </button>
            </div>

        </form>@endadminroute

        @include('admin.cms._versions', ['base' => 'blogs', 'content' => $blog])

    </main>

</x-admin-layout>