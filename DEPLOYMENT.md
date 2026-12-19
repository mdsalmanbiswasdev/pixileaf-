# PixiLeaf deployment checklist

## Apache and document root

Recommended: point the Apache virtual host `DocumentRoot` at the project's `public/` directory. Keep application code, SQL files, environment configuration and storage outside that document root. Enable `mod_rewrite`, `mod_headers`, and `AllowOverride All` (or translate the rules into the virtual-host config). `public/.htaccess` provides sitemap routing, a custom 404 and basic response headers.

Example:

```apache
<VirtualHost *:443>
    ServerName pixileaf.in
    DocumentRoot /srv/pixileaf/public
    <Directory /srv/pixileaf/public>
        Options -Indexes
        AllowOverride All
        Require all granted
    </Directory>
    # Configure valid TLS certificates and redirect port 80 to HTTPS separately.
</VirtualHost>
```

If a host cannot change its document root, use the project-root `.htaccess` only when Apache 2.4, `mod_rewrite`, and overrides are available. It denies direct requests to `app/`, `database/`, `storage/`, `references/`, `tests/`, `bin/`, `.env`, and `public/`, then internally routes other requests through `public/`. Verify from outside the server that `/app/`, `/database/schema.sql`, `/.env`, `/storage/`, and `/public/` all return 403/404. A separate public web root is safer; if the host cannot enforce these denials, do not deploy there.

For Nginx or a host that ignores `.htaccess`, configure equivalent deny rules and a PHP-FPM root of `public/`. Do not expose the repository root.

## Production environment

1. Use PHP 8.2+ with `pdo_mysql`, `curl`, `fileinfo`, and a supported MySQL 8 release. Disable `display_errors`; send PHP and Apache errors to access-controlled logs. Use a least-privilege database account.
2. Set `APP_ENV=production`, `APP_URL=https://pixileaf.in`, a strong random `APP_KEY`, database credentials and required provider values in the hosting environment, not source control. `.env` is ignored by git; do not serve it.
3. Import `database/schema.sql` then `database/seed.sql`. Change demo products, prices, descriptions and stock before publishing. Create an administrator only with `php bin/create-admin.php` from a shell.
4. Ensure the PHP/Apache user can write only where needed: `public/assets/images/uploads/`, `storage/logs/`, and `storage/private/`. Restrict uploaded files to static serving; the included upload `.htaccess` denies executable extensions. For Nginx, deny PHP execution in uploads explicitly.
5. Enforce HTTPS and HSTS at the edge, enable secure session cookies, back up the database and private storage, and test restore procedures. Restrict admin access further at the network layer if possible.
6. Configure PHP upload limits to match the 5 MB application limit and configure monitored outgoing email for password reset.

## Reservation cleanup

Schedule the following command every five minutes (or use an equivalent controlled worker) to release stock and coupon reservations for expired, unpaid orders:

```text
php /srv/pixileaf/bin/expire-reservations.php
```

Monitor stderr and PHP logs. Captures arriving after reservation expiry leave the order cancelled and paid, generate an audit follow-up, and require staff to review/refund rather than ship automatically.

## Razorpay go-live

Set live server credentials only after test-mode end-to-end validation. Configure the webhook URL:

```text
https://pixileaf.in/webhooks/razorpay.php
```

Store the webhook signing secret separately from the API key secret. Confirm Razorpay sends signatures and unique event IDs. Test duplicate deliveries, failure, late capture, refund and retry paths. Never mark payment from browser data alone; this implementation checks callback HMAC and fetches the payment from Razorpay, and independently processes signed webhook events.

Do not enable COD until operations can confirm collection. COD conversion tracking is intentionally not emitted on order creation; staff marks collection only after delivery, then a later consented visit to the order confirmation can emit the deduplicated purchase.

## Analytics and advertisements

Set GA4 measurement ID and Google Ads conversion ID/label independently. Test analytics only after opt-in and verify purchase events contain only transaction ID, value and `INR`. The unique `analytics_events` record deduplicates purchase dispatch. Do not add PII to event parameters.

AdSense needs account/site approval. Configure the `ca-pub-...` client ID and approved numeric slot IDs, then enable only placements that suit the page. Placements default off. Six configured slots are options across content pages—not a request or recommendation to show six ads on any one page. No slots render on transactional/private pages.

## Go-live gates

- Replace logo and all placeholder illustrations/photos with supplied or licensed assets.
- Replace every demo catalog item, verify the live inventory, prices, care and botanical information.
- Configure and verify exact delivery PINs, rates and realistic service commitments.
- Replace and review the clearly marked draft shipping, returns, privacy and terms text.
- Test accessibility, responsive layouts, all state transitions, mail, payment and webhook retries with real staging credentials.
- Review logs, backups, retention, privacy notice and applicable Indian consumer/data requirements with the business and qualified advisers.
