# Test report

27 December 2026, PHP 8.3.6, on a fresh checkout of `016dbd3` with the cumulative patch.

| | SQLite (in memory) | MariaDB 10.11.14 |
|---|---|---|
| Tests | 1,364 | the same 1,364 |
| Assertions | 11,592 | 11,592 |
| Failed / skipped | 0 / 0 | 0 / 0 |
| Duration | about 1.5 minutes | about 2 minutes |

The same tests ran on both databases; they are counted once. Before this work: 1,164 tests, 7,017 assertions. Report of 26 December: 1,333 and 11,237. New since then: 26 tests for shipping charges and packing slips, 4 that upgrade an old database with saved Google, Razorpay and NimbusPost settings, 1 for browser autofill.

## Beside the test suite

| Check | Result |
|---|---|
| Simultaneous requests on MariaDB | 28 scenarios × 3 rounds passed, no deadlocks ([concurrency.md](concurrency.md)) |
| Upgrade from the `016dbd3` database | 13 of 13 checks passed, see below |
| Every page in Chrome | 169 page addresses, 11 widths ([browser-accessibility.md](browser-accessibility.md)) |
| Click-through | Chrome 29 of 29, Firefox engine 32 of 32, WebKit 31 of 31 |
| Every page in WebKit and in the Firefox engine | 170 page addresses, 5 widths for the shop |
| Old and new package versions | The whole suite passed with both ([dependencies.md](../dependencies.md)) |
| Speed | 35 pages at three shop sizes ([performance.md](performance.md)) |

## Upgrade test

The 66 old migrations, then 63 invented records as the old version wrote them, then the 9 new migrations. All 1,333 old values were compared one by one, not only counted. Changed: the shop name "CleannOrganics" to the approved "Cleann Organics", and its change date. Nothing else.

The records include Hindi text, quotes, a deleted product, an inactive owner, a Google account, each old payment method, a refund from before refund records, a rejected UPI payment, a second Razorpay payment, all old return statuses, and encrypted Google and Razorpay settings, which still work afterwards.

**Still open:** the same comparison on a copy of the real database without personal data. `tests/Upgrade/run.php` can not do that by itself; see [deployment-hostinger.md](deployment-hostinger.md), step 3.

## Existing tests that were changed

None was removed. On 27 December three tests were changed that expected **free shipping when no charge is saved**, the fault you asked me to correct: one each in `CartTest`, `CheckoutTest` and `StorefrontOffersTest`. They now expect ₹60.

Changed earlier: `AdminModulesAuditTest` (the staff and log pages are real now, so it checks them instead of the "not implemented" notice), `MailRecoveryTest` (new email page), `NimbusPostFulfilmentTest` (booking instead of tracking needs a warehouse), `StorefrontQaOctoberTest` (counts logos without search-engine data), and `tests/TestCase.php` (signs staff in to the admin panel, and stops when the database is not a test database).

## Limits

- Razorpay, NimbusPost, Google and the mail server were stand-ins. **Nothing here proves that they work live.**
- No real money, parcel or customer email was involved, and production was not touched.
