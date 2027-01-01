# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project overview

Cleann Organics is a Laravel 12 e-commerce application (storefront + admin back-office) using Blade views, Tailwind CSS, and Vite. Auth scaffolding comes from Laravel Breeze; roles/permissions use `spatie/laravel-permission`; social login uses `laravel/socialite`; API tokens use `laravel/sanctum`.

## Commands

Local dev (PHP server + queue worker + log tailer + Vite, all concurrently):
```
composer dev
```

Run the full test suite (clears config cache first):
```
composer test
# or directly:
php artisan test
```

Run a single test file / filter by name:
```
php artisan test tests/Feature/Auth/AuthenticationTest.php
php artisan test --filter=test_users_can_authenticate
```

Frontend asset build:
```
npm run dev     # Vite dev server
npm run build    # production build
```

Other common Artisan commands:
```
php artisan migrate            # run migrations (SQLite by default in tests/CI; MySQL locally per .env)
php artisan migrate:fresh --seed
php artisan tinker
```

Lint/format PHP (Laravel Pint, config default — no custom `pint.json`):
```
vendor/bin/pint
```

There is no JS linter configured (no ESLint/Prettier config present).

## Architecture

**Storefront and admin are both routed through `routes/web.php`, but almost none of it is controller-backed yet.** Nearly every route — storefront pages (`/shop`, `/product-details`, `/shopping-cart`, etc.) and the entire `/admin` prefix (catalog, inventory, sales, customers, shipping, CMS, reports, administration, settings) — is a bare `Route::view(...)` or inline closure returning a Blade view with no data passed in. The only real controllers are Breeze's `app/Http/Controllers/Auth/*`, `ProfileController`, and a stray `TrialController`. When implementing a feature, expect to be adding the controller, form request, and route-model binding for a view that already exists and already has markup — not building the view from scratch.

> **This paragraph is now stale for large parts of the storefront** — checkout, cart, wishlist, orders, blog (`/bloglist`, `/singleblog/{slug}`), product/shop pages, and payments are all real, controller-backed, and tested. See "Storefront, Payments & Blog — Production Readiness Status" below for the current, verified state before assuming a given storefront route is still a bare view.

**Eloquent models exist for the full commerce domain but most have no controllers using them yet** (`app/Models`): `Product`, `ProductVariant`, `ProductVariantImage`, `ProductSpecification`, `ProductReview`, `Category`, `Tag`, `Coupon`, `Cart`/`CartItem`, `Order`/`OrderItem`, `Payment`, `Address`, `Wishlist`, `ReturnRequest`/`ReturnItem`, `ShippingZone`/`ShippingRate`, `TaxRate`, plus CMS models `Blog`/`BlogCategory`/`BlogTag`, `Page`, `Faq`, `TeamMember`, `Testimonial`, `ContactMessage`. `User` has `role`/`status` columns plus Spatie `HasRoles`. Check `database/migrations` for the authoritative schema/columns before assuming a model's shape.

**Admin views live in three related-but-distinct trees under `resources/views`:**
- `admin/` — the actual integrated admin panel wired up in `routes/web.php`, wrapped by the `<x-admin-layout>` component (`resources/views/components/admin-layout.blade.php`), which pulls in `admin/partials/header.blade.php`, `sidebar.blade.php`, `footer.blade.php`. This is where feature work happens.
- `admin-src/` — the original purchased HTML admin template source (raw HTML/SCSS/JS, not part of the Laravel build) — reference material only.
- `admin-dist/` — a partially Blade-ified conversion of the template — reference material only.

When adding a new admin page, follow the existing pattern in `admin/<module>/<entity>/{index,create,edit,show}.blade.php` and reuse `resources/views/components/admin/*` (`breadcrumb`, `page-header`, `table-card`) rather than the `admin-dist`/`admin-src` markup directly.

**Storefront layout** uses `resources/views/layouts/app.blade.php` / `guest.blade.php` (Breeze-style) alongside a separate `resources/views/components/layouts/{header,footer,app}.blade.php` set used by the public-facing pages (home, shop, blog, etc.) — check which layout a given top-level view (`home.blade.php`, `shop.blade.php`, ...) actually extends before editing shared chrome.

**Database**: `.env`/`.env.example` default to MySQL (`cleannorganics`), but CI and `composer test` run against SQLite (`database/database.sqlite`) — keep migrations/queries portable across both.

## Admin backend module status

Status below reflects this repo's actual git state (verify with `git log`/`grep -r Controller app/Http/Controllers`/`ls app/Http/Controllers/Admin` before trusting it — work may exist in other environments, e.g. Claude Code Web sessions, that was never pushed here). New controllers/requests live under an `Admin` sub-namespace — follow that convention for any remaining work.

**Done, with full CSV + XLSX import/export** (`Import`/`Export`/`Add …` actions on the list page; import screen has Download Sample Template, accepted-format help, row-level error/skip reporting; shared parsing via `app/Services/Admin/SpreadsheetImportReader.php`, shared CSV output via `app/Services/CsvExporter.php`):
- Categories (`CategoryController`) — parent/child hierarchy (`parent_id`, self-referencing, `nullOnDelete`), manual `sort_order`; delete blocked if the category has products or child categories.
- Products (`ProductController`) — category/tax-rate/tag relationships, specifications (`syncSpecifications()`, no separate "Product Specifications" module/controller).
- Product Variants (`ProductVariantController`) — tiered pricing, default-variant enforcement, stock/unit/status rules.
- Product Tags (`TagController`) — slug uniqueness, soft deletes; import creates tags only, never touches the `product_tag` pivot.
- Coupons (`CouponController`, under Sales) — `used_count` is import-excluded (always starts at 0); strict `YYYY-MM-DD` dates; percentage/fixed value caps match `StoreCouponRequest`.
- Shipping Zones (`ShippingZoneController`) — includes free-text `zone_type` field (nullable at DB level for legacy rows, required via validation); import-only duplicate detection on `name+state+city+pincode` (zone_type excluded); creates zone records only, never `ShippingRate`/`ShippingMethod`.

**Done, CRUD only** (no import/export):
- Tax Rates, Shipping Methods, Shipping Rates (child of Shipping Zones via `shipping_zone_id`), Blogs, Blog Categories, Blog Tags, Pages, FAQs, Team Members, Testimonials, Settings, Contact Messages (inbox-style: view/status/delete), Customers + Customer Addresses/Wishlists, Dashboard.
- (2026-09-20) **Hero Slides** and **Benefits Strip** (both `HomeBannerController` over the one `home_banners` table, split by `section`; `?section=hero|benefit`), **Reels** (`ReelController`), **Settings → Storefront & Offers** (`SettingController::storefront`), plus a forward-only order status action on `admin.sales.orders.show` (`SalesOrderController::updateStatus`) — see "Storefront offers, homepage & vouchers" below.

**Done, export only** (no import, no manual create — records originate elsewhere): Product Reviews, Inventory (stock levels/low-stock/out-of-stock), Sales Orders, Returns. Sales Payments is export-only for record creation, but (2026-09-12) its detail page (`admin.sales.payments.show`) now also has a real Verify/Reject action for `manual_upi` payments — see "Storefront, Payments & Blog" below.

**Reports** — real controllers (sales/orders/products/customers/inventory/payments/coupons/returns), each with export.

**Administration** (2026-12-26): staff users, roles, permissions and activity logs are real. See "Operations release" below.

**Known gaps:** `ShippingMethod` is not connected to checkout; Stripe is not integrated; the way back of a return is recorded by hand (no NimbusPost reverse API confirmed).

Update this list as work lands — don't rely on chat history to track this.

## Storefront, Payments & Blog — Production Readiness Status (UAT phase, updated 2026-09-12)

Verified, tested state as of this phase — supersedes any earlier assumption that storefront routes are still bare `Route::view(...)` for the areas covered here (checkout, cart, wishlist, orders, blog, product/shop pages, payments are all real, controller-backed, and tested).

**Automated tests**: 593 passing, 0 failing as of 2026-09-20 (`php artisan test`; was 543 on 2026-09-12). Includes new coverage added this phase for Razorpay payments, the webhook, blog, image-fallback behavior, admin wishlist scoping, and (2026-09-12) the Manual UPI submit/verify/reject/resubmit lifecycle and private-disk proof storage/access-control.

**COD** — fully functional, unchanged, works independently of the other two payment methods. Order placed with `payment_status: pending`; admin marks paid at fulfillment.

**Manual UPI** (`manual_upi`) — **LEGACY since 2026-10-18: no longer offered at checkout** (`CheckoutService::PAYMENT_METHODS` = razorpay, cod, bank_transfer; UPI is taken through Razorpay Checkout). Everything below still works for *existing* manual_upi orders (pay-upi page, UTR resubmit, private proofs, admin verify/reject) so no historical order breaks. Original design, added 2026-09-12: customer picks it at checkout → order placed `payment_status: pending` → redirected to `/orders/{order}/pay-upi` showing a QR code + the admin-configured UPI ID (`Setting::cached('payment')['upi_id']`, wired up on the previously-dead Admin Settings → Payment → "Manual UPI Payments" card) and an amount built from `order.grand_total`. Customer submits a UPI transaction/UTR reference (required) and an optional payment-screenshot upload, then waits — **never auto-marked paid**. Admin reviews on the Sales → Payments detail page (`admin.sales.payments.show`) and either **Verifies** (→ `payment.status=paid`, `order.payment_status=paid`, `order.order_status` flips `pending→confirmed`, mirrors Razorpay's capture) or **Rejects** with a required note (→ `payment.status=rejected`; `order.payment_status` deliberately stays `pending`, not `failed`, since the customer can resubmit from the same pay-upi page). `payments.status` moved from a fixed DB enum to `string(20)` (migration `2026_09_12_083733_add_manual_upi_support_to_payments_table`, same enum→string rationale as the Sept-12 `payment_method` migration) to add the `rejected` value without another schema change; `orders.payment_status`/`order_status` were deliberately left untouched — the `rejected` detail lives only on the `Payment` row, keeping payment status and order/shipping status on their existing separate tracks.

Payment-proof screenshots are stored on the **private `local` disk** (`storage/app/private/manual-upi-proofs/`), never `public` — there is no direct public URL. They're served only through authorized, authenticated controller routes (`orders.manual-upi.proof` re-checks order ownership; `admin.sales.payments.proof` sits inside the `superadmin`-gated admin route group) via `ManualUpiPaymentService::streamProof()`. Uploads are validated with Laravel's `image` + `mimes:jpeg,jpg,png,webp` + `max:2048` rules (rejects anything whose actual bytes aren't a real image, regardless of extension/claimed MIME type — blocks disguised executable uploads); stored filenames are server-generated UUIDs, the client's original filename/extension is never trusted or persisted. A resubmitted screenshot deletes the previous file from disk so retries never leave orphans.

**Bank Transfer** — unchanged: a real, working manual payment method (order placed `pending`, admin marks paid manually later) with no customer proof upload; since 2026-10-06 an admin verifies or rejects it on Sales → Payments → detail (same actions as Manual UPI), and it cannot be fulfilled until verified. Since 2026-10-18 the order page shows the admin-configured bank account (Settings → Payment → Bank Transfer, `App\Services\Payment\BankTransferDetails`) for unpaid bank-transfer orders. The legacy `upi` and `manual_upi` values are **rejected** for new orders (existing rows keep displaying).

**Razorpay** — code-complete, not yet configured:
- Server-side order creation (`App\Services\Payment\RazorpayService::createOrder()`), client-side Checkout.js (`resources/views/orders/pay.blade.php`), server-side payment-signature verification, and a signed webhook (`POST /api/webhooks/razorpay`, `App\Http\Controllers\Api\RazorpayWebhookController`) subscribed to `payment.captured`/`payment.failed`.
- Idempotent capture/fail/cancel state transitions live in `App\Services\Payment\RazorpayPaymentService` — safe against duplicate webhook deliveries and repeated client callbacks (never re-processes an already-paid Payment).
- `payments`/`orders`.`payment_method` changed from a fixed DB enum to `string(20)` (migration `2026_09_12_053224_add_razorpay_support_to_payments_and_orders_tables`) so a new gateway never needs another schema migration just to add an allowed value.
- **Still requires configuration before it will work**: `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` in `.env` (currently blank placeholders in both `.env` and `.env.example` — no real credentials committed). Until populated, selecting "Pay Online (Razorpay)" at checkout fails gracefully (order stays `pending`, friendly retry message) rather than erroring.

**Blog** — 100% database-driven on the public site. `Storefront\BlogController` (`/bloglist`, `/singleblog/{slug}`) replaces the old static-markup views entirely; `Blog::scopePublished()` (mirrors `Product::scopePublic()`) excludes draft/archived/future-scheduled posts. Verified: draft/archived/future posts 404 on direct slug access and don't appear in listings; unknown slugs 404; category/tag/search filters and pagination are real queries. `BlogSeeder` (idempotent, `updateOrCreate`-keyed) seeds demo content — **explicitly placeholder**, not real editorial content. The homepage's separate "Latest News" section is unrelated — a live external NewsData.io feed with its own documented emergency-only static fallback, not part of the Blog CMS.

**Cart & Wishlist** — real service-layer implementations (`CartService`, `WishlistService`): guest (session) + authenticated (DB) carts, login-merge listener, tier pricing, stock clamping, coupon application shared between cart page and checkout. Wishlist heart-toggle is AJAX (no page reload) on product cards and PDP, matching cart's existing no-reload behavior (`public/js/wishlist.js`). Admin `CustomerWishlistController::destroy` ownership-scoping gap fixed.

**Responsive/mobile fixes completed this phase**:
- CRITICAL: checkout page's Delivery Address/Payment Method/Order Review no longer disappear (`display:none`) on any viewport ≤991px.
- Product-detail add-to-cart row wraps instead of forcing horizontal scroll on phones.
- Blog card images and the blog-detail tag row no longer overflow the viewport on mobile.
- Header verified overlap-free and overflow-free at 1440/1024/768/430/375px.
- Mobile hamburger menu and mini-cart drawer no longer both stay open at once.
- `/verify-email` migrated off unbranded stock Breeze/Tailwind layout onto the site's real layout.
- Dead footer "My Account" links wired to real routes; order-history pagination switched from Laravel's default Bootstrap-5 view to the site's own branded pagination partial (`vendor.pagination.shop`).
- Two fully unreachable Breeze auth views deleted (`auth/login.blade.php`, `auth/register.blade.php` — routes always redirected to `/sign-in`/`/create-account` before rendering them).

**Image fallback** — `storage_image_url(?string $path, string $fallback): string` (`app/helpers.php`) guards every storefront image: falls back to a bundled local asset whenever the referenced file doesn't actually exist on the `public` disk (not just when the DB relation is null, the previous incomplete check). Applied across product cards, PDP gallery, shop, home, header/footer logo, cart/checkout/orders/wishlist thumbnails, and all blog images. Several fallbacks previously pointed at the external `https://placehold.co` service (a single point of failure); replaced with bundled local assets. **Admin panel still has the same unguarded pattern in ~15 views** (products, variants, blogs, team members, testimonials, customer avatars, inventory lists) — not yet fixed, lower priority (staff-facing).

**Production media storage — decision still required**: locally, `storage/app/public/variants/` doesn't exist at all even though 98 `ProductVariantImage` rows reference paths there (DB populated without its accompanying media files — a data-sync gap, not a code defect; the upload code path itself is tested and correct). Before go-live: (1) decide local-disk vs S3 for the `public` filesystem disk, (2) confirm deployment actually syncs `storage/app/public` (not just the database), (3) **run `php artisan storage:link` on the production server** — not documented anywhere in this repo, and without it every image (even freshly uploaded ones) breaks site-wide.

**Still required before go-live**:
- Real product images (re-upload/migrate — this DB's image records reference files that don't exist in this environment)
- Real blog posts (the 6 seeded ones are explicitly placeholder/demo content)
- Production email configuration (`MAIL_MAILER=log` currently — verification/password-reset emails aren't actually delivered)
- A live Razorpay test-mode payment round-trip, once real test keys are added (code/logic verified via automated tests, never an actual Razorpay sandbox call)

**Go-live checklist** (summary — see chat history for the full itemized version):
- READY: COD, Razorpay code (pending keys), Manual UPI (needs admin to set a UPI ID — see below), blog, cart/wishlist, header at all breakpoints, image-fallback protection, checkout mobile layout, account/order pages, auth pages.
- NEEDS CONFIGURATION: Razorpay env vars + webhook registration, Admin → Settings → Payment → set a real UPI ID (checkout Manual UPI otherwise shows a graceful "unavailable" message instead of a QR code), `storage:link` on production, media storage strategy.
- NEEDS REAL DATA/CONTENT: product images, blog posts.
- NEEDS MANUAL TESTING: live Razorpay sandbox payment, real email delivery, a real Manual UPI submit → admin verify/reject → resubmit round-trip (UAT steps below).
- BLOCKERS: none identified.

## Storefront offers, homepage & vouchers (added 2026-09-20)

Business rules live in **one place**: `App\Services\Storefront\StorefrontSettings` (typed reader over the admin-editable `storefront` settings group — Admin → Settings → Storefront & Offers). Cart, checkout, shipping, vouchers and the homepage all read it, so they cannot disagree.

- **Prices are tax-inclusive.** The admin/listed price is the final customer price; GST is only a *breakup* extracted backwards (`amount × rate ÷ (100 + rate)`, per line, after its share of any coupon) into `orders.tax_amount` / `order_items.tax_amount`. It is never added to `grand_total` (`CheckoutService::taxAmount()`, `includedTaxByLine()`). Cart/checkout/PDP say "Inclusive of all taxes".
- **Shipping / offers** are judged on `CheckoutService::eligibleAmount()` = subtotal − discount, before shipping. Below the free-shipping threshold (₹499, confirmed 2026-12-19; an order of exactly ₹499 ships free) the existing zone/rate logic applies unchanged, falling back to the admin `flat_shipping_charge`. A missing, zero or unusable saved amount uses `StorefrontSettings::DEFAULT_FLAT_SHIPPING_CHARGE` (₹60, approved 2026-12-27) / the ₹499 default, never free shipping. Two offers only: ≥₹499 free shipping + gift; ≥₹999 free shipping + gift + ₹150 voucher (`StorefrontSettings::offers()`, rendered by `<x-frontend.offer-bar>` on cart and checkout).
- **₹150 voucher** = an ordinary `Coupon` (fixed, `usage_limit` 1) with `user_id` (only that customer can redeem) and `source_order_id` (UNIQUE — makes issuing idempotent at DB level). `VoucherService` issues it from an `Order::updated` hook in `AppServiceProvider` when `order_status` first becomes `delivered`, from any code path that saves the model. Validity days / min order are admin-configurable (validity defaults to 365 days, not client-specified).
- **Reviews**: only a customer with a **delivered** order containing the product, once per product (`ReviewEligibility`, enforced in `StoreProductReviewRequest`; also gates the "Write a Review" links on order pages).
- **COD wording**: customers see "Payment on Delivery" via `Order::customerPaymentLabel()`; the stored `payment_status` stays `pending`. Admin screens use the raw value. Dashboard "Total/Active Orders" link to `/order-history` and `/order-history?status=active` (`Order::ACTIVE_STATUSES`).
- **Add-to-cart toast**: `public/js/cart.js` builds it (textContent only) from the server JSON (`productName`, `addedQuantity`, `itemCount`, `cartTotal`, `cartUrl`) — the browser never computes a total. Home loads `cart.js` too.
- **Homepage sliders — one table, no second system**: `home_banners.section` = `hero` (main slideshow) or `benefit` (trust strip under it); future homepage sliders reuse it. Admin: Hero Slides / Benefits Strip (CMS). Columns beyond the basics: `icon` (built-in SVG key from `HomeBanner::ICONS`, rendered by `<x-frontend.benefit-icon>`), `alt_text`, `opens_new_tab`, `mobile_image`, `link_type` (`product|category|tag|url|none`). Images: public disk `home-banners/`, server-generated names, replaced/removed/deleted files are cleaned up. A benefit description may contain the token `{free_shipping_threshold}` (resolved by `HomeBanner::renderedSubtitle()`) so the Free Shipping card always follows the real threshold. Both sections render nothing when they have no active items. Sliders are initialised in `public/js/home1.js` (`.home-hero__slider`, `.home-benefits__slider`).
- **Seeders (production-safe, run once each)**: `HomeBenefitSeeder` (4 cards) and `HomeHeroSeeder` (3 slides; optimised WebP copies of the Clean Organics lifestyle photos live in `database/seeders/assets/home-hero/`, copied onto the public disk). Each records a flag in `settings` (`home_benefits_seeded` / `home_hero_seeded`) and seeds only into an empty section, so re-runs never duplicate or overwrite admin edits.
- **Tag-driven homepage collections**: "100% Bio-Enzyme Products" and "365 Days Lowest Price" show products carrying the Product Tag slugs `bio-enzyme` / `365-days-lowest-price` (`ProductCatalogService::TAG_*`); hidden until curated. "Sale of the Month" (formerly Hot Deals) is hidden while no product is genuinely discounted. "Explore Our Range" (Under ₹10/₹50/₹99) links to the shop's existing `max_price` filter, counts from the same price rule (`ProductCatalogService::priceBands()`).
- **Reels** (`reels` table, Admin → CMS → Reels): each ties to a real product/variant; "Add to Cart" uses the normal cart endpoint. Videos are either an upload (≤30 MB) or a URL — the original 112 MB source video has **not** been optimised/used (no `ffmpeg` locally); the section stays empty until a reel is added in admin.
- **Newsletter removed** everywhere (sections + popup). **Contact Us**: `Storefront\ContactController` saves a `ContactMessage` (validation, honeypot, `throttle:5,1`); address/email/phone come from Admin → Settings → General company fields, hidden when unset. About Us no longer uses the stock farmer photo.
- **Storefront CSS**: still no build step — this phase's styles are in `public/scss/components/_storefront-offers.scss`, mirrored verbatim at the end of `public/css/style.css` (the served file). Edit both.
- **Shipping provider**: NimbusPost only — see "Shipping — NimbusPost only" below (the old "Shipping Partner: Velocity" labels were removed).
- **Local dev gotcha**: local `APP_URL=http://localhost` does not include the `/cleann_organics/public` subfolder, so `Storage::url()` image URLs 404 in a browser (existing product images too). Not a code bug — production `APP_URL` is correct. To eyeball locally: `APP_URL=http://127.0.0.1:8000 php artisan serve`.

**Production gotchas learned the hard way (2026-09-20/21)**:
- **Production DB is MariaDB with `ONLY_FULL_GROUP_BY`; never `GROUP BY products.id` over `products.*`** (error 1055 — MariaDB has no functional-dependence detection, unlike the SQLite test DB and unlike MySQL 5.7+). The shop's price/rating filters are plain `WHERE` conditions on correlated subqueries (`ProductCatalogService::EFFECTIVE_PRICE_SUBQUERY` / `APPROVED_RATING_SUBQUERY`), never `GROUP BY`/`HAVING`. `ShopTest` asserts the listing SQL contains neither (SQLite can't catch this by results). Local dev DB is also MariaDB with that mode, so `/shop?max_price=50` reproduces it locally.
- **Live `public/` is a separate copy: `~/domains/cleannorganics.com/public_html` ≠ repo `~/domains/cleannorganics.com/cleann_organics/public`.** `git pull` updates Blade/PHP but NOT the served CSS/JS. After any change under `public/css` or `public/js`, copy those files to `public_html` (never assume). New HTML + old CSS once blew the site out (a 1600px logo and a 1080px product image rendered at natural size). Defences now in code: new-component images carry inline `max-width`/`max-height` guards, and the storefront `style.css`, `home1.js`, `cart.js` load through `admin_asset()` (filemtime `?v=`). `public/js/wishlist.js` was never synced originally (404 on live) — verify with a scan of asset URLs when in doubt.
- **Product-card image-link CSS must stay child-scoped** (`.cards-md__img-wrapper > a`, and the `--two/--three/--four` variants). The descendant form `… a` also matched the quick-view eye link (`<a class="action-btn">`) and stretched it into a 40×300 green pill. `StorefrontLayoutTest` guards this.
- **Header/footer logos are elastic** (`height:auto; max-height; max-width:min(…,100%)`, `min-width:0` up the flex chain) so a wide uploaded logo can't push the cart off a 320px screen. The uploaded logo canvas often has large transparent margins (live one: artwork = 25% of image height) — crop the file rather than raising CSS sizes.
- **Hero frame follows the uploaded art, never a fixed banner ratio.** `.home-hero__media` uses `aspect-ratio: var(--hero-ratio)` (desktop) / `var(--hero-ratio-m)` (≤767px), computed from the FIRST slide's real image via `HomeBanner::imageRatio()` (cached per file version, clamped 1.4–3.2 / 0.75–1.8, fallback 8:3). A fixed 8:3 frame used to crop 16:9 uploads by a third and cut embedded text. Per-slide `text_position` (`left|right`, migration `2026_09_21_100000`) keeps the text card off the subject; a slide with no title/subtitle renders only the CTA button (`home-hero__text--cta-only`, no white card). Never scale/transform hero text.
- **Template leftovers are regressions, not content**: the About "team" (Cody Fisher…) is now `TeamMember` rows (section hidden when none), the About feature cards are the real Benefits Strip, the fake brand-logo strip (home + About), the blog "Our Gallery" tiles, the hardcoded homepage news fallback ("Curabitur…", `single-blog.html`) and `*.html` breadcrumb links are all gone. Homepage "Latest News" = external feed → else latest published `Blog` posts → else hidden. `StorefrontContentTest` guards all of this. Blog slugs on production are raw titles with spaces/quotes (data issue, still routable) — slugify new posts.
- **Product cards**: image frame is a square (`aspect-ratio: 1/1`, not a fixed pixel height — that made the ratio vary 0.86–1.35 across widths); card actions (wishlist/eye) are always visible on touch/≤991px (`@media (hover: none), (max-width: 991px)`); names reserve two lines (`min-height: 2lh`) so card heights stay equal.
- **Admin order print**: `GET /admin/sales/orders/{order}/print` (standalone view `admin/sales/orders/print.blade.php`, all CSS inline → no public asset to sync; `?auto=1` opens the print dialog). Reads stored order/payment/address-snapshot data only; older orders whose GST was added on top are labelled correctly.
- Responsiveness audit method that works: headless Chrome over CDP (`--remote-debugging-port`), 8 widths (1440–320) × guest+logged-in pages, measuring `documentElement.scrollWidth` vs viewport plus offender elements. Off-screen Swiper slides and off-canvas drawers are false positives; `scrollWidth == viewport` is the real test.

**Production deploy after pulling this phase**: `php artisan migrate --force`, then `php artisan db:seed --class=HomeBenefitSeeder --force` and `--class=HomeHeroSeeder --force`, `php artisan storage:link` (if missing), `php artisan optimize:clear` (settings are cached forever via `Setting::cached()`), then config/route/view cache. Backup the DB first; roll back by restoring the backup, not `migrate:rollback` (drops banner/reel data).

## Marketplace price comparison (added 2026-09-22)

Optional "Compare prices" beside our own price. Prices are **typed in by an admin** — nothing is scraped or fetched, and the UI never claims they are live.

- **Data**: `product_marketplace_prices` (product, optional `product_variant_id`, `marketplace` key, `selling_price`, `mrp`, `product_url`, `affiliate_url`, `is_active`, `sort_order`, `last_checked_at`) + `marketplace_clicks` (product, price, marketplace, source, created_at — **no IP/UA/user**). Uniqueness is (`product_id`, `variant_scope`, `marketplace`) where `variant_scope` is a NOT NULL mirror of the nullable variant id (0 = product-level), set in the model's `saving` hook — a unique index over a nullable column allows duplicates on both MariaDB and SQLite.
- **One source of truth**: `config/marketplaces.php` (`list`: label/enabled/domains, plus `click_sources`, `stale_after_days`) read via `App\Support\Marketplaces`. Never branch on "amazon"/"flipkart" in views. Adding Blinkit etc. = a config entry, no migration. Logos: drop `public/images/marketplaces/{key}.svg|png|webp|jpg` and `<x-frontend.marketplace-mark>` uses it; otherwise a fixed-height text wordmark (never hotlinked).
- **Variant rule** (`App\Services\Storefront\MarketplaceComparison::offersFor`): per marketplace, a listing for the exact variant wins, else the product-level listing. Only *visible* rows count (`Product::visibleMarketplacePrices` = active + priced; a disabled variant-specific row simply stops existing, so the product-level one then applies to that variant). Own price = `ProductVariant::headlinePrice()` (no pricing logic duplicated). **"Best Price" only when our price is strictly lower than every visible offer**; otherwise just "Official Store".
- **Storefront**: PDP block (`components/frontend/compare-offers`, mode `pdp`) is server-rendered for the default variant and every variant ships as `<template data-compare-variant>`; `public/js/compare-prices.js` swaps it on variant change (`ProductController::show` builds `comparePayloads`; `selectVariant()` calls `CompareOffers.showVariant`). Product cards (`<x-frontend.product-card source="…">`) get a "Compare prices" button + `<template>` only when the list eager-loaded `visibleMarketplacePrices` (**every product list must `with('visibleMarketplacePrices')`** — the card never lazy-loads); ONE shared native `<dialog>` is created by JS on first use (bottom sheet ≤575px). No offers ⇒ no section, button or dialog. No structured data / SEO change.
- **Outbound links**: only `GET /out/marketplace/{id}?src=…` (`MarketplaceRedirectController`): requires an active, priced, enabled-marketplace record on a public product, redirects to its stored `affiliate_url ?? product_url` (http/https only), logs a click (src whitelisted, else `product_card`), never reads a URL from the request, `noindex` + `no-store`, throttled. Links carry `rel="noopener noreferrer nofollow sponsored"`; raw destinations are never printed in page HTML.
- **Admin**: "Marketplace Pricing" card on Catalog → Products → Edit (`admin/catalog/products/_marketplace-pricing.blade.php`), **outside** the product `<form>`; add/edit in a native `<dialog>`, enable/disable and delete are their own requests (`ProductMarketplacePriceController`, `SaveMarketplacePriceRequest`, error bag `marketplace`; form field `display_order` deliberately differs from the product form's `sort_order` so old-input can't collide). Product URL must be on the marketplace's domains; affiliate URL may be any http(s) URL; selling price required only while active; price above MRP saves with a warning and shows no discount; `last_checked_at` is stamped on create or price change; admin-only "Price may be outdated" after 30 days. Product list shows a small "N Active" chip.
- **Assets to sync to `public_html`**: `public/css/style.css`, `public/js/compare-prices.js`, `public/assets/css/admin-custom.css`, and `public/images/marketplaces/*` if logos are added.

## Commerce QA pass (2026-10-06)

Real-browser QA (puppeteer + Chrome) against the imported local DB; regression tests in `tests/Feature/Storefront/CommerceQaRegressionTest.php`. Fixed:
- **Mobile cart drawer trap**: `main.js` bound the drawer X once at load, but `cart.js` re-renders `#mini-cart` after every AJAX add/remove, so the X went dead. Close is now a delegated listener (X, Escape, backdrop tap, focus back to the cart icon). The empty drawer shows **Continue Shopping** (→ `/shop`) and no dead Checkout button.
- **Coupon end date is inclusive** (`Coupon::expiresAt()/isExpired()/isWithinValidity()/scopeExpired()`). Admin dates are date-only (stored 00:00), so coupons used to die at the start of their last day, and one-day coupons never worked. Use these helpers, never `now()->between(start, end)`.
- **Duplicate Place Order**: `CheckoutController::store` holds a per-customer `Cache::lock`. A repeat submit that finds the cart already consumed is redirected to the just-placed order. The coupon usage limit is re-checked under `lockForUpdate` inside the order transaction. Place Order disables itself on submit.
- Cart lines link to `products.show?variant=ID`; `ProductController::show` preselects `?variant=` (own active variants only). The mobile cart cards are now clickable and show the variant.
- Empty cart no longer shows a shipping charge (`estimatedShippingAmount()` is 0 for an empty cart).
- Marketplace: an active listing needs a URL (product or affiliate) and a price > 0. `isDisplayable()` also requires a safe URL, so legacy URL-less rows never render a dead "View Deal".
- Security: the blog body renders through `App\Support\SafeHtml::clean()` (allowlist) instead of raw `{!! !!}`. Variant media accepts exact `image/jpeg|png|webp` only (an SVG renamed `.jpg` used to pass). `APP_DEBUG` defaults to false.
- `main.js` Swiper sections are guarded, so pages without the Swiper library (checkout/account/order) no longer throw.

**Payment/security hardening (2026-10-06, after the QA pass):**
- Razorpay: a payment is marked paid **only when Razorpay's reported amount (paise) and currency exactly match our stored `payments.amount`**. This check lives in `RazorpayPaymentService::markCaptured()`, under the existing row lock. The webhook uses its signed payload's `amount`/`currency`. The browser callback fetches the payment from Razorpay (`RazorpayService::fetchPayment()`, `GET /v1/payments/{id}`) because its signature doesn't cover the amount; browser-sent amounts are ignored. On a mismatch the payment stays pending, `failure_reason` says "Amount mismatch… Needs manual review" and `razorpay.amount_mismatch` is logged. If Razorpay can't be reached, nothing is marked paid and the webhook settles it. An already-paid payment is still a no-op.
- Shipping config for production: Admin → Settings → Storefront & Offers (`storefront` group): `free_shipping_threshold` = 499, `flat_shipping_charge` = 60. An active matching Shipping Zone/Rate takes precedence over the flat charge below the threshold.
- Search rate limit: the named limiter `storefront-search` (AppServiceProvider) is applied to `/shop`, `/category/{slug}` and `/bloglist`. Only requests with `?search=` count: 120/min per IP.

`public/js/main.js` now loads through `admin_asset()` (filemtime `?v=`), like `style.css`/`cart.js`, so a deploy busts browser caches. It still has to be copied to `public_html`.

## Shipping — NimbusPost only, Partner API v2 (added 2026-10-06, moved to v2 on 2026-10-07)

**NimbusPost is the only external shipping provider.** No other courier integration exists or should be added. Velocity was only ever three text labels, and they have been removed.

**Internal shipping vs. courier — keep them separate:**
- **Customer shipping charge** = storefront business rules only, unchanged. Admin → Settings → Storefront & Offers: `free_shipping_threshold` (₹499) and `flat_shipping_charge` (₹60 below it). An active matching `ShippingZone`/`ShippingRate` overrides the flat charge. NimbusPost's courier price (`price.total` from the booking) is never charged to customers.
- **Fulfilment** = NimbusPost, via the `shipments` table (`App\Models\Shipment`). `payment_status`, `order_status` and `shipments.status` are three separate tracks. Shipping code never writes `payment_status`.

**API contract source:** the official reference https://api-v2.nimbuspost.com/docs/reference/v2 (OpenAPI "NimbusPost — Partner API v2", 2.0.0). Base URL `https://api-v2.nimbuspost.com`, paths `/v2/...`.
- The older v1 flow (`api.nimbuspost.com/v1`, email/password login, then a Bearer token) is **no longer used**. It was rejected live with the dashboard's new API keys.
- **Auth:** headers `x-api-key` (key id, `npk_…`) **and** `x-api-secret` on **every** request. There is no token, signing, timestamp or nonce.
- **Key settings:** keys come from Dashboard → Settings → API Keys.
  - Role must be **`admin`**; a `viewer` key gets 401 on create, book and cancel.
  - `piiAccess` only unmasks PII in *responses*, so it is not needed for creating shipments.
  - An IP allowlist takes exact IPs only; a request from an IP not on the list gets 401.
  - The key stops working at `expiresAt`.
  - Rate limit is 60 requests per minute per key.
- **Envelopes:** success is `{success:true, data, meta.requestId}`; failure is `{success:false, error:{code, detail, status}}`. Branch on `error.code` (`UNAUTHORIZED`, `VALIDATION_FAILED`, `NOT_FOUND`, `RATE_LIMITED`).
- **Endpoints used:**
  - `POST /v2/serviceability`: packages with weight in **grams** and **required** L/W/H in cm, plus `orderValuePaise` for COD. `data.available[]` empty means not serviceable.
  - `POST /v2/orders`: creates the order without booking and returns `order_id`. Fields are `warehouse_id`, `shipping_address` (numeric `phone`/`pincode`), `items[{name, qty, price, sku}]`, `package` (weight in **kg**, plus required L/W/H), `payment_mode`, and `order_collectable_amount` for COD.
  - `POST /v2/shipments/book {order_id}`: returns `awb`, `courier_name`, `pickup_id`, `edd`, `label_url`, `tracking_url`.
  - `POST /v2/shipments/pickup {order_id}`: optional.
  - `GET /v2/tracking/{awb}`: returns the **latest event only**.
  - `POST /v2/shipments/cancel {awb, reason}`.
  - `GET /v2/warehouses`: used by `nimbuspost:check`.
- **Not used yet:** NDR (`/v2/ndr`) and webhooks (`/v2/webhooks`, HMAC-SHA256 `x-nimbus-signature`, dedupe on `x-nimbus-delivery`, events `order.created|order.updated|tracking.updated`). Both are documented and are a possible next phase.

**Code:**
- `config/nimbuspost.php` reads env and is cache-safe.
- `App\Services\Shipping\NimbusPostService` is the only HTTP client. Credentials go into headers only; headers and request bodies (PII) are never logged. Typed exceptions:
  - `NotConfigured`
  - `Unavailable` (timeout, 5xx or 429: outcome unknown)
  - `Rejected` (with `error.detail`)
  - `AuthenticationFailed` (shows the fixed message "NimbusPost authentication failed. Please verify API credentials.")
  - `MalformedResponse`
- `App\Services\Shipping\FulfilmentService` holds the business rules.
- Admin: `Admin\OrderShipmentController` and the partial `admin/sales/orders/_fulfilment.blade.php`.
- Customer: tracking block on `orders/show.blade.php`, showing NimbusPost's official tracking link and the expected delivery date.
- Commands:
  - `nimbuspost:check`: read-only. Shows each setting as set or missing, then calls `GET /v2/warehouses` to prove auth and to match `NIMBUSPOST_WAREHOUSE_ID`.
  - `nimbuspost:sync-tracking`: hourly via `routes/console.php`, which needs the `schedule:run` cron.

**Rules:**
- **Payment gate:** `Order::fulfilmentBlockedReason()`.
  - COD can ship once confirmed.
  - Razorpay, Manual UPI and Bank Transfer can ship only once `payment_status = paid`. Manual UPI and Bank Transfer are verified in Sales → Payments.
  - The same gate also blocks admin status moves for unverified prepaid orders.
- **Manual booking only**, from the admin order page. The admin must enter the packed parcel's **length, width and height**, which v2 requires.
- **No duplicates:**
  - `shipments.active_order_id` is UNIQUE and is claimed before any API call.
  - The NimbusPost `order_id` is stored as soon as `POST /v2/orders` returns. A failed booking (for example "No serviceable courier") keeps it, so the **retry re-books the same NimbusPost order on the same shipment row**.
  - A retry also reuses the latest failed row instead of adding a new one.
  - A timeout → `creation_unconfirmed`, slot kept. The admin checks the panel, then releases it.
- **Tracking:**
  - v2 documents no full status list, so internal status changes only for the documented order statuses `booked` and `cancelled`, or when `shipment.pickedAt` is set (→ `in_transit`, no longer cancellable).
  - Everything else is stored raw: `provider_status` = `latest.statusCode`, history = latest events. It is shown as NimbusPost's own text.
  - **Delivery is not inferred** from tracking; admins mark orders delivered as before.
- **Checkout serviceability:**
  - Runs only when NimbusPost is configured.
  - Uses `NIMBUSPOST_SERVICEABILITY_PACKAGE_CM` (default 10,10,10, the docs' example) because a cart has no parcel size. This size is never used for a booking.
  - "No courier" blocks the order; a timeout or error never does.

**Env** (placeholders in `.env.example`; real values only in `.env`):
- Required: `NIMBUSPOST_ENABLED=true`, `NIMBUSPOST_API_KEY`, `NIMBUSPOST_API_SECRET`, `NIMBUSPOST_WAREHOUSE_ID`, `NIMBUSPOST_PICKUP_PINCODE`. `NIMBUSPOST_BASE_URL` must be the v2 host or be omitted; a leftover v1 URL is reported as a configuration error.
- Optional: `NIMBUSPOST_AUTO_PICKUP`, `NIMBUSPOST_SERVICEABILITY_PACKAGE_CM`, `NIMBUSPOST_TIMEOUT`, `NIMBUSPOST_SERVICEABILITY_CACHE_MINUTES`.
- Legacy and unused, kept for rollback only: `NIMBUSPOST_EMAIL`, `NIMBUSPOST_PASSWORD`, and the old `NIMBUSPOST_PICKUP_*` address fields except `PINCODE`.

## Storefront QA pass (2026-10-18)

Root-caused fixes plus three admin-managed features. **875 tests passing, 0 failing** (`php artisan test` on SQLite, 2026-10-18; it was 788). Regression tests: `tests/Feature/Storefront/StorefrontQaOctoberTest.php`, `ComparisonPricingAndRatingTest.php`, `BankTransferPaymentTest.php`, `tests/Feature/Admin/PaymentSettingsTest.php`, and the NimbusPost additions in `tests/Feature/Shipping/NimbusPostFulfilmentTest.php`.

- **Header heart "line"**: a template divider (`.header__cart-item a { border-right }`) matched only the wishlist `<a>` because the cart is a `<button>`. Removed at the source (`scss/layout/_header.scss`, `scss/main.css`, `css/style.css`). The heart is `currentColor` like the cart icon.
- **Logos**: `general` settings `header_logo`, `footer_logo` (independent), `logo` (default; print view and fallback), `favicon`, `faq_image`. The only resolver is `App\Support\SiteImages`, falling back from the slot's own upload to `logo` to the bundled file. URLs carry `?v=mtime`.
  - Uploads: `image` + `mimes` + `mimetypes` (real raster only; an SVG renamed .png is refused) + `dimensions`. They are trimmed (`LogoTrimmer`) and downscaled (`ImageDownscaler`).
  - A new file is stored before the old one is deleted. `remove_*` flags clear the optional slots.
  - The tiny logo was the stored 1600×1067 canvas (artwork = 25% of its height). `php artisan site-images:optimize` (with `--dry-run`) trims and downscales already-uploaded images and backs up originals to `settings/originals/`.
  - The footer's white card shows only when the footer uses the shared logo (`footer__brand-info-logo--own` = dedicated).
- **FAQ image**: `faq_image` uploads in a fixed frame (`.faq__img-frame`: 4:5 desktop, 4:3 ≤991px) with `object-fit: cover`. Fallback: `images/banner/banner-lg-09.png`.
- **Shop**:
  - The sidebar data is `ProductCatalogService::sidebar()`, shared by Shop and Category.
  - **Sale Products** = `saleProducts()` = genuinely discounted per `PricePresenter`. The widget is hidden when empty; it was best-sellers before. Matching ids are cached for 5 minutes and the cards always load fresh.
  - **Promo banner** = `home_banners` section `shop_promo`: Admin → CMS → Shop Promo Banner. The first active one shows in a 312:295 frame and nothing shows when none is active. Banner links refuse `//host` and `javascript:`.
  - **Price filter**:
    - `priceFilter()` ignores non-numeric, negative and array values and swaps an inverted range. Array query parameters are ignored everywhere through `stringParam()`.
    - `nouislider.min.css` was never linked, which is why the slider was broken; it is linked now.
    - The slider uses whole rupees with a ₹ readout and floor/ceil bounds, and sends only a moved bound.
    - Adds "Clear price" and "Clear all filters".
  - **Mobile filters**: a "Filters" button opens `#shop-filters` as a drawer with an X, Escape, backdrop tap and a "Show N products" button. The template's floating green tab is gone, and the accordion markup is fixed.
- **Panels (`main.js` section 6-7)**: one controller for the mobile menu, mini-cart drawer, shop/blog filter sidebars and the account nav.
  - One panel open at a time. Closes on X, `[data-panel-close]`, backdrop or Escape, and focus returns to the opener.
  - `html.panel-lock` locks scrolling.
  - `pageshow` (back/forward cache) closes panels and refreshes the header cart from `GET /cart/mini` with `Accept: application/json`. Never bind panel buttons directly.
- **cart.js / wishlist.js**: messages go to a fixed `.site-notice` and are built with textContent.
  - A guest's heart goes straight to sign-in via `data-login-url`, rendered only for guests.
  - A drawer remove on the cart page falls through to a normal submit, so the page reloads in sync.
- **Template leftovers removed**: the Envato "Purchase Now" button (10 views, plus its CSS and the 64px mobile body padding) and premature `</body></html>` in about 20 views. The layout (`components/layouts/app.blade.php`) now closes the body once.
- **Payments**:
  - Checkout offers Razorpay (UPI first via `config.display`), COD and Bank Transfer. Manual UPI is legacy.
  - The pay page reconciles with Razorpay (`GET /v1/orders/{id}/payments`) before showing Pay, so a reload after paying in a UPI app can't lead to a second payment.
  - Only `captured` marks an order paid.
  - The webhook handles `order.paid` too. Subscribe to `payment.captured`, `payment.failed` and `order.paid`.
  - A duplicate capture is logged as `razorpay.duplicate_capture` and recorded for refund review.
  - Payment meta stores no PII. Bank details are set in Settings → Payment.
  - The pay page calls Razorpay at most once per order every 30 s (`Cache::add`). A capture on an order paid without a Razorpay id is recorded as a duplicate for review.
- **NimbusPost**:
  - The create-order body sends `org_charges` (shipping, discount, legacy tax-on-top as `other_charges`) and `order_amount = grand_total`, so COD orders below the free-shipping threshold (with ₹60 shipping) no longer hit `COLLECTABLE_EXCEEDS_TOTAL`. `FulfilmentService::documentedOrderTotal()` checks this.
  - Re-booking after a cancel reuses the same NimbusPost order. A different parcel is refused, because v2 cannot change a parcel after creation; repacked parcels are created manually in the NimbusPost panel.
  - A transient `created` tracking status cancels only a pre-pickup shipment booked ≥30 minutes ago. `courier_id` is written separately after the booking is stored, so an un-migrated column can never lose a booking.
  - Booking is blocked up front when the data breaks the spec's limits: address ≤200, state ≤50 with no digits, phone 6-9 + 9 digits, pincode, SKU ≤100, order number ≤50 in `[A-Za-z0-9#-]`, package ≤32 kg, each side 0.5–999.99 cm.
  - A 403 gives a clear "needs the admin role" message, and warehouses are paginated.
  - The documented status lifecycle is mapped, but the **order** is still never marked delivered automatically.
  - `shipments.courier_id` is now varchar(64).
- **R8: comparison price (MRP) and ratings**:
  - `product_variants.mrp` and `mrp_enabled` are display only; the selling price is the only charged price.
  - `App\Services\Storefront\PricePresenter` is the only place that decides price, MRP and `% OFF` (rounded half up: 189 vs 399 = 53%) and the rating pill. Components: `<x-frontend.price>`, `<x-frontend.rating-badge>`.
  - Cards use the cheapest active variant's smallest-quantity price, prefixed "From" when there are several prices. `EFFECTIVE_PRICE_SUBQUERY` now uses that same price (not the cheapest bulk tier), so the filter, sort and price bands match the card.
  - Admin validation (`ValidatesComparisonPrice`): when enabled, the MRP must be greater than the smallest-quantity selling price, numeric with up to 2 decimals.
  - Switches in Settings → Storefront & Offers: `show_comparison_price`, `show_rating`, `show_rating_count`, all default on. They only hide; nothing is deleted.
  - Ratings come only from approved `product_reviews`. Unrated products show nothing on cards and "No reviews yet" on the product page.
  - `DemoReviewSeeder` is local only: titles start with "[DEMO]", reviewers use `@demo.invalid`, and it refuses to run in production.
- **Product page**: the rating row and the variant chips are styled; the chips were unstyled outside `.shop`. The free-shipping line reads the live threshold.

**Assets to copy to `public_html` after this phase**: `public/css/style.css`, `public/js/main.js`, `public/js/cart.js`, `public/js/wishlist.js` (now loaded through `admin_asset()` everywhere). `public/lib/css/nouislider.min.css` is a vendor file that was never referenced before; check that it exists in `public_html/lib/css/`.

**Migrations**: `2026_10_18_100000_add_mrp_to_product_variants_table` and `2026_10_18_100100_widen_courier_id_on_shipments_table` are both additive or widening. Then run `php artisan optimize:clear`, because settings are cached forever.

## Customer Google Sign-In (2026-12-19)

Customers only (`web` guard). Tested with a **mocked** Google (`tests/Concerns/FakesGoogle.php`); no real sign-in yet. Deployment, acceptance steps and the unpublished privacy text: `docs/google-sign-in.md`.

- **Code**: `app/Services/Auth/Google/*`, `Auth\GoogleAuthController`, `Admin\GoogleSignInController` (Settings → Google Sign-In, modelled on the Razorpay page). `GoogleSignInConfig` alone decides whether it is offered; the button and the routes both ask it. A saved DB row beats `.env`, including "off".
- **Identity** = Google's `sub` in `social_identities` (unique per identity and per user), never the email. `users.provider` / `provider_id` stay unused.
- **A matching email never links by itself**: the existing password is required (`/auth/google/link`). Superadmins and inactive accounts are refused on every path. A password reset by email drops the Google link, because a previous holder may have connected theirs.
- **`users.has_password` = false** for Google-only customers (random stored password). Use `$user->hasPassword()`; `GoogleConfirmation` replaces "current password" for them.
- **One callback, four purposes** (login, connect, confirm, admin verify). The purpose, PKCE verifier and nonce are kept in the session per `state`, once, for 10 minutes. The ID token is trusted only because it comes straight from Google's token endpoint.
- **Access**: enabling starts as "testers only" (signed test link + listed emails). "Everyone" needs a successful Verify; new credentials drop back to testers.

- **Button**: official gradient "G" (inline PNG, needs its inline 20px size because page CSS stretches images) and a Google Sans subset in `style.css` holding only the letters of the current labels. A new label needs a new subset.
- **Lockout**: switching off, or back to testers, needs a confirmation while customers without a password exist; the sign-in page then points them to the reset email.

## Account deletion, email, sessions (2026-12-19)

- **Account deletion** goes only through `App\Services\Customers\AccountDeletionService`. With orders, the user row is anonymised (`users.anonymized_at`), never deleted; `orders.user_id`, `returns.user_id` and `payments.order_id` are `RESTRICT`. Retention of order addresses: `config/privacy.php`, undecided by default, manual `orders:purge-personal-data`.
- **Email** is sent with `.env` `MAIL_*` only. Admin → Settings → Email saves values nothing reads (the page says so). `php artisan mail:check [--to=]`.
- **Guards**: admin panel = `admin` guard, storefront = `web`, one cookie (`App\Support\Auth\GuardSession`). In tests, `actingAs($superadmin)` signs in to both.
- **Canonical host**: `APP_CANONICAL_HOST` redirects GET/HEAD from www; POSTs (webhooks) are served where they arrive.
- **Razorpay**: credentials in Admin → Settings → Payment Gateway (`RazorpayConfig`); every payment keeps its own `gateway_mode`, and Test payments can never ship. Payments without a mode belong to the `.env` key's mode.

## Go-live defect fixes (2026-12-19)

- **Shipping amount**: only in Settings → Storefront & Offers; the fallback is `StorefrontSettings::DEFAULT_FREE_SHIPPING_THRESHOLD`. Admin-written text (FAQ answers, CMS pages, benefit cards) uses `{free_shipping_threshold}`, filled in by `StorefrontSettings::fillTokens()`. Never type the amount. Discounts are taken off before the threshold is judged; a zone rate replaces the flat charge only below it. Boundaries: `FreeShippingThresholdTest`.
- **Razorpay Test Mode on a real deployment** is offered only to the accounts in `RAZORPAY_TEST_CUSTOMERS` (`RazorpayConfig::isOfferedTo()`); `isConfigured()` alone never means "offer it". Started payments still settle. Once Live, an unpaid test payment gets a new live Razorpay order.
- **Revenue** = `Order::revenue()` (paid and not Test Mode); other money totals use `Order::genuine()`. Never sum `payment_status = paid` directly.
- **Forgot password** outside local/testing says the email could not be sent while the mailer is `log`/`array`.
- **Admin pages load no third-party scripts.** The template's vendor trackers (Google Analytics, WiserNotify, Microsoft Clarity session recording, CodedThemes "fomo") were on every admin page until this date. `AdminSweepAndSecurityTest` guards it.

## Storefront and admin redesign (2026-12-20)

Rules: `docs/design-system.md`. Audit, requirement matrix, deploy and rollback: `docs/redesign-2026-12.md`. Content to approve: `docs/content-checklist.md`.

- **Layers**: storefront `css/storefront.css` + `js/storefront.js`, `product.js` (prefix `sf-`, `pcard`); admin `assets/css/admin-panel.css` + `assets/js/admin-panel.js` (prefix `ap-`). All are served files: copy them to `public_html`.
- **Store time**: timestamps stay UTC; show them with `->inStoreTime()` and build date ranges with `App\Support\StoreTime` (`STORE_TIMEZONE`, default Asia/Kolkata, `UTC` in tests).
- **Admin menu** = `App\Support\AdminNavigation`. Dashboard figures = `App\Services\Admin\DashboardMetrics`. Confirmations = `data-confirm`, never `confirm()`.
- **COD cash** is recorded on Sales → Payments (`payments.collect`), once, for delivered COD orders only; that is what makes COD count as revenue. The typed amount must equal the order total, and every manual payment decision is kept in `payment_audits` (`PaymentAudit`, append-only). Metric definitions: `docs/business-metrics.md`.
- **Homepage sections** are switched by `home_show_*` (`StorefrontSettings::HOME_SECTIONS`).
- **Integrations page** says "Connected" only after a check that really ran.
- **CSV exports** prefix formula-like text with an apostrophe (`CsvExporter::safeCell()`); the import reader removes it.

## Operations release (2026-12-26): staff, order life cycle, refunds, stock, reports

Guides are in `docs/` (tracker: `docs/pending-requirements.md`). Rules that code must keep:

- **Admin access**: `App\Support\AdminAccess` maps every `admin.*` route to a permission; an unmapped route is refused, so a new route needs a mapping there. In Blade use `@adminroute('name')`, `@adminurl($url)`, `@admincan('module.action')`. Do not put another `@directive` or a word character directly after `@endadminroute`. Super Admin = `users.role = superadmin`; staff = `users.role = staff` plus a Spatie role on the `admin` guard.
- **Money** is counted in whole paise (`App\Support\Money`). Income, refunds and net come from `App\Services\Finance\{Ledger,OrderMoney,ItemSales}`; definitions in `docs/business-metrics.md`. Never sum `orders.grand_total` for a report.
- **Stock** changes only through `App\Services\Inventory\StockService`, which writes `stock_movements` (append-only).
- **Lock order**: payment, order, then cancellation / return / refund / shipment, then variants by id. Checkout: cart, coupon, order insert, variants. Another order causes deadlocks; `tests/Race` checks it.
- **Outside calls** (Razorpay refund, courier cancel) run outside the transaction. No answer means "unknown": ask (`orders:reconcile`), never send again.
- **Emails** go through `Notifier` with a once-key, after commit. Templates allow the listed `{placeholders}` only.
- **Integration values** (`NimbusPostConfig`, `MailConfig`, `RazorpayConfig`): admin values, encrypted, win over `.env`. Never show or log them.
- **Order policies** (`OrderPolicies`) are off by default. Do not change a default without the owner's decision (`docs/business-approval.md`).
- **Key and secret fields** in settings carry `readonly data-no-autofill`, otherwise browsers fill saved sign-ins into them.
- **Uploads**: use `image_sizes()` for `srcset`; `ImageSizes` makes WebP copies and never touches the original.
- **Tests** also run on MariaDB: `vendor/bin/phpunit -c phpunit.mariadb.xml` (database `cleann_test`). `tests/TestCase.php` stops when the database is not a test database. `tests/{Race,Upgrade,Performance}/run.php` are separate and insist on their own database names.

## Workflow: implementing a module

Whenever asked to implement a module (any item above, or a new one), **before writing any code**:

1. Read the existing Blade view(s) for that module under `resources/views/admin/<module>/...` to see what fields, tables, and actions the UI already expects.
2. Check for reusable pieces already in the codebase — `resources/views/components/admin/*` (`breadcrumb`, `page-header`, `table-card`), existing form-request classes, existing model relationships/scopes — instead of writing new ones.
3. Do not duplicate logic/markup that already exists elsewhere in the app.
4. Present the implementation plan (routes, controller methods, form requests, view changes) and get confirmation before writing code.

- Emails: `docs/notifications.md`. New ones go into `NotificationCatalog` and are announced from `OrderNotificationObserver` or `AccountNotices`, never from a controller's happy path.
- Parcel data: Catalog → Variants → Weights and sizes (`VariantShippingController`). Never invent a measurement.
