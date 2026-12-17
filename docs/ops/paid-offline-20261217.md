# Paid offline customers (17 Dec 2026)

Owner's request: a per-customer "Paid offline" setting, controlled from Super Admin. When it is on, the shop signs up
without the online card step and is never charged automatically. It is switched on for the existing-domain pilot shop
(`sptmanchester.co.uk`).

## Deploy order

1. PR 102 (trial billing, test mode) — see `trial-billing-test-mode-20261217.md`.
2. PR 103 (existing-domain signup) — see `existing-domain-signup-deploy-20261217.md`.
3. This branch (`claude/paid-offline-20261217`, which already contains 102 and 103).

Deploying this branch on its own brings in 102 and 103 too, so follow their guides' checks as well.

## What it adds

- Migration `2026_12_17_120000_add_ra_paid_offline`:
  - new table `ra_paid_offline_customers` (domain, optional owner email, shop once used, on/off, note, who changed it);
  - `paid_offline` column (default off) on `ra_shop_plans` and `ra_trial_signups`;
  - one row: `sptmanchester.co.uk`, on, no email.
- Super Admin page: Platform billing → **Paid offline customers** (`/admin/billing/paid-offline`). Super Admin only.
  - Add a domain (optionally with the owner's email) before the shop signs up.
  - Turn Paid offline on or off for a shop that already exists.
- Signup: after the owner confirms their email, a listed domain (and email, if one is set) skips the card page and goes
  straight to the new shop. Each listing is used once, by the first shop that matches it. Anyone else, an unlisted
  domain, a switched-off listing or a different email goes through the normal card step.
- Billing: the daily `ra:trial-billing` job skips any plan with `paid_offline = 1`, on both billing schedules.
- Owner pages: the welcome page and Subscriptions show "Paid offline" instead of a next payment.

## Steps (after 102 and 103 are on)

1. Back up the database and the app folder as the other guides describe.
2. Pull the branch and run `php artisan migrate --force`.
3. `php artisan route:cache && php artisan view:clear` (or the cache steps in the other guides).
4. Check as a Super Admin: Platform billing shows the "Paid offline customers" link, and the page lists
   `sptmanchester.co.uk` as On.
5. Recommended: add the pilot owner's email to the `sptmanchester.co.uk` listing, so only that address can use it.
   Without an email, the first person who confirms an email with that domain gets the shop without a card step
   (the hosting ownership check from PR 103 still applies).

## Turning it off

Turning Paid offline off for a shop makes billing collect from the saved card on its next due date. A shop that signed
up as Paid offline has no saved card, so its owner would need to add one first.

## Rollback

`php artisan migrate:rollback --path=database/migrations/2026_12_17_120000_add_ra_paid_offline.php --force` removes the table and both columns. Then redeploy the previous build.

## Tests

`php artisan test tests/Feature/RaPaidOfflineTest.php` (4 tests). Full suite: 2,341 passed on 17 Dec 2026.
