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

## Owner requirements (not question IDs)

| Date | Requirement | Where |
|---|---|---|
| 2026-12-09 0531 | "Download Desktop App" button in the shared POS header; Windows/macOS choices; real signed release metadata only, otherwise "coming soon" | `config/ra_desktop.php`, `RaDesktopRelease` |

## Pending

Q09, Q19, Q-STK-1..3, Q-WEB-1..3, Q-SUP-1..2, Q-DSK-1..3, Q-LCK-1..2, Q-PAY-1,
Q-POSACC-1 (developer credentials and test organisations, via secure setup only),
Q-POSACC-6 (plan entitlement; disabled until decided).
