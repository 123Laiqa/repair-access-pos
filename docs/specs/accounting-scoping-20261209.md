# Accounting items: reconciliation and scoping (9 Dec 2026)

Scoping only. No provider connection, authorisation, sync, backfill or
deployment is made from this note. Question IDs go to the product owner
through the usual mailbox; only a reply quoting the ID counts as a decision.

## 1. What already exists

### Soft Access CRM (agency finance)

| Area | Existing code | Notes |
|---|---|---|
| Invoices | `invoices`, `invoice_lines`; `FinanceService::createDraft/issue/recalc/void/markOverdue` | Status draft → issued → partly_paid / paid / overdue / void. Number assigned on issue. Minor units, currency per invoice. |
| Payments | `payments`; `FinanceService::recordPayment` | Unique `(method, reference)` stops the same bank/Stripe reference twice. Part payments supported. |
| Credits | `credits`; `FinanceService::credit` | Needs `finance.authorise`. Linked to the original invoice. |
| Recurring billing | `recurring_schedules`; `runRecurring` | Unique `(recurring_schedule_id, period_key)` stops duplicate period invoices. Driven from `client_services` (with `renews_on`). |
| Expenses | `expenses` | One-off only: date, category, amount, currency, optional client. No recurring cost templates, no expected entries. |
| Receivables view | `FinanceController@index` | Outstanding and overdue totals. No cash view, no monthly P&L, no CSV export. |
| Permissions | `finance.view`, `finance.manage`, `finance.authorise` (MFA required for manage/authorise); "Finance" role preset | Already restricts the Finance area. |
| Payroll | HR pilot tables (`employee_profiles`, attendance, leave, commissions) | **HR pilot: out of scope, not touched.** Profit & Forecast may read *approved* payroll only once that is agreed (Q-ACC-4). |
| Profit & Forecast | Build brief dated 8 Dec, marked "Not yet implemented" | Confirmed no code exists. The only "profit" code is the Ads Outcomes growth report (shop-side, not company finance). |

There are no subscription or SaaS billing tables in the CRM. Super Admin / POS
platform billing lives in the POS (`RaPlatformBilling`) and is not linked to
CRM invoices yet.

### Repair Access POS (shop books, for the Xero / QuickBooks item)

| Area | Existing code | Notes |
|---|---|---|
| Tracker M05 | "Accounting integrations — Xero/Sage/QuickBooks mapping and VAT export", P3, Later, **Not started** | Confirmed: no Xero, QuickBooks or Intuit code anywhere in `app`, `config`, `routes` or migrations. |
| Sales and VAT | `ra_sales` (subtotal/VAT pence), sale lines, shop `default_vat_rate`, `tax_treatment` (default `pending_review`) | Source for exported sales. Tax treatment is stored, never inferred. |
| Refunds / credit notes | `ra_sale_returns`, `ra_sale_refunds`, `ra_credit_notes` (one per refund, unique) | Linked to the original sale: maps cleanly to provider credit notes. |
| Voids | `ra_sale_voids` | Must not be exported as sales; export the reversal or nothing. |
| Cash | `ra_cash_sessions`, `ra_cash_entries` (unique per shop/type/source, idempotency key) | Till payments; usable for payment mapping. |
| Trade / corporate | `ra_trade_invoices`, payments, finance audit; corporate invoice preparations + handover register CSV | Corporate CSV is explicitly "internal, not an issued invoice": exclude from sync until decided (Q-POSACC-5). |
| Connected accounts screen | None | POS Admin has no "Connected Accounts" area yet; it would be new under Settings. |
| Secret storage | Encrypted casts already used for payment methods, card terminals and marketplace credentials | Reuse that pattern for OAuth tokens (per shop, encrypted, never shown again). |
| Marketplace connectors | Exist but are switched off (discussion hold) | Not affected. |

## 2. Proposed build: CRM Finance → Accounts (Soft Access company only)

Build Profit & Forecast and Accounts together on one ledger view, so nothing
is counted twice.

1. **Source ledger view** (no new money tables for existing records): a read
   model over invoices, payments, credits and expenses with a stable source ID
   (`invoice:12`, `payment:40`, `credit:3`, `expense:9`), period, currency,
   status. A recurring schedule, its invoice and its payment are one charge:
   revenue comes from the issued invoice only; the payment changes cash and
   receivables only; the schedule creates an *expected* line that is replaced
   once the invoice for that `period_key` exists.
2. **Recurring cost templates** (new, additive tables): amount, currency,
   category, cadence, expected date, start/end, optional client/service.
   They generate expected entries, matched to a confirmed expense when
   recorded. Changes apply from a chosen date.
3. **Closed periods** (new table): a month closed by finance can't be
   rewritten. Late corrections go into the open month with a link to the
   original.
4. **Screens** (routine, existing CRM finance style): Accounts tabs for
   invoices and balances, payments, credits/refunds, expenses (one-off and
   recurring), cash in/out by month, and a Profit & Forecast panel (confirmed
   vs forecast, current month, next 90 days, incomplete periods flagged).
5. **CSV export** for the accountant, per period, with source IDs. Exports are
   audit-logged.
6. **Permissions**: `finance.view` sees; `finance.manage` edits templates and
   exports; closing a period needs `finance.authorise`. No merchant or store
   user can reach any of it.

Acceptance: both synthetic fixtures in the Profit & Forecast brief (£400 / £800,
and £500 / £600 → £610 → £560 with the £100 payment changing cash only), plus
retried payment events not duplicating, and a closed month staying unchanged.

Out of scope for this phase: payroll, tax filing, live bank feeds, changing
subscription pricing, collecting money.

## 3. Proposed build: POS Admin → Settings → Connected Accounts → Accounting

Off by default, per shop, owner only. Built against provider sandboxes/test
organisations only.

1. **Connection** (new tables `ra_accounting_connections`): provider (`xero` or
   `quickbooks`), shop, confirmed organisation ID and name, status
   (not connected / connected / paused / disconnected / error), encrypted
   tokens, connected by. Official OAuth only. The owner must confirm the exact
   organisation name before anything is mapped. One active provider per shop
   by default.
2. **Mapping**: sales account, VAT/tax codes per POS tax treatment, payment
   types (cash, card, gift card, store credit…), refunds account. Unmapped
   items block sync and are shown, never guessed.
3. **Preview**: totals and per-document lines for a chosen date range, with
   mapping errors visible. Nothing leaves the POS from the preview.
4. **Sync** (one way, staged): approved sales → invoices/sales receipts;
   recorded payments; credit notes linked to the original. Each record has a
   sync row (`ra_accounting_sync_items`: provider, source type/id, provider
   reference, payload hash, status, attempts, last error). Unique on
   `(connection, source type, source id)` so retries can't double-post.
5. **History, pause, disconnect**: disconnect revokes tokens and stops new
   syncs; history is kept. No backfill, no editing or deleting of posted
   provider records.
6. **Scope**: Manage Features entry under an "Accounting" group, entitlement
   off for every plan until approved.

Acceptance (staging, two sample shops, two provider test organisations):
wrong organisation or staff role blocked; preview; one sale synced, then retried
without duplicates; part payment; refund linked to the original; mapping errors
visible; disconnect stops sync; source totals match provider totals.

## 4. Blockers and questions

Nothing in sections 2–3 has been built. The CRM Accounts build (section 2) can
start once Q-ACC-1 to Q-ACC-3 are answered. The POS sync can be coded against
mocks before then, but staging needs Q-POSACC-1.

| ID | Decision | Affects | Recommendation | Alternatives |
|---|---|---|---|---|
| Q-ACC-1 | Revenue recognition date for agency invoices | Confirmed profit | Invoice issue date | Service period start; payment date (cash basis) |
| Q-ACC-2 | Base currency and conversion for mixed currencies | All totals | Keep currencies separate, no conversion (brief default) | GBP base with a finance-entered monthly rate |
| Q-ACC-3 | Who can close a month | Closed periods | `finance.authorise` only | Owner only |
| Q-ACC-4 | Read approved payroll from the HR pilot for costs? | Costs, HR pilot boundary | Not in this phase; salaries entered as recurring cost templates | Read-only link once the HR pilot is signed off |
| Q-ACC-5 | Link POS platform subscription charges to CRM billing now? | Revenue completeness | Later phase; record them as CRM invoices manually meanwhile | Build the POS→CRM billing link first |
| Q-POSACC-1 | Xero and QuickBooks developer apps and test organisations | Staging the sync | Abbas creates them and enters client IDs/secrets through the secure setup surface, not the mailbox | Delay POS sync |
| Q-POSACC-2 | Which provider first | Order of work | Xero first (UK shops), QuickBooks after | Both together; QuickBooks first |
| Q-POSACC-3 | Post sales per transaction or as a daily summary | Provider volume, reconciliation | Daily summary per branch and tax code (with drill-down in the POS) | One invoice per sale |
| Q-POSACC-4 | Allow both providers at once for one shop | Duplicate posting | No (brief default) | Allow with a warning |
| Q-POSACC-5 | Include trade/corporate invoices in the sync | Scope | Retail sales, payments and credit notes only in phase 1 | Include trade invoices |
| Q-POSACC-6 | Which plans get the Accounting feature | Entitlements, pricing | Not chosen by Claude: product owner decision; off for all until then | — |

## 5. Rollback

All changes would be additive migrations behind a feature flag (CRM setting /
POS entitlement). Rolling back means switching the flag off; for the POS,
disconnecting revokes tokens. Nothing posted to a provider test organisation
is deleted automatically.
