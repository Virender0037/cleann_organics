<?php

namespace App\Services\Content;

use App\Models\Blog;
use App\Models\Faq;
use App\Models\HomeBanner;
use App\Models\Page;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TeamMember;
use App\Models\Testimonial;
use App\Services\Storefront\StorefrontSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Reads every text shoppers can see and lists what a person should check: placeholder text, claims that need proof,
 * figures that contradict the shop's settings, and the wrong spelling of the brand. It judges nothing and changes
 * nothing, except the spelling, and only when asked to.
 */
class ContentReview
{
    public const CHECKS = [
        'placeholder' => ['Placeholder text', 'Written as a stand-in. Replace it before customers rely on it.'],
        'shipping' => ['Shipping figure differs', 'The amount is not the free-shipping limit of the shop.'],
        'returns' => ['Return or refund promise', 'Must match your approved return policy and the return days of the product.'],
        'health' => ['Health or safety claim', 'Needs evidence, and may be regulated for this kind of product.'],
        'claim' => ['Claim that needs proof', 'Keep it only if you can prove it.'],
        'promise' => ['Service promise', 'Keep it only if you really offer this.'],
        'testimonial' => ['Testimonial to confirm', 'Keep it only if a real customer wrote it and agreed to it being shown.'],
        'brand' => ['Brand spelling', 'The approved spelling is “Cleann Organics”.'],
    ];

    private const PATTERNS = [
        'placeholder' => '/\[?placeholder|lorem ipsum|replace before production|\bTBD\b|your text here/i',
        'returns' => '/\b\d+[- ]days?\b[^.]{0,40}\b(?:return|refund|money[- ]back|replacement)|\b(?:return|refund|money[- ]back|replacement)[^.]{0,60}\b\d+(?:\s*(?:to|-|–)\s*\d+)?[- ](?:business )?days?\b|money[- ]back guarantee|no questions asked|non[- ]returnable/i',
        'health' => '/\b(?:cures?|heals?|treats?|immunity|detox\w*|anti-?bacterial|kills?\s+[\d.]*\s*%?\s*(?:of\s+)?(?:germs|bacteria)|dentist|nutritionist|doctor|dermatolog\w+|clinically|medicinal|non[- ]toxic|safe for (?:your )?(?:family|children|kids|babies|pets|infants|aquatic)|completely safe|bpa[- ]free|mosquito)\b/i',
        'claim' => '/\b100\s?%|\b(?:certified|guaranteed?|lowest price|lowes price|best price|no\.?\s?1|number one|trusted|chemical[- ]free|toxin[- ]free|(?:completely |fully )?biodegradable|zero waste|award|world.?s best|india.?s (?:best|first|trusted|no))\b/i',
        'promise' => '/\b24\s?[x\/]\s?7\b|\b(?:instant|same[- ]day|next[- ]day|free pickup|pan[- ]india)\b|\b\d+\s*(?:to|-|–)\s*\d+ (?:business |working )?days\b/i',
        'brand' => '/(?<![\w.@\/-])(?:CleannOrganics|Clean Organics|CleanOrganics|Cleann Organic|Cleann organics)(?![\w@\/-]|\.\w)/',
    ];

    public function __construct(private StorefrontSettings $settings) {}

    /** @return list<array{check: string, where: string, field: string, found: string, url: ?string}> */
    public function findings(): array
    {
        $findings = [];

        foreach ($this->texts() as [$where, $field, $text, $url, $subject]) {
            foreach (self::PATTERNS as $check => $pattern) {
                if ($text !== '' && preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE)) {
                    $findings[] = ['check' => $check, 'where' => $where, 'field' => $field, 'found' => $this->around($text, $match[0][1], strlen($match[0][0])), 'url' => $url];
                }
            }

            if ($wrong = $this->otherShippingLimit($text)) {
                $findings[] = ['check' => 'shipping', 'where' => $where, 'field' => $field, 'found' => $wrong, 'url' => $url];
            }

            if ($subject instanceof Testimonial && $field === 'message') {
                $findings[] = ['check' => 'testimonial', 'where' => $where, 'field' => 'whole entry', 'found' => Str::limit($text, 110), 'url' => $url];
            }
        }

        $order = array_flip(array_keys(self::CHECKS));
        usort($findings, fn ($a, $b) => $order[$a['check']] <=> $order[$b['check']] ?: strcmp($a['where'], $b['where']));

        return $findings;
    }

    /** Writes the approved spelling into every text found by the brand check. Web and email addresses are left alone. */
    public function correctBrandSpelling(): int
    {
        $changed = 0;

        foreach ($this->sources() as [$class, $fields]) {
            $class::query()->orderBy('id')->each(function (Model $row) use ($fields, &$changed) {
                foreach ($fields as $field) {
                    $row->{$field} = is_string($row->{$field}) ? preg_replace(self::PATTERNS['brand'], 'Cleann Organics', $row->{$field}) : $row->{$field};
                }

                if ($row->isDirty()) {
                    $row->save();
                    $changed++;
                }
            });
        }

        return $changed;
    }

    /** @return iterable<array{0: string, 1: string, 2: string, 3: ?string, 4: Model}> */
    private function texts(): iterable
    {
        foreach ($this->sources() as [$class, $fields, $name, $route, $visible]) {
            foreach ($visible($class::query())->orderBy('id')->lazy(200) as $row) {
                $label = $name.': '.Str::limit((string) ($row->title ?? $row->name ?? $row->question ?? $row->section ?? '#'.$row->id), 60);

                foreach ($fields as $field) {
                    yield [$label, str_replace('_', ' ', $field), trim(strip_tags((string) $row->{$field})), $route ? route($route, $row) : null, $row];
                }
            }
        }

        foreach (['seo' => 'admin.settings.seo.index', 'storefront' => 'admin.settings.storefront.index'] as $group => $route) {
            foreach (Setting::group($group) as $key => $value) {
                if (is_string($value) && str_contains($value, ' ')) {
                    yield ['Settings', str_replace('_', ' ', $key), strip_tags($value), route($route), new Setting];
                }
            }
        }
    }

    /** @return list<array{0: class-string<Model>, 1: list<string>, 2: string, 3: string, 4: \Closure}> */
    private function sources(): array
    {
        $active = fn ($query) => $query->where('status', 'active');

        return [
            [Page::class, ['title', 'content', 'meta_title', 'meta_description'], 'Page', 'admin.cms.pages.edit', $active],
            [Faq::class, ['question', 'answer'], 'FAQ', 'admin.cms.faqs.edit', $active],
            [Product::class, ['name', 'short_description', 'description', 'meta_title', 'meta_description'], 'Product', 'admin.catalog.products.edit', $active],
            [HomeBanner::class, ['title', 'subtitle', 'alt_text'], 'Banner', 'admin.cms.banners.edit', $active],
            [Testimonial::class, ['message'], 'Testimonial', 'admin.cms.testimonials.edit', $active],
            [TeamMember::class, ['name', 'designation'], 'Team member', 'admin.cms.team-members.edit', $active],
            [Blog::class, ['title', 'short_description', 'content', 'meta_title', 'meta_description'], 'Blog post', 'admin.cms.blogs.edit', fn ($query) => $query->where('status', 'published')],
        ];
    }

    private function otherShippingLimit(string $text): ?string
    {
        if (! preg_match_all('/free (?:shipping|delivery)[^.₹]{0,60}₹\s?([\d,]+)|₹\s?([\d,]+)[^.₹]{0,40}free (?:shipping|delivery)/iu', $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        foreach ($matches as $match) {
            if ((float) str_replace(',', '', ($match[1] ?? '') ?: ($match[2] ?? '0')) !== (float) $this->settings->freeShippingThreshold()) {
                return Str::limit($match[0], 120);
            }
        }

        return null;
    }

    private function around(string $text, int $at, int $length): string
    {
        $start = max(0, $at - 45);

        return ($start > 0 ? '…' : '').trim((string) preg_replace('/\s+/u', ' ', mb_strcut($text, $start, $length + 100))).($start + $length + 100 < strlen($text) ? '…' : '');
    }
}
