<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Content\ContentReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ContentReviewController extends Controller
{
    public function index(Request $request, ContentReview $review): View
    {
        $check = $request->validate(['check' => ['nullable', 'in:'.implode(',', array_keys(ContentReview::CHECKS))]])['check'] ?? null;
        $all = collect($review->findings());
        $shown = $check ? $all->where('check', $check)->values() : $all;
        $page = max(1, $request->integer('page', 1));

        return view('admin.cms.review', [
            'counts' => $all->countBy('check'),
            'check' => $check,
            'findings' => new LengthAwarePaginator($shown->forPage($page, 40)->values(), $shown->count(), 40, $page, ['path' => $request->url(), 'query' => $request->query()]),
        ]);
    }

    public function brand(ContentReview $review): RedirectResponse
    {
        $changed = $review->correctBrandSpelling();

        return back()->with('success', $changed ? 'Spelling corrected in '.$changed.' '.($changed === 1 ? 'text' : 'texts').'. Earlier versions of pages and posts are kept in their history.' : 'Nothing to correct.');
    }
}
