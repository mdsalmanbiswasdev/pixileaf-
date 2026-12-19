# Manual QA checklist

Complete on a staging database and mobile/tablet/desktop browsers before launch. The seeded catalog is not sellable until its stock and product details are verified.

## Customer and catalog

- [ ] Register, sign in/out, invalid password throttling, deactivated account, password reset mail and single-use/expired reset token.
- [ ] Customer cannot open `/admin`; one customer cannot view another customer's order, address, wishlist or tracking record.
- [ ] Browse nested categories, filter/sort/page shop results, search and keyboard/screen-reader search suggestions.
- [ ] Product gallery thumbnails and zoom work on desktop/mobile; variants update price and stock; unavailable options cannot be added.
- [ ] A customer can submit a review; it remains hidden until approved; no empty/fake rating markup is shown.
- [ ] Add/update/remove guest and signed-in cart lines; sign in merges a guest cart; test variant and non-variant lines.
- [ ] Coupons below minimum, before start, after expiry, exhausted and valid; verify server totals ignore any client edits.
- [ ] Address ownership, Indian phone/PIN validation, unsupported PIN rejection and configured shipping amount.

## Orders, stock and payments

- [ ] With seeded stock set in staging, place simultaneous orders for the last unit; only one order reserves it.
- [ ] Order snapshots keep the purchase-time SKU/name/variant and paise price if catalog details later change.
- [ ] Failed payment can be retried before reservation expiry; expired reservation CLI releases stock and coupon use exactly once.
- [ ] Razorpay test payment callback has valid signature but wrong amount/order/status rejected; captured server-verified payment succeeds.
- [ ] Signed webhook succeeds; invalid signature rejected; duplicate event ID is idempotent; failed, late capture and refund events reconcile safely.
- [ ] A late captured payment after expiry does not revive/ship the cancelled order and creates an admin follow-up.
- [ ] Without credentials, local demo mode offers no payment-success path; production mode cannot simulate payment.
- [ ] COD only appears when enabled, stays unpaid on order creation and can be marked paid only by admin after delivered/collected.
- [ ] Purchase analytics is absent before verified payment/consent, contains no PII, and duplicate visits/events do not double count.

## Administration and content

- [ ] Admin creation is CLI-only; current admin role is revalidated on every protected request; non-admin receives 403.
- [ ] Create/edit/archive product, SKU/slug uniqueness, multiple uploads with MIME/size checks, primary image, variant edits and stock audit trail.
- [ ] Demo products cannot be added to cart or ordered even if stock is set; an admin must explicitly mark validated product data “Verified and approved for sale.”
- [ ] Category parent/child management; coupon limits and shipping zone rate/PIN adjustments; settings/policies and banner display.
- [ ] Update order status and tracking; payment status is not editable; full Razorpay refund is server-side and webhook-confirmed.
- [ ] Review moderation; customer contact access; admin roles cannot revoke the final administrator.
- [ ] CSV export opens safely in spreadsheet software; values beginning with `=`, `+`, `-`, or `@` are neutralized.

## Browser, privacy and SEO

- [ ] Test 360 px mobile, tablet and desktop: no horizontal overflow; keyboard focus is visible; forms and tables remain usable.
- [ ] Check broken links, 404, canonical URLs, sitemap, robots, product JSON-LD only for non-demo product data and no fake ratings.
- [ ] With ads disabled, no ad script or fake placement renders; no ads on cart/checkout/payment/account/admin/order confirmation.
- [ ] Consent decline blocks analytics/ads; consent accept loads only configured IDs and purchase deduplication is verified.
- [ ] Verify Apache serves `public/` only; `.env`, schema, app, storage, and uploaded executable paths are inaccessible.
- [ ] Review every draft policy, support contact, plant photo license and product claim before production.
