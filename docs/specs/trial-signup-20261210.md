# Public Repair Access website and free-trial signup (10 Dec 2026)

Source: ChatGPT brief 0322, built by Claude. Staging only; off on live.

## Flags (config/ra_trial.php)
| Env | Default | Staging |
|---|---|---|
| RA_TRIAL_SIGNUP_ENABLED | false | true |
| RA_TRIAL_SHOW_TEST_LINKS | false | true (shows the verification link on screen; adds a "test site" bar and noindex) |
| RA_TRIAL_MAILER | default mailer | log (test sink) |
| RA_TRIAL_GATEWAY | auto | auto |

While the flag is off, every new route returns 404 and `/` behaves exactly as before (redirects guests to sign-in).
The site never shows on a shop's storefront domain or on a staff portal host.

## Journey
1. `/` (home), `/features`, `/pricing`, `/demo` (read-only, sample data).
2. `/start-trial`: shop name, short name (slug, validated and checked live), shop type (retail / trade / both), owner name, email, optional phone, password and the trial terms.
3. Email link (`/start-trial/verify/{token}`, 48 hours). Opening it in any browser resumes the signup.
4. Payment method: plan, free-month dates and the exact first charge date are shown, and the owner confirms them. Nothing is charged.
   - `auto` gateway: Stripe Checkout in **setup** mode when the platform Stripe settings hold **test** keys; otherwise a built-in simulated test card (4242 4242 4242 4242 only).
   - Live keys are never used for trials.
5. Provisioning (one transaction, signup row locked, `ra_trial_signups.ra_shop_id` unique) creates:
   - one approved shop;
   - the owner (with the password chosen at step 2);
   - a main branch;
   - an `ra_shop_plans` row (trialing, £20/month, first charge one calendar month later).
6. Owner is signed in and sees `/welcome`, then opens POS on the platform address. The existing rule still asks owners to set up two-step sign-in.
7. The welcome email is sent once (`welcome_sent_at` claim).

Repeated browser returns, repeated Stripe webhooks (`checkout.session.completed`, mode setup) and retries all end in the same single shop.

## Not included (needs product-owner approval)
- Taking the first or any later payment. `ra_shop_plans` records the date only; platform charging stays off.
- Live Stripe keys for trials, and switching the flag on for live.

## Rollback
- Set RA_TRIAL_SIGNUP_ENABLED=false.
- The migration `2026_12_10_300000` drops only the three new tables.
