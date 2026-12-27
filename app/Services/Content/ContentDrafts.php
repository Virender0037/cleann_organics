<?php

namespace App\Services\Content;

use App\Models\Blog;
use App\Models\ContentVersion;
use App\Models\Page;
use App\Models\User;
use App\Support\ImageSizes;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Drafts and history of pages and blog posts.
 *
 * A draft is kept beside the live text, so visitors see no change until it is published. Every published state is kept,
 * and an old one can be loaded back as a draft. The pictures of old versions stay on disk for the same reason.
 */
class ContentDrafts
{
    public const FIELDS = [
        Page::class => ['title', 'slug', 'content', 'featured_image', 'sort_order', 'status', 'meta_title', 'meta_description', 'canonical_url'],
        Blog::class => ['blog_category_id', 'title', 'slug', 'featured_image', 'short_description', 'content', 'is_featured', 'status', 'published_at', 'meta_title', 'meta_description', 'canonical_url'],
    ];

    public function draft(Model $content): ?ContentVersion
    {
        return $this->versions($content)->where('is_draft', true)->first();
    }

    /** @return Collection<int, ContentVersion> published states, newest first */
    public function history(Model $content): Collection
    {
        return $this->versions($content)->where('is_draft', false)->latest('id')->limit(20)->get();
    }

    /** @param  array<string, mixed>  $data  validated fields */
    public function save(Model $content, array $data, ?User $by): ContentVersion
    {
        $draft = $this->draft($content);
        $data = array_intersect_key($data, array_flip(self::FIELDS[$content::class])) + ($draft?->data ?? []) + $this->fields($content);

        if (($data['published_at'] ?? null) instanceof \DateTimeInterface) {
            $data['published_at'] = Carbon::instance($data['published_at'])->toDateTimeString();
        }

        return ContentVersion::updateOrCreate(
            ['subject_type' => self::type($content), 'subject_id' => $content->getKey(), 'is_draft' => true],
            ['data' => $data, 'user_id' => $by?->id, 'user_name' => $by?->name],
        );
    }

    /** The page or post as this version has it. Never saved. */
    public function apply(Model $content, ContentVersion $version): Model
    {
        return (clone $content)->forceFill(array_intersect_key($version->data, array_flip(self::FIELDS[$content::class])));
    }

    /** Throws the draft away, with a picture that only the draft used. */
    public function discard(Model $content, bool $keepPicture = false): void
    {
        if (! $draft = $this->draft($content)) {
            return;
        }

        $picture = $draft->data['featured_image'] ?? null;
        $draft->delete();

        if (! $keepPicture && $picture && $picture !== $content->featured_image && ! $this->versions($content)->get()->contains(fn ($version) => ($version->data['featured_image'] ?? null) === $picture)) {
            ImageSizes::delete($picture);
        }
    }

    /** Called after every save of a page or post, whoever made it. */
    public function record(Model $content): void
    {
        $changed = array_intersect(array_keys($content->getChanges()), self::FIELDS[$content::class]);

        if (! $content->wasRecentlyCreated && $changed === []) {
            return;
        }

        // The state from before the first recorded change, so that it can be brought back too.
        if (! $content->wasRecentlyCreated && ! $this->versions($content)->where('is_draft', false)->exists()) {
            $before = array_intersect_key($content->getPrevious(), array_flip(self::FIELDS[$content::class]));
            $this->keep($content, $before + $this->fields($content), null, $content->getPrevious()['updated_at'] ?? null);
        }

        $this->keep($content, $this->fields($content), Auth::user());
    }

    public static function type(Model $content): string
    {
        return $content instanceof Page ? 'page' : 'blog';
    }

    private function keep(Model $content, array $data, ?User $by, mixed $at = null): void
    {
        $version = new ContentVersion(['subject_type' => self::type($content), 'subject_id' => $content->getKey(), 'is_draft' => false, 'data' => $data, 'user_id' => $by?->id, 'user_name' => $by?->name]);

        if ($at) {
            $version->created_at = $at;
        }

        $version->save();
    }

    /** @return array<string, mixed> as stored */
    private function fields(Model $content): array
    {
        return array_intersect_key($content->getAttributes(), array_flip(self::FIELDS[$content::class]));
    }

    private function versions(Model $content)
    {
        return ContentVersion::where('subject_type', self::type($content))->where('subject_id', $content->getKey());
    }
}
