<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The seeded "Do you offer free shipping?" FAQ had the amount typed into its text (₹300 on the live site) while the
 * real rule is a setting. Only that FAQ, and only amounts written in its free-shipping sentences, are replaced with
 * the {free_shipping_threshold} token, which is filled in from Settings → Storefront & Offers when the FAQ is shown.
 * An order of exactly the threshold ships free, so "above ₹X" becomes "of ₹X and above".
 */
return new class extends Migration
{
    private const QUESTION = 'Do you offer free shipping?';

    public function up(): void
    {
        $amount = '(?:₹|Rs\.?|INR)\s?\d+(?:,\d+)*(?:\.\d+)?';

        foreach (DB::table('faqs')->where('question', self::QUESTION)->get(['id', 'answer']) as $faq) {
            $answer = preg_replace(
                ["/\\borders above {$amount}/iu", "/\\borders of {$amount} and above/iu", "/\\borders below {$amount}/iu"],
                ['orders of ₹{free_shipping_threshold} and above', 'orders of ₹{free_shipping_threshold} and above', 'orders below ₹{free_shipping_threshold}'],
                (string) $faq->answer,
            );

            if ($answer !== null && $answer !== $faq->answer) {
                DB::table('faqs')->where('id', $faq->id)->update(['answer' => $answer]);
            }
        }
    }

    /** Content only: the amounts that were there before were wrong, so there is nothing to restore. */
    public function down(): void {}
};
