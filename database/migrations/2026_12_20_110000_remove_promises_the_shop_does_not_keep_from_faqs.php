<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Five seeded FAQs promised a newsletter that no longer exists, and confirmation and tracking messages that are never
 * sent. Only that exact wording is replaced; an answer an admin has rewritten is left alone.
 */
return new class extends Migration
{
    public const CHANGES = [
        'How do I place an order on CleannOrganics?' => [
            'You will receive an order confirmation shortly after.',
            'Your order number is then shown on the screen and saved under My Account → Order History.',
        ],
        'Will I receive an order confirmation after placing my order?' => [
            'Yes! Once your order is successfully placed, you will receive a confirmation notification with your order number, product details, and estimated delivery date. If you do not receive a confirmation within a few minutes, please check your spam folder or contact our team on WhatsApp at +91 9999667014.',
            'Once your order is placed, your order number and product details are shown on the screen and saved under My Account → Order History. We do not send a confirmation by email or SMS at the moment. If you cannot see your order there, please contact our team on WhatsApp at +91 9999667014.',
        ],
        'How can I track my order?' => [
            'Once your order is dispatched, you will receive a tracking number and a link to monitor your delivery in real time. You can use this to track your package directly on our courier partner\'s website.',
            'When your parcel is booked with our courier partner, the tracking number and link appear on your order page under My Account → Order History.',
        ],
        'Do you have any ongoing offers or discount codes?' => [
            'follow us on our social media channels, subscribe to our newsletter, or save',
            'follow us on our social media channels or save',
        ],
        'How can I stay updated on new offers and promotions?' => [
            'is to subscribe to our newsletter on the website, follow CleannOrganics on social media, and save',
            'is to follow CleannOrganics on social media and save',
        ],
    ];

    public function up(): void
    {
        foreach (self::CHANGES as $question => [$old, $new]) {
            foreach (DB::table('faqs')->where('question', $question)->get(['id', 'answer']) as $faq) {
                $answer = str_replace($old, $new, (string) $faq->answer);

                if ($answer !== $faq->answer) {
                    DB::table('faqs')->where('id', $faq->id)->update(['answer' => $answer]);
                }
            }
        }
    }

    /** Content only: the old wording was untrue, so there is nothing to restore. */
    public function down(): void {}
};
