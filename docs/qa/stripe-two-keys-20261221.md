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
