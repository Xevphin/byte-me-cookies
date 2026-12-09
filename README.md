# Byte Me Cookies

**TMF3973 Web Application Development — Group Project (UNIMAS)**  
A campus cookie pre-order and bakery management web application built from scratch with native **PHP (`mysqli` prepared statements)**, **MariaDB/MySQL**, **HTML5**, **CSS3**, and **vanilla JavaScript**.

---

## User Roles & Features

### 1. Public User (Guest)
- Browse cookies by category and perform live client-side search without page reloads (`cookies.php`, `cookie-details.php`).
- View active promotional banners (`promotions.php`) and baking session schedules (`baking-schedule.php`).
- Add items to a session-backed shopping cart (`api/cart-add.php`, `cart.php`).
- Redirected to the Member Registration page (`auth/register.php?next=checkout.php`) upon clicking checkout.

### 2. Registered Member
- Register with validated alphabet-only Full Name, Email, Malaysian mobile number, UNIMAS Kolej/Faculty, PDPA 2010 Privacy Notice consent, and strict password rules (6–8 chars, 1 uppercase, 1 number, 1 special character, no spaces).
- Log in, log out, edit personal profile details, and change password (`profile.php`).
- Place dummy orders via **Campus Pickup** or **Campus Runner Delivery**, supporting **DuitNow QR** (with receipt upload) or **Cash at Stall** (`checkout.php`).
- View on-screen and printable/PDF official order receipts (`order-confirmation.php`).
- Receive automated HTML order confirmation emails via the **Brevo Transactional Email API** (`includes/mailer.php`).
- Track live order statuses with 60-second AJAX polling and view order history (`my-orders.php`, `api/order-status.php`).

### 3. Administrator (Desktop View)
- Role-protected Admin Panel (`admin/dashboard.php`) with a desktop-only gate (`< 900px`).
- **Members (`admin/members.php`):** Read-only directory and search of registered member accounts with order counts and verified spend.
- **Cookies (`admin/cookies.php`):** Full CRUD for cookie flavours, categories, prices, stock quantities, statuses, and images.
- **Orders (`admin/orders.php`):** Review uploaded payment receipts and update payment/order statuses (`api/admin-order-update.php`).
- **Promo Banners (`admin/banners.php`):** Full CRUD for scheduled promotional banners with live previews.
- **Sales Report (`admin/sales_report.php`):** Daily / Weekly / Monthly / By-Flavour analytics powered by **Chart.js**, with Print-to-PDF and CSV export.

---

## Database Schema (ERD Tables)
Defined in [`database/schema.sql`](database/schema.sql) (local XAMPP) and [`database/schema_hosting.sql`](database/schema_hosting.sql) (shared hosting):
- `USER`
- `COOKIE`
- `ORDER`
- `ORDER_ITEM`
- `BANNER`

---

## Security Controls
- **SQL Injection Prevention:** Strict `mysqli` prepared statements (`$conn->prepare` + `bind_param`) across all database queries.
- **XSS Prevention:** All dynamic output escaped with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
- **CSRF Protection:** Per-session CSRF tokens validated on checkout, profile/password updates, cart actions, and admin mutations.
- **Directory Traversal & File Security:** `realpath()` path validation on image helpers (`includes/functions.php`), MIME/size checks on uploaded receipts (`checkout.php`), and Apache `.htaccess` rules blocking directory indexing (`.htaccess`), direct access to `config/` and `logs/`, and PHP execution in `uploads/`.
- **Session & Auth Hardening:** `HttpOnly` + `SameSite=Lax` cookies, `password_hash()` / `password_verify()`, IDOR ownership checks on receipts, and `Cache-Control: no-store` headers to prevent browser Back-button leaks after logout.

---

## Third-Party Libraries & APIs
No CMS or heavy front-end/back-end frameworks are used.

| Library / API | Purpose | Location |
|---|---|---|
| **anime.js** | Smooth UI entrance and interactive storefront animations | `assets/vendor/anime.min.js` |
| **Chart.js v4.4.9** | Dynamic Daily / Weekly / Monthly / Flavour revenue charts | `admin/sales_report.php` (jsDelivr CDN) |
| **Brevo Transactional Email API** | Automated HTML order confirmation emails over HTTPS | `includes/mailer.php` (`api.brevo.com/v3/smtp/email`) |

*(Fonts — Caveat, Fraunces, and Nunito — are self-hosted locally in `assets/fonts/`.)*

---

## Local Setup (XAMPP)
1. Clone or copy this repository into `C:\xampp\htdocs\byte-me-cookies`.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. Open phpMyAdmin and import `database/schema.sql` (creates `byte_me_cookies` and seed data).
4. *(Optional — Live Email Delivery)* Create `config/mail.php` (gitignored & blocked by `config/.htaccess`):
   ```php
   <?php
   define('BREVO_API_KEY', 'YOUR_BREVO_API_KEY');
   define('MAIL_FROM_EMAIL', 'your-verified-sender@example.com');
   define('MAIL_FROM_NAME', 'Byte Me Cookies');
   ```
5. Visit `http://localhost/byte-me-cookies/index.php` in Google Chrome.

### Default Seed Accounts
- **Admin:** Username `admin_bmc` | Password `password`
- **Member:** Username `rahim_test` | Password `password`

---

## Hosting Deployment (InfinityFree)
- Import `database/schema_hosting.sql` into your hosting MySQL database.
- Update `config/db.php` on the server with your hosting DB credentials, and upload `config/mail.php` for live Brevo email notifications.
- Entry point: `index.php`.
