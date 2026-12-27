# Storefront and admin redesign (December 2026)

Built on commit `6c50a33`. Three database migrations are waiting for production (see Deploy). Design rules: [design-system.md](design-system.md). Configuration steps for Razorpay, NimbusPost, email and Google: [go-live-guide.md](go-live-guide.md).

## What the audit found

| Area | Problem | Now |
|---|---|---|
| Storefront | Several card, button and heading styles from the template | One design layer, one product card |
| Home page | A missing countdown plugin stopped the script before the sliders started | Removed; sliders run |
| Phones | Long page to reach "Add to cart" | Bottom navigation, sticky buy and checkout bars |
| Admin dashboard | Few figures, no dates, UTC day boundaries | Date ranges, definitions, charts, India time |
| Admin orders | No screen could mark a Cash on Delivery order as paid, so COD never counted as revenue | "Record cash received" on delivered COD orders |
| Admin tables | Widened the whole page on phones | Scroll inside their own box |
| CSV exports | A customer name starting with `=` could run as a formula in Excel | Exported as plain text |
| Accessibility | 386 admin form labels not linked to their field; grey text too pale | Linked; contrast fixed |

## Requirement matrix

Done = built and covered by tests or a browser check. Partial and Not built say why.

| Requirement | Status | Note |
|---|---|---|
| Existing functions, SEO, guards, payments, NimbusPost rules | Done | Covered by the existing test suite |
| Header, search suggestions, navigation | Done | |
| Homepage sections, on/off switches | Done | Settings → Homepage & offers |
| Product card, shop, filters, sorting | Done | |
| Product page, gallery, Buy Now | Done | Buy Now keeps the cart and never creates an order by itself |
| PIN code check | Done | Hidden while NimbusPost is not configured |
| Complementary products | Partial | No data says which products go together; Related Products is shown |
| Mobile navigation and sticky bars | Done | Browser emulation only |
| Cart, checkout, coupons | Done | |
| Customer account | Done | No cancel, return or refund buttons, because those processes do not exist |
| Admin menu, search, notifications, dialogs | Done | |
| Admin dark mode | Not built | Optional in the brief |
| Dashboard | Done | No visitors or conversion rate: the shop does not record visits |
| Products: filters, bulk actions, variant overview | Done | Bulk delete left out on purpose |
| Orders: search, filters, payment facts, notes, history | Done | Who made each change is not recorded |
| Customer overview | Done | |
| Razorpay page | Done | Existing page restyled; times now in India time |
| Integration status page | Done | "Connected" only after a check that really ran |
| Appearance | Done | Logos, slides, benefits, promo banner, FAQ image, sections |
| Reports | Done | Sales, orders, products, categories, customers, inventory, payments, shipments, coupons, returns |
| Roles and permissions | Not built | Labelled "Not in use" in the menu |

## Changes in behaviour

- **Cash on Delivery revenue.** Once a superadmin records the cash, the order is marked paid and counts as revenue. The amount must match the order, and who did it is kept. Definitions: [business-metrics.md](business-metrics.md).
- **Dates.** The admin and customer order pages show India time (`STORE_TIMEZONE`, default `Asia/Kolkata`). Reports and the dashboard use India days, so totals near midnight can move by one day against older exports.
- **Bulk product changes** ask for confirmation.

## Evidence before release (2026-12-20)

1,164 automated tests pass, none skipped, all 82 test files run (in batches, because the machine is short of memory). Payments, shipping, Google and email are simulated in these tests; nothing was checked with the real services.

| Area | Covered by (in `tests/`) |
|---|---|
| Google Sign-In, testers-only mode | `Feature/Auth` (Google tests) |
| Customer and admin sign-in, session limits, forgot password | `Feature/Auth`, `Feature/Admin/AdminSweepAndSecurityTest` |
| Guest cart recovery, coupons, price and stock rules | `Feature/Storefront` (cart and checkout tests), `CommerceQaRegressionTest` |
| Free shipping at 499, 60 below, coupons, zone rates | `Feature/Storefront/FreeShippingThresholdTest` |
| Razorpay modes, amount check, webhook, test customers only, test orders never ship | `Feature/Api`, `Feature/Storefront`, `Feature/Shipping` |
| COD cash: who, when, amount, once only, history | `Feature/Admin/CodPaymentRecordingTest` |
| NimbusPost payload, COD amount, duplicate bookings | `Feature/Shipping/NimbusPostFulfilmentTest` |
| MRP, discounts, ratings, marketplace prices | `Feature/Storefront/ComparisonPricingAndRatingTest`, `Feature/Marketplace` |
| Sharing, canonical address, sitemap, www redirect | `Feature/Storefront` |

Browsers: 18 interactions (cart, checkout steps, menus, search, compare, share and others) pass in Chrome, Firefox and WebKit. Pages were measured at 11 widths from 320 to 1920 px without sideways scrolling. Text contrast was measured on 45 pages. Real phones were not used.

Found and fixed in the final review: "Compare prices" on product cards did nothing; the phone banner cut off its button and the lettering in some pictures; the "added to cart" notice covered the buttons of the open cart; five FAQ answers promised things that do not exist; a few texts were too pale.

## Deploy

> History: these steps were for the release of 20 December. For the current release use [deployment-hostinger.md](deployment-hostinger.md).

Nothing here runs by itself. Run it over SSH on the Hostinger server, one block at a time. Stop if a line fails.

**1. Back up.** Note the commit that is printed: it is the rollback commit (production ran `fbe5850` when this was written).

```
APP=~/domains/cleannorganics.com/cleann_organics
WEB=~/domains/cleannorganics.com/public_html
STAMP=$(date +%F-%H%M); mkdir -p ~/backups
cd $APP && git rev-parse --short HEAD && git status --short
cp .env ~/backups/env-$STAMP
mysqldump -u DB_USER -p DB_NAME | gzip > ~/backups/db-$STAMP.sql.gz
tar -czf ~/backups/web-$STAMP.tar.gz -C $WEB css js assets images
gzip -t ~/backups/db-$STAMP.sql.gz && ls -lh ~/backups      # the dump must not be near 0 bytes
```

**2. Code and database.**

```
php artisan down
git pull --ff-only origin main
composer install --no-dev --optimize-autoloader
php artisan migrate:status --pending                        # expect exactly the three below
php artisan migrate --force
```

| Migration | Effect |
|---|---|
| `2026_12_19_120000_use_live_free_shipping_amount_in_faq` | Rewrites the amount in one FAQ answer |
| `2026_12_20_100000_create_payment_audits_table` | Adds one new, empty table |
| `2026_12_20_110000_remove_promises_the_shop_does_not_keep_from_faqs` | Corrects five FAQ answers, only where the old wording is unchanged |

**3. Public files.** `public_html` is a separate copy that `git pull` does not update. These 12 files changed; `share.js` is copied again because the live one answers 403.

```
mkdir -p $WEB/images/placeholders
for f in css/storefront.css js/storefront.js js/product.js js/cart.js js/compare-prices.js js/home1.js js/main.js \
  js/wishlist.js js/share.js images/placeholders/product.svg assets/css/admin-panel.css assets/css/admin-custom.css \
  assets/js/admin-panel.js; do cp $APP/public/$f $WEB/$f && chmod 644 $WEB/$f && cmp $APP/public/$f $WEB/$f; done
```

`cmp` prints nothing when a copy is correct.

**4. Caches, then open the site.**

```
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
curl -sI "https://cleannorganics.com/js/share.js?check=$(date +%s)" | head -1        # expect 200
curl -sI "https://cleannorganics.com/css/storefront.css?check=$(date +%s)" | head -1  # expect 200
```

## Roll back

```
cd $APP && php artisan down
git checkout ROLLBACK_COMMIT
composer install --no-dev --optimize-autoloader
tar -xzf ~/backups/web-STAMP.tar.gz -C $WEB
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

- Going back to `fbe5850` also removes the defect fixes of commit `2dc4b97`.
- Do not run `migrate:rollback`: it would delete the payment records. The extra table does no harm to the old code.
- With the old code, the FAQ "Do you offer free shipping?" shows `{free_shipping_threshold}` as plain text. Type the amount in Admin → FAQs.
- Restore the database backup only if data is wrong: orders placed since the backup would be lost.

## Environment

No new `.env` value is required. Optional: `STORE_TIMEZONE` (default `Asia/Kolkata`).

## Check after deployment

1. Home, shop, a product, FAQ and contact open without missing styles, on a computer and a real phone.
2. Search suggestions appear. Add to cart, change the quantity, remove.
3. A cart of ₹499 ships free; below that shows ₹60.
4. Buy Now with something already in the cart: both items are in checkout. Stop before Place Order.
5. Sign in, open an old order and check its date.
6. Admin: the dashboard, one order, one product and Settings → Integrations open.
7. Compare last month's paid revenue with the Razorpay and bank records.
8. The browser console shows no red errors, and `/js/share.js` answers 200.
