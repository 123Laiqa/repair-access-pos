# Product owner decision register

Decisions are recorded only when ChatGPT relays the product owner's answer quoting
the question ID. Approval covers development and staging only unless the entry
says otherwise: no merge, production deployment or live activation follows from it.

## Decided

| ID | Decision | Scope | Source note | Where |
|---|---|---|---|---|
| Q-SIG-1 | Paired customer-display signature uses the existing prototype: staff pair the display; the customer reviews quote and terms and signs or types their name | Staging, synthetic data | 2026-12-08 2346 | PR 2 (off by default) |
| Q-MF-1 | With checkout switched off, returns/refunds, till and financial reports, and VAT stay available to users who already have permission; no new access | Staging | 2026-12-08 2346 | PR 2 (`KEEP_WHEN_PARENT_OFF`) |
| Q-ACC-1 | Agency invoice issue date is the default for internal invoiced-revenue reporting; payment receipt dates drive the cash view (part payments included); issue, service period, due, payment and credit dates kept separately; does not override statutory/tax recognition | Staging | 2026-12-09 0531 | CRM Accounts |
| Q-ACC-2 | Currencies kept separate; no automatic conversion or mixed-currency totals | Staging | 2026-12-09 0532 | CRM Accounts |
| Q-ACC-3 | Only `finance.authorise` can close an accounting month; closures audited | Staging | 2026-12-09 0532 | CRM Accounts |
| Q-ACC-4 | No HR-pilot payroll integration yet; manual recurring salary cost templates; no double counting when an integration is later approved | Staging | 2026-12-09 0532 | CRM Accounts |
| Q-ACC-5 | Linking POS platform subscription charges to CRM billing deferred | — | 2026-12-09 0532 | — |
| Q-POSACC-2 | Xero first, QuickBooks afterwards | Staging | 2026-12-09 0532 | POS accounting |
| Q-POSACC-3 | Daily sales summaries per branch and tax code, with drill-down to source transactions, correct refund/credit treatment and idempotent exports | Staging | 2026-12-09 0532 | POS accounting |
| Q-POSACC-4 | One accounting provider per shop at a time | Staging | 2026-12-09 0532 | POS accounting |
| Q-POSACC-5 | Retail only in phase 1; trade and corporate invoices excluded | Staging | 2026-12-09 0532 | POS accounting |
| Q-POSACC-1 | Simulated provider tests first; real testing later with a Xero test organisation first, QuickBooks after; developer credentials only via secure setup; no connection now. **Deferred 2026-12-09 0136:** leave Xero for later; keep simulated work in staging; no developer app, organisation, credentials, enabling or sync until Abbas asks to resume | Staging | 2026-12-09 0051, 0136 | POS accounting |
| Q-POSACC-6 | Accounting off for all plans during testing; optional paid add-on later (pricing, billing, activation not approved) | Staging | 2026-12-09 0051 | POS accounting |
| Q-DSK-1 | Scope Windows and macOS signing; buy nothing until the pilot build is ready and the cost is separately approved; no unsigned or fake links | Scoping | 2026-12-09 0051 | Desktop POS |
| Q-DSK-1 (Windows download) | "Use free with warning for now": the Windows app without a certificate is offered on POS > Desktop tills to every shop's owner and managers, marked as an early version, with the Windows warning and the full block on some Windows 11 PCs explained there. Never tell shops to switch Windows security off. Replaces "no unsigned links" for this one page; the signed-only rule for the Desktop app page stays. No certificate is being bought | Live | 2026-12-27 0424 and 0500 UTC | Desktop POS |
| Q-DSK-2 | Offline authorisation 12 hours by default; per-shop 4, 12 or 24 hours; an already-offline till can't receive a lock immediately (shown to the owner) | Staging | 2026-12-09 0051 | Desktop POS, Privacy Lock |
| Q-DSK-3 | First offline release: cached catalogue, cash sales, basic repair intake only; no offline card payments or refunds | Staging | 2026-12-09 0051 | Desktop POS |
| Q-DSK-1 (build) | Build and test Windows and macOS in parallel; prepare signing requirements alongside; buy nothing | Internal test builds | 2026-12-09 1921 | Desktop POS |
| Q-DSK-4 | Each member of staff has their own offline till PIN, set while online; 12-hour default window kept | Staging, internal test builds | 2026-12-09 1921 | Desktop POS |
| Q-MOB-1 | One shop per staff account for the pilot (replaces the 0110 multi-shop switcher for the pilot) | Staging | 2026-12-09 1921 | POS staff app |
| Q-MOB-2 | Two-step sign-in for staff on mobile; access limited to assigned branches and features | Staging | 2026-12-09 1921 | POS staff app |
| Q-MOB-3 | React Native with Expo for the Android and iOS POS staff pilot; one app per platform for retail and trade staff; CRM staff and customer apps stay separate. Code is in `mobile/staff` for now and can move to its own repository | Staging, internal test builds | 2026-12-09 1921 | POS staff app |
| Q-CAP-3 | One customer login across shops; each seller's records private; each checkout routed to one shop. No pricing or branded-release decision | Staging (flag off live) | 2026-12-09 1921 | Customer marketplace |
| Q-LCK-1 | Restore needs a callback to the owner's number on file, verification by code or MFA, and approval by a second authorised Soft Access staff member | Staging | 2026-12-09 0051 | Privacy Lock |
| Q-LCK-2 | Public website stays up by default; separate owner checkbox to take it offline | Staging | 2026-12-09 0051 | Privacy Lock |
| Q-WEB-1 | Verify the cPanel account and server for the test website host and plan a separate staging document root; live POS untouched; no DNS change until the target is verified and separately approved | Verification | 2026-12-09 0051 | Website provisioning |
| Q-WEB-2 | Optional website subscription bills monthly; GBP price open; no charges | Staging | 2026-12-09 0051 | Website provisioning |
| Q-WEB-3 | Failed renewal: 14 days to fix payment, then a neutral "Temporarily unavailable" page on the public website only; POS keeps working | Built on staging (PR 16, flag RA_WEBSITE_RENEWAL_ENFORCE off by default) | 2026-12-09 0051 | Website provisioning |
| Q-SUP-1 | Plan a managed relay pilot with a spending cap; no purchase or activation; proposed cap and cost come back for approval | Planning | 2026-12-09 0051 | Live support |
| Q-SUP-2 | Default "Share POS only", read-only, stopping when the user leaves POS; whole screen only by explicit browser-picker choice; no remote control this phase | Built on staging (PR 15, flag RA_LIVE_SUPPORT_ENABLED off by default) | 2026-12-09 0051 | Live support |
| Q-PAY-1 | Separate payroll module in staging with synthetic data; reads HR-pilot attendance without writing to or changing the pilot; live payroll off; paid holiday and statutory/contractual leave need sign-off before live use | Built on staging as a CRM patch (PR 14, pending review): gross estimates from approved attendance, HR prepares and a different authoriser approves, HR-pilot plans read-only, leave information only, live payroll off | 2026-12-09 0051 | CRM payroll |
| Q09 | No corporate credit by default; when enabled for a client, 30 days default with 7/14/30/60 selectable and an optional GBP limit; overdue or over-limit bookings need owner or manager override | Built on staging (PR pending review): credit settings on the corporate account, due dates from finance handover or preparation date, intake guard with audited override, payments recorded as records only | 2026-12-09 0051 | Corporate repairs |
| Q19 | Flat fees by shop or branch for collection, on-site service and postal return, shown before confirmation; customer pays postal return by default, itemised in the quote; Royal Mail pickup stays separate | Built on staging (PR pending review): branch prices for collection, on-site, postal repair and return postage; return postage itemised, customer pays by default, shop can pay; storefront unchanged (quote API already returns the itemised lines) | 2026-12-09 0051 | Repair booking |
| Q-STK-1 | Cashiers and technicians request stock and confirm receipt for their own branch; managers or owners approve; authorised warehouse staff dispatch | Staging | 2026-12-09 0051 | Stock requests |
| Q-STK-2 | Partial fulfilment allowed with a reason; the remainder is closed, not backordered | Staging | 2026-12-09 0051 | Stock requests |
| Q-STK-3 | Reserve the approved quantity at manager approval (not dispatch); release on cancellation or expiry; reconcile against the existing build. **Built on staging** (hold table, 7-day default expiry) | Staging | 2026-12-09 0051 | Stock requests |
| D-SBP-1 | Sell by post, customer-paid postage: shown as a **separate charge** before the customer confirms; **never deducted** from the trade-in payout. Taking payment for it stays off until the payment flow is tested. | Storefront sell by post; POS request record (`settlement=separate_charge`, `payment_status=not_collected`) | Product owner, 10 Dec 2026 | PR 36 |
| D-WEB-1 | Website onboarding £850 **includes year-one hosting and maintenance**. Renewal pricing (£90 vs £200/year, and what the £700 ten-year offer covers) stays **off checkout** until settled. | Website Setup pricing (staging) | Product owner, 10 Dec 2026 | 0313 brief, Phase 1 |
| D-MKT-1 | Marketing contracts: a shop may leave with **30 days' notice, including in year one**. Notice creates one CRM retention task; cancellation still goes through on its date unless the owner chooses to stay. No lock-in or exit fee. | Marketing contracts + CRM retention (staging) | Product owner, 10 Dec 2026 | 0313 brief, Phase 1 |
| D-MBX-1 | Managed mailbox price **£1 per mailbox per month on staging**, editable in Super Admin (default, per shop, optional per address). **Live billing off.** | Business Email managed mailboxes (staging) | Product owner, 10 Dec 2026 | 0313 brief, Phase 1 |

## Owner requirements (not question IDs)

| Date | Requirement | Where |
|---|---|---|
| 2026-12-09 0531 | "Download Desktop App" button in the shared POS header; Windows/macOS choices; real signed release metadata only, otherwise "coming soon" | `config/ra_desktop.php`, `RaDesktopRelease` |
| 2026-12-09 0520 | Seven-day authenticator setup window for new shop accounts, granted by a verified Super Admin; deadline from account creation; sensitive actions still need setup; Halifax live onboarding needs separate deploy approval | `RaMfaDeferral`, Super Admin → Authenticator setup window (PR 17) |
| 2026-12-30 | "It should give three options to skip the authenticator when the admins log in, and once they skip three times, fourth time make that necessary that they have to set authenticator on it." One skip for each sign-in, counted on the server for the web and the staff app together; sensitive actions still need setup; no skips for Super Admins; the CRM is unchanged | `RaMfaSkips`, `RA_MFA_SKIPS_ENABLED` (off) |
| 2026-12-10 0101 | Start four mobile pilots on internal staging with sample data: CRM staff app, shared customer app (R3 marketplace), one shop-branded customer app, read-only Super Admin app. No store submission, purchases, live activation or pricing/commission decision | `mobile/crm-staff`, `mobile/customer` (APP_VARIANT market/northside), `mobile/admin`, `CRM-Mobile-Staff-API-2026-12-10.patch`, `RaMobileAdmin`; spec `docs/specs/app-pilots-20261210.md` |

## Backlog handoffs (recorded, not yet built)

| Ref | Received | Item | Builds on (existing staging work) | Status |
|---|---|---|---|---|
| Q19-a | 2026-12-10 0132 (storefront design draft) | Storefront repair-booking fee summary. Keeps repair-first selection. Before confirmation, shows the chosen repair, branch and service, itemised quote lines, who pays return postage ("Covered by shop" when the shop pays), and the booking total. Desktop: summary beside the selections. Mobile: summary after the selections, before confirmation. A change clears the old total, shows loading, offers retry/change when the quote is unavailable, and requires the new quote to be reviewed before confirmation. Missing fees are never treated as £0. Illustrative figures only (£68 / £64.50 / £60). | Q19 service fees (PR 13): branch prices, itemised return postage, public quote API `GET api/v1/website/quote`, owner preview `services/quote`. No new backend expected; the frontend work uses the existing quote contract. Book a Repair keeps no Walk-in option. | Backlog: storefront frontend to the supplied draft. Not built. |
| DEL-1 | Earlier owner requirements (recorded in CLAUDE.md "Delivery on the storefront"); restated 2026-12-10 0132 | Retail delivery on the storefront in four states from POS-enabled, connected services: existing layout (default, and when config is unreadable), Royal Mail only, Instant only, both. Short matching homepage message. Postcode/address check at checkout, not the basket. Eligible methods for the basket and full address with estimated arrival, delivery fee and order total before confirmation. Instant needs an approved courier quote (fee, currency, ETA, expiry; credentials server-side). Revalidate before confirmation and require acceptance of a changed fee. Clear fallback; Click & Collect only where offered. Separate from repair collection and the Royal Mail repair pickup. Preview figures synthetic. | Royal Mail website fulfilment (`WebsiteFulfilment` flat tariff, dispatch branch, excluded postcodes checked at checkout, parcel limit), `RaDispatchCutoff` (services `royal_mail` and `instant_courier`, branch-local cut-off), customer market delivery settings. Missing: a four-state readiness read for the storefront, an Instant courier quote/revalidation service, and changed-fee acceptance. | Royal Mail-only part: approved to build on staging. **Instant: blocked** (needs a courier provider, API access, account permission and approval; no live carrier use). |
| DEL-2 | 2026-12-10 1215 (ChatGPT draft, frontend preview) | PhoneLabs storefront fulfilment and sell-by-post. Buy and Accessories each configure collection, Royal Mail Standard and Instant (eligibility, dispatch branch, limits, exclusions, ETA, fee, fee payer customer/shop; mixed baskets show only methods valid for every line; one shared parcel quoted once). Sell to Us by post (Standard/Instant, optional Royal Mail envelope, postage kept separate from payout, customer-paid postage paid before confirmation). Footer config (social, payment methods, legal links) and consented newsletter capture. | Extends DEL-1 and the existing **Website collection and UK delivery** page (`/pos/settings/website/fulfilment`, `WebsiteFulfilment`): single Royal Mail tariff, dispatch branch, parcel limit, excluded areas, free delivery, postage SKU, eligible SKUs, per-branch trade-in off. Legacy-policy crash hardened server-side (PR 28). No second Royal Mail settings page. | Draft: reconcile first. Royal Mail per-channel methods, fee payer, footer config and newsletter capture (no sending) can be built on staging. **Blocked:** Instant (courier provider/API/approval); customer-paid postal sell postage (payment flow needs owner approval); testweb domain mapping and any DNS change; publishing the bundle. |

## Still needs separate approval

- Any purchase: code-signing certificates (Q-DSK-1), relay provider and spending cap (Q-SUP-1).
- Prices and billing: website subscription GBP price (Q-WEB-2), accounting add-on (Q-POSACC-6).
- Provider test connections: Xero test organisation and secure-setup credentials (Q-POSACC-1). Deferred by Abbas (0136); not to be raised again until Abbas asks to resume.
- DNS change for the test website host (Q-WEB-1).
- Live payroll, paid holiday and statutory/contractual leave handling (Q-PAY-1).
- Every merge, production deployment and live activation.

## Open question IDs

| ID | Question | Raised | Recommendation |
|---|---|---|---|
| Q-CAP-1, 2, 4, 5, 6 | Customer apps: publication approval, discovery, pricing, branded pilot, stack (Q-CAP-3 decided 1921) | 0163 | See `docs/specs/customer-apps-0125.md` §7 |
