<?php

namespace App\Http\Controllers;

use App\Models\Faq;
use App\Models\Setting;
use App\Services\Storefront\StorefrontSettings;
use App\Support\SiteImages;
use Illuminate\View\View;

class FaqPageController extends Controller
{
    public function index(StorefrontSettings $settings): View
    {
        $faqs = Faq::where('status', 'active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'question', 'answer', 'topic', 'sort_order'])
            ->each(fn (Faq $faq) => $faq->answer = $settings->fillTokens($faq->answer)); // display only, never saved

        return view('faq', [
            'faqs' => $faqs,
            'topics' => Faq::TOPICS,
            'faqImagePath' => Setting::cached('general')['faq_image'] ?? null,
            'faqImage' => SiteImages::faqImageUrl(Setting::cached('general')),
        ]);
    }
}
