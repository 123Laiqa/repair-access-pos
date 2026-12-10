# Mobile app pilots (10 Dec 2026)

Requested by the product owner (relayed 2026-12-10 0101). Internal pilots on
staging with synthetic data only: no store submission, no purchases, no live
activation, no pricing or commission decision. The CRM HR pilot and the AI Chat
Builder are untouched. Every server feature below is behind a flag that is
**off by default**.

| App | Folder | Server API | Flag | Signs in with |
|---|---|---|---|---|
| Soft Access CRM staff | `mobile/crm-staff` | CRM `api/v1/staff/*` (root patch `CRM-Mobile-Staff-API-2026-12-10.patch`) | `CRM_MOBILE_API_ENABLED` | CRM email + password + authenticator code |
| Repair Access Market (shared customer) | `mobile/customer`, `APP_VARIANT=market` | POS `api/v1/market/*` (R3 + PR 25 shared customer sign-in) | `RA_CUSTOMER_MARKET_ENABLED` | Email code (customer account) |
| Shop-branded customer (pilot: Northside) | `mobile/customer`, `APP_VARIANT=northside` | POS `api/v1/market/sellers/{slug}/*` only | `RA_CUSTOMER_MARKET_ENABLED` | Email code (per-shop account) |
| Super Admin (read-only) | `mobile/admin` | POS `api/v1/admin-app/*` | `RA_MOBILE_ADMIN_API_ENABLED` | Super Admin email + password + authenticator code |

## CRM staff app
- Reuses CRM users, roles, visibility scopes, `WorkTaskService` and `TicketService`, so the app enforces the same rules as the web (finish needs evidence, reviewer approval, internal notes need `tickets.internal`).
- Covers home counts, my/review/done tasks and task actions, own lead follow-ups (phone shown only when calling is permitted and not do-not-call/suppressed), support tickets with replies, internal notes and status moves.
- No finance, payroll, HR or admin routes. Staff without two-step are refused and told to set it up on the web.
- Tokens: sha256-hashed, 5-minute challenge with 5 attempts, 30-day session, revoked on sign-out or when the user is deactivated.

## Shared customer app
- Shop list, seller-labelled search, shop pages, one-seller basket (adding from another shop asks to keep or start a new basket), collection checkout with idempotency key, repair requests without a Walk-in option.
- One customer account lists orders across shops; each order and repair goes only to its seller.
- Delivery orders (postcode at checkout) are not in this pilot.

## Shop-branded customer app
- Same code, different build variant: own name, package id and colours, `seller` locked at build time. All calls go to `/sellers/{slug}/…`; no shop list, search or other shops. No copied POS database.
- Reusable: add a variant in `mobile/customer/app.config.js`. The server URL comes from `RA_SERVER_URL` at build time (never committed).
- Locking is build-time scoping plus per-seller accounts; it is not a separate server tenant.

## Super Admin app
- Eligible: `ra_role = super_admin`, active, not deleted, not a support-grant account, with two-step set up. Shop owners and staff are refused even with two-step.
- Shows overview counts, shop list with status filter and search, shop detail (status, mode, plan, branches, staff, modules on/off).
- Read-only: the only writes are sign-in, two-step and sign-out. No impersonation, payment controls, permission editing or shop changes. Shop views are audited (`admin_mobile.shop_viewed`).
- Sessions: 12-hour idle, 7-day absolute, revoked when role, status or password changes.

## Builds
Android: arm64 release APKs signed with the debug key (test only), shared through the password-protected staging builds folder. iOS: not built (needs an Apple Developer Program account and a Mac or EAS build).

## Rollback
All server parts are flag-gated and additive (one new table each for CRM and POS). Turn the flag off to hide the API (404). Migrations drop cleanly with `migrate:rollback`. The CRM patch reverses with `git apply -R`.
