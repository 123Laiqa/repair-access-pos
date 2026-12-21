# Stripe with two keys (webhook optional), 21 Dec 2026

Product owner request (21 Dec): switch Stripe on in POS payment settings with only the
publishable key and secret key; keep the webhook as an optional, recommended extra.

## What changed

- `RaStripePaymentService::localReadiness`: a missing webhook signing secret is no longer an
  activation blocker. A saved but invalid or unreadable one still blocks. New `webhook_configured` flag.
- `RaStripePaymentService::assertCreation`: checks the webhook secret only when one is saved.
- `RaStripeSettingsController::enabled`: requires the publishable key and secret key, not the webhook.
- `RaRetailStripeWebhookController::returned`: when the customer comes back from Stripe and the attempt
  is still `checkout_pending`, it runs the existing `reconcile()` (the same check as the webhook and
  "Reconcile with Stripe"). Only Stripe's own answer can post the sale; the existing row locks keep it
  to one sale if a webhook arrives at the same moment. If the keys or mode cannot be used, nothing is
  asked and the attempt is not touched. Route throttled to 30 a minute.
- Settings page: webhook field labelled "optional, recommended", with one line on what it adds.
- Repair payment links already confirm on return; they now also work without a webhook.

Not changed: the Super Admin platform Stripe (Theme Store, trial billing, subscriptions) still needs its
webhook, because subscription renewals only arrive by webhook. The deployment gates are unchanged.

## Tests

`tests/Feature/RaStripeTwoKeysTest.php` (9 tests): two keys ready and enable; page labels; secret key
still required; broken saved webhook still blocks; valid webhook still accepted; return posts exactly one
sale (refresh and a later reconcile add nothing); unpaid return stays pending; unusable keys leave the
attempt alone; unknown token 404.

Full suite: `RA_FINANCIAL_ACTIONS_ENABLED=true php artisan test`: 2,734 passed (18,619 assertions).

## Rollback

Revert the merge commit and release again. No migration, no data change.

## Switches needed on the server (not on the release-menu allow list; set by hand in the live `.env`)

- `RA_STRIPE_CHECKOUT_ENABLED=true`
- `RA_FINANCIAL_ACTIONS_ENABLED=true` (already on live per earlier QA notes)
- `RA_STRIPE_MODE=test` or `live`
- Test mode only posts on an installation with `APP_ENV` = `local`, `staging` or `testing` **and**
  `RA_STRIPE_SANDBOX_DATABASE` set to that installation's exact database name. A production install
  (the live test site) refuses test keys by design.
- Live mode also needs `RA_STRIPE_LIVE_PAYMENTS_ENABLED=true`, and takes real money.
- `APP_URL` must be `https://...`.

# Retail website checkout (same PR, 21 Dec 2026)

Owner (21 Dec, call): build the website Stripe checkout for all retail themes only; trade orders stay on account.

- `RaStorefrontOnlinePay`: after a website basket order (`shop-request.php`, type buy) is saved exactly as before,
  the customer is sent to Stripe's hosted page on the **shop's own** Stripe keys. No `payment_method_types`, so Stripe
  shows what the shop has on in its Dashboard (card, Apple Pay, Google Pay, Klarna). Abandoned payment = the usual
  pay-at-store order. Return page `/shop-paid.php` and the optional webhook both re-read the session from Stripe and
  mark the order paid once (amount, currency, mode, metadata and the saved session id must all match).
- Covers all retail themes: the 41 skinned themes share `dedicated-shop.html`; Phone Labs v3 and Accessories post to
  the same endpoint and got the same one-line redirect.
- POS inbox shows "Paid online (Stripe)"; Complete collection records the sale as card paid without taking money;
  a paid order cannot be cancelled from the POS (refund in Stripe first).
- Switches: `RA_STRIPE_WEBSITE_CHECKOUT=true` (new, off by default) plus the existing Stripe gates; per shop: Stripe
  keys saved and enabled in Payment settings, and a Stripe method ticked for Buy in Website > Payments.
- **Release menu:** the four Stripe switches are now on the `switches` allow list (`deploy/cpanel/ra-release.sh`), so they can be set with the normal backup, smoke test and undo.
- **Shop domains:** each shop website's `.htaccess` forwarder must pass `shop-paid.php` to the bridge
  (see `docs/frontend-hosting/storefront-only.htaccess`), otherwise customers return to a 404 after paying.
- Order email (fixed 21 Dec, follow-up PR): when online checkout is on, the first email says "Total to pay" and that the customer can pay on the payment page or at the store; once Stripe confirms, one "Payment received" email goes out ("Paid online"), sent only by the call that marks the order paid.

Tests: `RaStorefrontOnlinePayTest` (7). Full suite: 2,741 passed (18,657 assertions).
