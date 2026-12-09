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
| Q-DSK-2 | Offline authorisation 12 hours by default; per-shop 4, 12 or 24 hours; an already-offline till can't receive a lock immediately (shown to the owner) | Staging | 2026-12-09 0051 | Desktop POS, Privacy Lock |
| Q-DSK-3 | First offline release: cached catalogue, cash sales, basic repair intake only; no offline card payments or refunds | Staging | 2026-12-09 0051 | Desktop POS |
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

## Owner requirements (not question IDs)

| Date | Requirement | Where |
|---|---|---|
| 2026-12-09 0531 | "Download Desktop App" button in the shared POS header; Windows/macOS choices; real signed release metadata only, otherwise "coming soon" | `config/ra_desktop.php`, `RaDesktopRelease` |
| 2026-12-09 0520 | Seven-day authenticator setup window for new shop accounts, granted by a verified Super Admin; deadline from account creation; sensitive actions still need setup; Halifax live onboarding needs separate deploy approval | `RaMfaDeferral`, Super Admin → Authenticator setup window (PR 17) |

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
| Q-DSK-4 | Offline staff identity on desktop tills | 0161 | A: till PIN |
| Q-MOB-1 | Do staff work across more than one shop? | 0162 | Not for the pilot |
| Q-MOB-2 | Two-step mandatory on mobile for cashiers/technicians? | 0162 | Yes |
| Q-MOB-3 | Mobile framework and repository | 0162 | React Native (Expo), separate repo |
| Q-CAP-1 to 6 | Customer apps: publication approval, discovery, sign-in, pricing, branded pilot, stack | 0163 | See `docs/specs/customer-apps-0125.md` §7 |
