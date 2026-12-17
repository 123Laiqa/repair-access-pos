# Trial billing in test mode (17 December 2026)

Approved terms (Abbas, passed on by Dot on 17 Dec 2026): first 30 days free; cancel in the first 7 days
and pay nothing; otherwise £20 is collected on day 8 in advance for days 31–60, refunded if the owner
cancels before that paid period starts (by day 30); then £20 for each 30 days, collected 10 days before
each period, with 30 days' notice to cancel.

This is a **build and test handoff, not a live activation**. Nothing here switches on real charging.

## What already existed (reused, not rebuilt)

| Piece | Where |
|---|---|
| Public signup: form, email link, payment step, test card, shop + owner + main branch, sign-in | `RaTrialSignup`, `RaTrialSignupController`, `routes/ra_trial.php` |
| Terms and exact dates shown before signup and again on the payment step | `resources/views/ra/site/signup.blade.php`, `payment.blade.php` |
| Card saved only (Stripe Checkout "setup" mode, or built-in simulated card); live keys refused | `StripeTrialGateway`, `SimulatedTrialGateway` |
| The schedule above (`advance_v2`): day-8 advance, refunds, renewals 10 days ahead, retries every 5 days, 30 days' notice | `RaSubscriptions` |
| Daily run `ra:trial-billing` (10:17 UK); does nothing while `RA_TRIAL_BILLING_ENABLED` is off | `routes/console.php` |
| Platform Stripe settings (test/live keys, webhook secret) | Super Admin > Commissions & billing (`RaPlatformBilling`) |
| Signed platform Stripe webhook | `POST /payments/platform/stripe/webhook` (`RaPlatformStore::webhook`) |

## What this branch adds

1. **Accepted terms kept per shop.** When the owner ticks the terms on the payment step, the exact words,
   terms version (`2026-12-14`), amount, schedule numbers and dates are stored on the signup and copied to
   the shop's plan (`accepted_terms`, additive migration `2026_12_17_090000`). The plan's collection dates,
   period length, renewal lead, retry gap and notice follow that copy, so a later config change never moves
   dates a shop already accepted. Older plans (no copy) keep following the configured schedule.
2. **Dates shown = dates stored.** The payment step posts the start date it showed. If the page was left
   open past midnight, the owner is asked to look at the new dates and confirm again.
3. **Owner can see what they accepted** under Manage Subscriptions ("Terms you accepted").
4. **Fix: repeated failed-payment notices.** A repeated `payment_intent.payment_failed` webhook (or the
   webhook arriving as well as the direct answer) used to push the retry date back and email the owner
   again. A failure is now recorded once per attempt.
5. `.env.example` lists the trial switches (all off).

## Tests (synthetic data, fake Stripe test client, no real card, nothing sent)

`tests/Feature/RaTrialBillingJourneyTest.php`, through the public pages and the signed webhook route:

- signup → email link → payment step (terms shown and stored) → card saved → shop created → owner signed in
  → signs out and back in with the chosen password
- Stripe test mode: nothing on days 1–7; day 8 declined → past due, retry day 13; failure webhook delivered
  twice → no change, one email; day 13 retry succeeds (fixed idempotency key); success webhook twice →
  advanced once; owner cancels on day 20 → £20 refunded once, access to day 30; later webhook → no second
  refund; never collected again
- cancel on day 7 → nothing charged or refunded, ever
- simulated payments: day-8 advance, renewal on day 51 (10 days before 2 March), 30 days' notice after trial
- config changed after signup → the shop keeps its accepted dates, price and notice
- page left open past midnight → asked to confirm the new dates; nothing stored
- unsigned or wrongly signed webhook → refused (400)
- billing switch off → nothing charged; live keys refused while live payments are off

## Turning it on for a test (staging, or live in test mode)

Needs the product owner's yes for the deploy and for any `.env` change.

1. Deploy the branch and run migrations (one additive column on two tables).
2. Super Admin > Commissions & billing: mode **test**, a Stripe **test** secret key (`sk_test_…`) and the
   webhook signing secret, entered on that page only (never in Drive, chat or Git). Point a Stripe test-mode
   webhook at `/payments/platform/stripe/webhook` on the service host with `checkout.session.completed`,
   `payment_intent.succeeded`, `payment_intent.payment_failed`. Without test keys the built-in simulated
   test card is used and nothing leaves the server.
3. `RA_TRIAL_SHOW_TEST_LINKS=true` only on a test site (shows the "test site" notice and the email link on
   screen). On live leave it false.
4. `RA_TRIAL_BILLING_ENABLED=true` lets the daily run collect in the plan's own mode. A test plan can only
   ever reach Stripe test mode. `RA_TRIAL_LIVE_PAYMENTS` stays false.

## What testers can safely do

- Sign up at `/start-trial` with a fresh email they control and a shop name clearly marked as a test.
- In Stripe test mode use only Stripe's test cards (4242 4242 4242 4242 succeeds; 4000 0000 0000 0341 saves
  but declines later, for the failed-payment path). Never a real card.
- Cancel from POS > Account > Manage Subscriptions to see both cancellation outcomes.
- Day 8 and later can't be waited for in a quick test: `php artisan ra:trial-billing --dry-run --date=YYYY-MM-DD`
  shows what would be collected on a future day without charging anything.

## Rollback

`php artisan migrate:rollback --step=1` drops `accepted_terms`; revert the commit. No data outside the new
column is changed.
