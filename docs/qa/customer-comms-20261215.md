# Competitor gaps batch 1: customer links, SMS, pay-by-link, erasure (15 Dec 2026)

Source: product owner asked (15 Dec, voice) to build and test every missing feature in
"competitor feature and integration gaps" note, starting with the P0 items. Staging only.
Nothing is switched on by this release.

## What batch 1 adds

| Feature | Switch (default off) | Where |
|---|---|---|
| Repair tracking page for the customer (no sign-in, no personal details) | `RA_CUSTOMER_LINKS_ENABLED` | Repair page > Customer links and texts; public `/pos/c/track/{token}` |
| Quote approval link (Approve / Decline, saved on the quote version) | `RA_CUSTOMER_LINKS_ENABLED` | Same page; public `/pos/c/quote/{token}` |
| SMS repair status updates with shop credits | `RA_SMS_ENABLED`, provider `RA_SMS_PROVIDER` (`fake` default, `twilio`) | `/pos/sms` (owner), `/admin/sms` (Super Admin bundles and credits), `php artisan ra:repair-status-sms` |
| Pay-by-link for deposits and balances | `RA_REPAIR_PAY_LINKS_ENABLED`, gateway `RA_REPAIR_PAY_GATEWAY` (`fake` default, `stripe` uses the shop's existing Stripe setup) | Same page; public `/pos/c/pay/{token}` |
| UK GDPR erasure of a customer | `RA_CUSTOMER_ERASURE_ENABLED` | Customer record > Erase personal data (owner only) |

## Rules built in

- Links: 43-character random token, stored hashed and encrypted; tracking links last 90 days,
  quote links 14 days or the quote's own expiry, whichever is first. Owner or manager can
  stop and replace a tracking link. Public pages send no-store, noindex, no-referrer.
- Tracking page shows device, reference, status, history, branch name and phone only.
  It never shows the customer's name, phone, email, IMEI or notes.
- Quote link only answers the version it was made for. Newer version, expired, or already
  answered = refused. Decision is recorded with source `customer_link`, as a repair history
  note and in the audit log.
- SMS: only after staff tick that the customer agreed; only changes after consent are texted;
  credits taken before send and given back if the provider fails; no credit = not sent;
  shop switch and per-repair switch both stop texts; erased customers are never texted.
  UK numbers only (07… / +447…). Credit balance can't go below zero.
- Pay links: £1 to £10,000, one open link per purpose per repair, none for collected or
  cancelled repairs. Paid only when the gateway confirms the same amount and currency;
  a mismatch stays "paying" and is logged for review. Fake gateway never charges.
- Erasure: blocked while repairs, pay links or gift card balances are open. Anonymises the
  customer, removes IMEIs and notes on their repairs and devices, stops email and SMS
  preferences, blanks queued messages and stops their links. Sales and invoices are kept
  for tax records. Needs the request reference, date received and typing ERASE.

## Tests

`php artisan test --filter=RaCustomerCommsTest`: 15 tests, 135 assertions, all pass.
Covers switches off, cross-shop and role checks, tracking privacy and expiry, quote
approve/superseded/expired, SMS consent/credits/refund/no-credit/opt-out/no duplicates,
Twilio request shape (HTTP faked), segments, Super Admin credits, pay link paid and
mismatch, erasure blockers and anonymisation, and buttons hidden while off.

Full suite: 2,060 tests; the same 13 tests in RaW167FinancialCashSession, RaGiftCards,
RaLoyalty, RaRetailFinalAcceptance and RaStaffCommissions also fail on unchanged main in
this environment (financial routes not registered), so they are not caused by this batch.

## Accounts needed before switching on for real

- SMS: a Twilio account (Account SID, Auth Token, Messaging Service SID) with a UK
  alphanumeric sender registered. Twilio charges per text.
- Pay-by-link with real money: each shop's Stripe connection already used by the POS
  checkout, and `RA_STRIPE_CHECKOUT_ENABLED` on.

## Rollback

Switch the flags off (or leave them off). To remove entirely: restore the BEFORE overlay,
then `php artisan migrate:rollback --path=database/migrations/2026_12_15_100000_create_ra_customer_comms.php`
(drops only the new tables and the `ra_customers.erased_at` column).
