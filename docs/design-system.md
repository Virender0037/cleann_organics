# Design system

Two layers, one per audience. Both load after the older template styles and use their own class prefixes, so a template rule cannot leak in. There is no build step: the files in `public/` are the source.

| | Storefront | Admin |
|---|---|---|
| Styles | `public/css/storefront.css` | `public/assets/css/admin-panel.css` (tokens in `admin-custom.css`) |
| Script | `public/js/storefront.js`, `product.js` | `public/assets/js/admin-panel.js` |
| Prefix | `sf-`, `pcard` | `ap-` |
| Font | Poppins | Open Sans |

## Tokens

- **Storefront action colour** `--green #2c742f`. The bright brand green `#00b207` is an accent only: white text on it is not readable.
- **Storefront text**: `--ink`, `--ink-2` (secondary), `--ink-3` (notes, on white only). On a tinted background use `--ink-2`.
- **Admin**: `--admin-primary #2F7D32`, `--admin-text`, `--admin-text-secondary`, `--admin-muted`, and a `-bg` / `-text` pair for each status.
- Never type a hex colour in a view. Text must reach 4.5:1 contrast.

## Storefront components (`resources/views/components/frontend/`)

| Component | Use |
|---|---|
| `product-card` | The only product card. Needs `visibleMarketplacePrices` eager-loaded |
| `price`, `rating-badge` | The only way to show a price, MRP, discount or rating |
| `icon` | Inline SVG icons, by name |
| `breadcrumb`, `search-box` | Every page header |
| `cart-line`, `order-totals`, `coupon-form` | Cart and checkout |
| `account-page`, `order-row`, `order-status` | Customer account |

## Admin components (`resources/views/components/admin/`)

| Component | Use |
|---|---|
| `breadcrumb`, then `page-header` | Top of every page, in this order |
| `table-card` + `filter-toolbar` | Every list. Filters are labelled, and "Clear" appears when one is set |
| `kpi` | One number with its definition underneath |
| `chart-columns`, `chart-bars` | Single-series charts in plain HTML, always with a table of the values |
| `empty-state`, `status-badge` | Empty lists and statuses |

## Rules

- **Menu**: entries live in `App\Support\AdminNavigation`; one without a route is not shown.
- **Dates**: stored in UTC. Show them with `->inStoreTime()->format(…)`, and turn a typed date into a range with `App\Support\StoreTime`.
- **Confirmation**: put `data-confirm="Question?"` on the form. Never call `confirm()`.
- **Unavailable features** are disabled with a reason, never shown as working.
- **Empty values** show "—". Never show a made-up number, review, rating or stock warning.
- **Figures**: every metric excludes Razorpay Test Mode and states what it counts.
- **Touch**: main controls are about 42-48 px high. Wide tables scroll inside `.table-responsive`, never the page.
