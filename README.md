# PixiLeaf

PixiLeaf is a native PHP 8.2+ / MySQL 8 storefront starter for an Indian plant nursery. It uses HTML, CSS and vanilla JavaScript; PDO prepared statements; INR stored as integer paise; and Apache-compatible public/private separation. No framework or Node build is required.

## What is included

- Responsive storefront, category filtering, product pages, variants, image gallery/zoom, reviews with moderation, search and keyboard-usable suggestions.
- Guest and signed-in carts, wishlist, saved addresses, profile, order tracking and account-owned order history.
- Server-calculated coupons and totals, exact-PIN shipping zones, transactional stock reservations and an expiry cleanup CLI.
- Registration, login, logout, reset tokens, password hashing, CSRF, per-email/IP login/reset throttling, role-checked admin routes and audit records.
- Admin product/image/variant/inventory, category, order/shipping, customer, coupon, shipping-zone, banner, policy, ad-placement, review, role and CSV-export screens.
- Razorpay server order creation, callback signature plus server API verification, signed/idempotent webhooks and full-refund requests. COD is optional and remains unpaid until an administrator confirms collected funds after delivery.
- Consent-gated analytics, separate GA4/Google Ads settings, disabled-by-default AdSense slots, SEO metadata, sitemap and robots rules.

The project is a deployable starter, not a configured live store. Review the [deployment checklist](DEPLOYMENT.md) and the limitations below before accepting customer orders.

## Local setup (PowerShell)

Requirements: PHP 8.2+ with `pdo_mysql`, `curl` for Razorpay, `fileinfo`, and a running MySQL 8 server. Apache is required for production; PHP's built-in server is suitable for local development only.

```powershell
Copy-Item .env.example .env
# Edit .env and set DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD and APP_URL.
cmd /c "mysql -u root -p < database\schema.sql"
cmd /c "mysql -u root -p pixileaf < database\seed.sql"
php bin/create-admin.php
php -S 127.0.0.1:8000 -t public public/router.php
```

Set `APP_URL=http://127.0.0.1:8000` in `.env`, then open `http://127.0.0.1:8000`. The CLI admin command prompts for the initial admin account; the project contains no default admin credentials.

The public document root is `public/`. Keep `.env`, `app/`, `database/`, `bin/`, `storage/`, `references/`, and `tests/` outside the web root. See `DEPLOYMENT.md` for Apache virtual-host configuration and the restricted-root fallback.

## Demo data and brand assets

`database/seed.sql` creates clearly marked demo records for mango grafted, macadamia, guava, lemon, money plant, peace lily and rose plants. Demo products start with zero stock, do not claim reviews, and cannot be purchased. An admin must replace/validate the listing and explicitly mark it “Verified and approved for sale” before it can be bought; stock must also be set. Product prices and descriptions are illustrative; do not treat them as commercial terms.

No reference PDF or usable supplied logo/photo asset was present in the workspace. The brand image is deliberately marked [logo-placeholder.svg](public/assets/images/logo-placeholder.svg); replace that file with the supplied/extracted PixiLeaf logo. The hero and demo products use a locally-created, clearly marked SVG placeholder, not a plant photograph. Replace with licensed or owner-supplied plant photography through the admin image upload. Do not upload unlicensed or unrelated imagery.

## Payments, shipping, analytics and ads

- Without Razorpay credentials the payment page is explicitly in local demo mode and has no success simulator. Set `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET` and `RAZORPAY_WEBHOOK_SECRET` only in server environment configuration. Register `/webhooks/razorpay.php` with Razorpay for `payment.captured`, `payment.failed`, `refund.created` and `refund.processed`; confirm delivery in the Razorpay dashboard before going live.
- `ALLOW_COD` defaults to false. If enabled, COD stays pending/unpaid until staff confirms collection for a delivered order in Admin. Google purchase conversion is emitted only for non-cancelled, paid orders after analytics consent. For COD, the event occurs only after that staff confirmation and a later consented confirmation-page visit.
- Add exact six-digit PIN serviceability and rates under Admin → Settings. No shipping rate, delivery promise or region is invented; checkout rejects an unconfigured PIN.
- `GOOGLE_TAG_ID` is a GA4 measurement ID (for example `G-...`); `GOOGLE_ADS_CONVERSION_ID` is a separate Ads conversion ID (`AW-...`); `GOOGLE_ADS_CONVERSION_LABEL` is the conversion label. Google IDs are public identifiers, but keep credentials and database secrets server-side. Purchase events send only transaction ID, value and INR currency; they do not include name, email, address or payment details.
- AdSense requires Google approval and valid `ADSENSE_CLIENT_ID` plus approved numeric slot IDs. All six slots default off and are configured in Admin → Settings. Six available placements do not mean six ads should appear on a page. Ads are restricted to eligible content pages and excluded from cart, checkout, payment, account, admin and order confirmation.
- Reset email uses PHP `mail()`; configure and test a production mail transport. The app does not show reset tokens in browser responses.

## Tests

Run focused, dependency-free money/helper checks:

```powershell
php tests/run.php
```

Run PHP syntax checks:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

The [manual QA checklist](tests/manual-qa.md) covers browser, MySQL concurrency, payment webhook, permissions, ads and responsive checks. This workspace has not been connected to a production MySQL instance or Razorpay account; those integrations require owner credentials and end-to-end verification.

## Owner review before launch

Replace demo SKUs, descriptions, prices, zero stock, and placeholder images; verify botanical claims and regional suitability; enter shipping zones; configure customer support and mail; review every draft policy with appropriate counsel; set up HTTPS and backups; and complete the full QA checklist.
