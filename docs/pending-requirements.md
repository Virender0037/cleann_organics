# Requirement tracker

27 December 2026. Code: branch `release/2026-12-final`, based on `016dbd3`. Not merged into `main`, not deployed. The fixes of 27 December are not committed yet.

**No row is proven on production.** "Yes, stand-in" means that Razorpay, NimbusPost, Google or the mail server was imitated in the test. "Raced" means tried with parallel processes. P0 = needed before taking orders safely.

| # | Requirement | Prio | Built | Automatic tests | MariaDB | Browser | Production | Still needed | Your approval |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Razorpay settings, Test and Live | P0 | Done | Yes, stand-in | Yes | Yes | Checked: Test Mode works, no Live keys | Live keys; one approved real payment | Go live |
| 2 | Razorpay refunds and their webhook events | P1 | Done, sending off | Yes, stand-in | Yes, raced | Yes | No | Add 2 webhook events; one approved real refund | Refund rules |
| 3 | NimbusPost serviceability, booking, cancelling, tracking | P0 | Done | Yes, stand-in | Yes, raced | Pages only | No | Key; one approved real parcel | First booking |
| 4 | NimbusPost settings page, encrypted | P0 | Done | Yes, stand-in | Yes | Yes | Checked: not configured, no warehouse | Key, secret, warehouse, wallet | – |
| 5 | Customer order tracking timeline | P1 | Done | Yes | Yes | Yes | No | A real parcel | – |
| 6 | Email settings page | P0 | Done | Yes, stand-in | Yes | Yes | Checked: nothing is sent | Mailbox | Mailbox |
| 7 | Order emails to customers and administrators, editor, history | P0 | Done, all off | Yes, stand-in | Yes | Yes | No | #6 | Wording |
| 8 | Password reset really arrives | P0 | Done | Yes, stand-in | Yes | Page only | No | #6 | – |
| 9 | Google Sign-In | P1 | Done, testers only | Yes, stand-in | Yes | Page only | **Checked: real sign-in works, testers only** | Brand verification | Public opening |
| 10 | Order life cycle and single timeline | P1 | Done | Yes | Yes | Yes | No | – | – |
| 11 | Refund management | P1 | Done | Yes, stand-in | Yes, raced | Yes | No | #2 | Refund rules |
| 12 | Cancellation, whole order and single items | P1 | Done, customers off | Yes | Yes, raced | Yes | No | – | Yes |
| 13 | Returns with photos and inspection | P1 | Done, customers off | Yes | Yes, raced | Yes | No | – | Yes |
| 14 | Cash on Delivery recording | P1 | Done | Yes | Yes | Yes | No | – | – |
| 15 | Bank transfer check, one reference credited once | P2 | Done | Yes | Yes, raced | Yes | No | – | – |
| 16 | Roles and permissions: nine editable roles plus Super Admin | P0 | Done | Yes | Yes | Yes | No | – | Role defaults |
| 17 | Staff accounts | P0 | Done | Yes | Yes, raced | Yes | No | – | – |
| 18 | Activity log | P1 | Done | Yes | Yes | Yes | No | – | Retention |
| 19 | Stock history on every path | P1 | Done | Yes | Yes, raced | Yes | No | – | – |
| 20 | Dashboard after refunds, returns, cancellations | P1 | Done | Yes | Yes | Yes | No | Compare one month with your records | – |
| 21 | Reports and CSV | P1 | Done, 9 new | Yes | Yes | Yes | No | Same | – |
| 22 | Admin dark mode | P2 | Done | Yes | Yes | Yes, all pages | No | – | – |
| 23 | Complementary products | P2 | Done | Yes | Yes | Yes | No | Choose the pairs | – |
| 24 | Content and policies | P1 | Tools done; texts are yours | Yes | Yes | Yes | No | Approved wording | Yes |
| 25 | Smaller pictures | P2 | Done | Yes | Yes | Yes | No | Run `images:sizes` | – |
| 26 | Product sharing | P1 | Done | Yes | Yes | Yes | Popup seen; links not followed | Paste test on your accounts | – |
| 27 | Search engine data | P1 | Done | Yes | Yes | Yes | Old state only | Deploy | Address change, #8 of the checklist |
| 28 | Session lengths | P1 | Done | Yes | Yes | No | Cookie showed 2 h instead of 24 h | `SESSION_LIFETIME` in `.env` | – |
| 29 | Speed and size | P2 | Measured, slow parts fixed | Yes | Yes | Yes | No | Hostinger itself and many visitors not tested | – |
| 30 | Security review | P0 | Done | Yes | Yes | – | Read-only checks on 26 Dec | `composer audit`, two-step sign-in for staff | – |
| 31 | Screen sizes and accessibility | P1 | Done | Yes | – | Chrome, WebKit engine | No | Real phones, Safari itself, Firefox, screen reader | – |
| 32 | Upgrade keeps old data | P0 | Done | Yes | Yes, value by value | – | No | Copy of real data without personal details | – |
| 33 | Deployment, rollback, local guide | P1 | Done | – | Old code on new database tried | – | No | – | Deployment |
| 34 | Hide buttons a person may not use | P1 | Done | Yes, all roles | Yes | Yes | No | – | – |
| 35 | Dashboard links for limited roles | P1 | Done | Yes, all roles | Yes | Yes | No | – | – |
| 36 | Limits on repeated requests | P1 | Done | Yes | Yes | – | No | – | – |
| 37 | Mail server address check | P1 | Done | Yes, stand-in | Yes | – | No | #6 | – |
| 38 | Clean product, category and blog addresses with redirects | P1 | Done, not run | Yes | Yes | – | No | Dry run on the server | Yes |
| 39 | Brand spelling in product names and brand field | P2 | Not changed; data is yours | – | – | – | – | Edit in admin | Yes |
| 40 | One cart, one order | P0 | Fixed (was in 016dbd3) | Yes | Yes, raced | – | No | – | – |
| 41 | Second payment for the same order is found and refunded | P0 | Done | Yes, stand-in | Yes, raced | Yes | No | – | – |
| 42 | Alert when an outside service stops answering | P1 | Done | Yes, stand-in | Yes | – | No | #6 | – |
| 43 | Drafts, planned publishing and versions for texts | P2 | Done | Yes | Yes | Yes | No | – | – |
| 44 | Banner and reel forms | P1 | Fixed (was in 016dbd3) | – | – | Yes | No | – | – |
| 45 | ₹60 below ₹499, never free by accident | P0 | Done. An empty, zero or unusable setting now charges ₹60 | Yes, all payment methods | Yes | Yes | Checked: 499 and 60 are saved | – | Confirmed |
| 46 | Automatic pickup of returns by NimbusPost | P2 | **Not built** | – | – | – | – | NimbusPost must confirm that their API offers it | – |
| 47 | Tests can not empty the real database | P0 | Done | Tried | – | – | – | – | – |
| 48 | Packing slip | P2 | Done | Yes | Yes | Chrome print to A4, WebKit on screen | No | – | – |
| 49 | Security updates of the PHP packages | P0 | Done, own commit | Yes, whole suite | Yes | Yes | **Live runs the old versions** | Confirm with `composer audit` | Deployment |
| 50 | One authorised person may approve refunds | P1 | Switch exists, off | Yes | Yes | Yes | No | – | Decision 8 |
| 52 | Settings of Google, Razorpay, NimbusPost and mail survive the update | P0 | Done | Yes, 4 upgrade tests | Yes, value by value | Yes | Before-values recorded | Compare after deployment | – |
| 53 | Scheduler on the server | P1 | Code ready | Yes | – | – | Created 27 December, runs every minute | – | – |
| 51 | Laravel 13 | P1 | **Not started.** Laravel 12 gets security fixes until 24 February 2027 | – | – | – | – | Own project | – |

## What this replaces

Batches A to C were lost and have been rebuilt from `016dbd3`. The old figures (1,296 tests, 9,817 assertions, 71 or 72 migrations, 25 modules, 276 admin routes) belong to the lost version. They are not evidence for this one. Current figures: [qa/tests.md](qa/tests.md).

| Older statement | Now |
|---|---|
| The permission package is unused | It decides every admin address |
| Nine or ten roles | Nine editable roles plus Super Admin, which is a flag on the account |
| Blog addresses are not covered | Covered, with redirects |
| Cancellation, return and refund emails are locked | Available; off like all others |
| Partial cancellation, refund-aware revenue, dark mode, picture sizes, related products not built | Built |

Decisions: [business-approval.md](business-approval.md). Steps with real services: [production-readiness.md](production-readiness.md).
