# Track A — Storefront & Order Tracking (Pair 2, Nisa)

Branch: `nisa-storefront-ordertracking` · built on the latest `main`.
Pages: **D1/M1 Home** (`index.php`), **M2 Cookies** (`cookies.php`), **M3 Cookie Details** (`cookie-details.php`), **M9 My Orders** (`my-orders.php`).

## Setup (XAMPP)
1. phpMyAdmin → Import, in this order:
   1. `database/schema.sql` (team master schema)
   2. `database/track_a_storefront.sql` (adds `COOKIE.category` for "browse by category")
   3. `database/track_a_demo_data.sql` (optional demo data, see below)
2. Open `http://localhost/byte-me-cookies/`
3. Test member: `rahim@student.unimas.my` / `Admin@123`

## Uses the team's shared files
- `includes/header.php` + `includes/footer.php` (sidebar, top bar, scallop footer, sidebar script)
- `assets/css/style.css` (loaded first; `storefront.css` only adds on top, scoped to `body.store`)
- `config/db.php`, `USER` session keys (`user_id`, `role`, `full_name`)
- Team schema tables `COOKIE`, `ORDER`, `ORDER_ITEM`, `BANNER` and their status values

## Only change to a shared file
`includes/header.php`: added a desktop navigation bar (`<nav class="desktop-nav" hidden>`). It stays hidden on every page except storefront pages on screens ≥ 900 px, so Pair 1's pages look exactly the same.

## New files
| File | Purpose |
|---|---|
| `index.php`, `cookies.php`, `cookie-details.php`, `my-orders.php` | Track A pages |
| `includes/store_head.php`, `store_foot.php` | `<head>` + team header / team footer + scripts |
| `includes/bootstrap.php`, `functions.php`, `cookie_card.php` | Session, helpers, cookie card |
| `api/cart-add.php` | Add to cart with `fetch()` (no reload) |
| `api/order-status.php` | Order status JSON, polled every 60 s |
| `assets/css/storefront.css`, `fonts.css`, `assets/js/storefront.js` | Responsive styles + interactivity |
| `assets/vendor/anime.min.js` | anime.js 3.2.2 (MIT) — only JS library used |
| `assets/fonts/*` | Fraunces, Nunito, Caveat (SIL OFL, self-hosted) |
| `assets/images/cookies/*.webp` | Cookie photos, background removed |
| `menu.php`, `orders.php`, `promotions.php`, `baking-schedule.php` | Redirects for the sidebar links in `header.php` |

## How the team schema is shown to customers
| `order_status` | Progress bar stage |
|---|---|
| Pending, Confirmed | 1 Order Received |
| Baking | 2 Baking |
| Out for Delivery | 3 Ready for Pickup / Rider Nearby |
| Completed | 4 Collected / Received |
| Cancelled | grey bar + "This order was cancelled" |

`payment_status`: Verified → **Paid**, Pending Verification → **Unpaid**, Rejected → **Payment rejected**.
Order number shown as `BMC-YYYYMMDD-XXX` = date placed + `order_id` (no extra column needed).

## For the team
- **Track B:** cart is `$_SESSION['cart'][cookie_id] = qty` (same as the header's badge count).
- **Pair 1:** `schema.sql` says the test password is `Admin@123` but the hash is for `password`; `track_a_demo_data.sql` fixes it. Please also add `category` to `schema.sql`.
- **Pair 3 (Admin):** the SRS has separate "Ready for Pickup" and "Rider Nearby" stages, but the schema only has "Out for Delivery"; the page shows the right word from `delivery_method`.
- **Demo data:** `schema.sql` seeds 5 test cookies at RM6.50–RM8.50, but the Business Plan, SRS and Figma use six flavours at RM5.00. `track_a_demo_data.sql` changes the seed rows to the six RM5 flavours with photos — agree as a team before using it on the shared database.

## Rubric evidence (Track A)
- **Responsive:** mobile-first grid/flexbox, fr/% widths, `clamp()` type, breakpoints 600/900 px; phone shell becomes full desktop layout (D1).
- **Interactivity (DOM, no reload):** Best-sellers cookie wheel (spins with anime.js, each cookie changes the section colour; arrows, ring, tabs, swipe, ← → keys), promo carousel, countdown, live search + category chips, add-to-cart badge + toast, quantity stepper with live total, expandable transaction details, order status refresh every 60 s.
- **Database:** pages read live data; best-sellers = units sold in non-cancelled orders.
- **Security:** prepared statements (SQL injection), escaped output and `textContent` (XSS), `realpath()` check on image paths (directory traversal), fixed `require` paths (file inclusion), CSRF token on add-to-cart, HttpOnly/SameSite session cookie, members only see their own orders (`WHERE user_id = ?`), friendly errors with details only in the server log.
