# Decisions only you can make

This is the one list. Until you decide, the state in the third column stays. Nothing here is legal advice; ask your legal or tax adviser where the row says so.

## Before customers may cancel or return anything

| # | Decision | State now |
|---|---|---|
| 1 | **Return period**, see below | Off |
| 2 | Which products can be returned. The FAQ excludes liquid cleaners, mosquito repellent, toothbrushes, manjan and loofah | Each product's own setting |
| 3 | Until when may a customer cancel, for cash and for prepaid orders | Off |
| 4 | May single items be cancelled | Off |
| 5 | Is the shipping charge refunded, and when | Never automatically; can be added by hand |
| 6 | Who pays for sending a return back | Not stated anywhere |
| 7 | Which returned items go back into stock | Decided per item at inspection |
| 8 | **Who approves refunds.** Default: a second person. With one administrator nobody could approve. Then either create a second person or switch "A second person approves refunds" off in Settings → Order policies; one authorised person may then do both steps | Second person: on |
| 9 | Send refunds to Razorpay from the admin panel | Off |
| 10 | How cash and bank refunds are paid out and proven. The FAQ promises bank transfer or UPI within 5 to 7 business days | Recorded by hand with a reference |

### Where return periods are stated

| Period | Where | Seen |
|---|---|---|
| **4 days** | FAQ "What is your return policy?" and "Which products are eligible for return?" | Live, 27 December |
| **4 days** | FAQ "How do I initiate a return?" | Live, 27 December |
| **4 days** | Terms & Conditions, section 6 | Live, 27 December |
| **4 days** | Product page Copper Travel Bottle | Live, 27 December |
| **Not returnable** | Product page Bamboo Diary | Live, 27 December |
| **No number**, only "the applicable return period" | Refund & Return Policy, the page all others refer to | Live, 27 December |
| **7 days** | Lavender Floor Cleaner, a liquid that the FAQ excludes | Noted earlier in the product data |
| **7 days** | Default for every new product, if nobody types another number | Code, unchanged |
| **30 days** money-back | Text of a homepage benefit card in the starter content | In the code. **Not on the live homepage** on 27 December; check Appearance for a hidden card |

Not every product page was opened. This lists them all (phpMyAdmin → SQL, it only reads):

```
SELECT id, name, is_returnable, return_days FROM products WHERE deleted_at IS NULL ORDER BY is_returnable DESC, return_days;
```

Once you have decided, the same number has to go into: the policy page, three FAQ answers, Terms section 6, each product, and the benefit card.

## Before other switches

| # | Decision | State now |
|---|---|---|
| 11 | The nine role defaults ([matrix](roles-and-permissions.md)) | Nobody has a role yet |
| 12 | Mailbox that sends the emails | None set |
| 13 | Which emails to send, and their wording | All off |
| 14 | Opening Google Sign-In to everyone | Testers only |
| 15 | May product addresses be cleaned up (old ones redirect) | Not run |
| 16 | HTTPS-only header (HSTS). Browsers remember it, so it is hard to take back | Off |
| 17 | How long to keep the activity log, orders of deleted accounts and payment proofs. Ask your adviser | Kept without limit |

## Texts and claims

| # | Decision | State now |
|---|---|---|
| 18 | **Testimonials:** are the 16 genuine, and did the people agree | Unchanged |
| 19 | Proof for "100% natural", "365 days lowest price", "24/7 support", and health statements about mosquitoes and copper water | Unchanged |
| 20 | Are the MRPs genuine, for example Bamboo Diary ₹1,499 against ₹380 | Unchanged |
| 21 | Texts of Our Story, Our Mission, Shipping, Refund & Return, Privacy, Terms | Placeholders are marked in Content → Content review |
| 22 | Public contact email. The footer shows a personal Gmail address | Unchanged |

More detail: [content-checklist.md](content-checklist.md).

## Already decided

Free shipping from ₹499, ₹60 below, zone rates first. Cancellations, returns, single-item cancellation, Razorpay refunds and optional emails off. Google Sign-In for testers only. Two people for a refund.
