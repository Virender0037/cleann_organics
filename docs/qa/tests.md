# Test report

27 December 2026, PHP 8.3.6, on a fresh clone of the release branch with freshly installed packages.

| | SQLite (in memory) | MariaDB 10.11.14 |
|---|---|---|
| Tests | 1,359 | the same 1,359 |
| Assertions | 11,529 | 11,529 |
| Failed / skipped | 0 / 0 | 0 / 0 |
| Duration | about 1.5 minutes | about 2 minutes |

The same tests ran on both databases; they are counted once. Before this work: 1,164 tests, 7,017 assertions. Report of 26 December: 1,333 and 11,237. New since then: 26 tests for shipping charges and packing slips.

## Beside the test suite

| Check | Result |
|---|---|
| Simultaneous requests on MariaDB | 28 scenarios × 3 rounds passed, no deadlocks ([concurrency.md](concurrency.md)) |
| Upgrade from the `016dbd3` database | 10 of 10 checks passed, see below |
| Every page in Chrome | 169 page addresses, 11 widths ([browser-accessibility.md](browser-accessibility.md)) |
| Click-through | Chrome 29 of 29, WebKit 30 of 30 |
| Every page in WebKit | 170 page addresses, 2 widths |
| Old and new package versions | The whole suite passed with both ([dependencies.md](../dependencies.md)) |
| Speed | 35 pages at three shop sizes ([performance.md](performance.md)) |

## Upgrade test

The 66 old migrations, then 61 invented records as the old version wrote them, then the 9 new migrations. All 1296 old values were compared one by one, not only counted. Changed: the shop name "CleannOrganics" to the approved "Cleann Organics", and its change date. Nothing else.

The records include Hindi text, quotes, a deleted product, an inactive owner, a Google account, each old payment method, a refund from before refund records, a rejected UPI payment, a second Razorpay payment and all old return statuses.

**Still open:** the same comparison on a copy of the real database without personal data. `tests/Upgrade/run.php` can not do that by itself; see [deployment-hostinger.md](deployment-hostinger.md), step 3.

## Existing tests that were changed

None was removed. On 27 December three tests were changed that expected **free shipping when no charge is saved**, the fault you asked me to correct: one each in `CartTest`, `CheckoutTest` and `StorefrontOffersTest`. They now expect ₹60.

Changed earlier: `AdminModulesAuditTest` (the staff and log pages are real now, so it checks them instead of the "not implemented" notice), `MailRecoveryTest` (new email page), `NimbusPostFulfilmentTest` (booking instead of tracking needs a warehouse), `StorefrontQaOctoberTest` (counts logos without search-engine data), and `tests/TestCase.php` (signs staff in to the admin panel, and stops when the database is not a test database).

## Limits

- Razorpay, NimbusPost, Google and the mail server were stand-ins. **Nothing here proves that they work live.**
- No real money, parcel or customer email was involved, and production was not touched.
