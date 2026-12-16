# Sage Accounting export (batch 12) - QA note, 15 Dec 2026

Status: built and tested for staging only, against a faked Sage API. Switched off by default. No real Sage account was used.

## What it does
- Adds Sage Accounting (UK) as a provider on POS Settings > Accounting, next to the existing simulated provider (Xero and QuickBooks entries are unchanged).
- The owner presses "Sign in to Sage", signs in on Sage's own page, picks the business and types its name to confirm. The POS never sees the Sage password.
- Each branch's finished day is sent once: a sales invoice to a "Repair Access POS sales" customer (one line per VAT rate), a customer receipt per payment method allocated to it, and for refunds a sales credit note with customer refunds allocated to it.
- Sage has no idempotency keys, so every document has a fixed reference (RA-<branch>-<date>, -P-<method>, -CN, -R-<method>) and the posting key in its notes. A retry after a half-finished day only adds what is missing. If Sage already holds that reference with other figures, nothing more is sent and the day shows the error.
- Mapping uses Sage IDs. "Show my Sage account IDs" lists the business's ledger accounts, tax rates and bank accounts to copy in.
- Tokens are stored encrypted and refreshed automatically. If the Sage sign-in has expired, export pauses and the owner can "Sign in to Sage again" without losing mapping or history. Disconnect revokes the sign-in at Sage.
- Still needs the existing 'accounting-sync' feature, which is in no plan yet.

## Switches (.env)
- RA_ACCOUNTING_SAGE=false
- SAGE_CLIENT_ID, SAGE_CLIENT_SECRET (from the Sage developer app)
- Callback URL to register with Sage: https://<pos host>/pos/settings/accounting/sage/callback

## Accounts needed
- Sage Developer account and an app registered for Sage Accounting (Business Cloud API v3.1), with the callback URL above.
- A Sage Accounting UK test business to try it on staging.
- Each shop signs in to its own Sage business.

## Staging test steps
1. Set RA_ACCOUNTING_SAGE=true with the client ID and secret. Turn on accounting-sync for a test shop.
2. Sign in to Sage as the owner, pick the test business, confirm its name.
3. Show my Sage account IDs, fill in the mapping, preview yesterday, send.
4. In Sage, check the invoice, receipts, credit note and refunds under the "Repair Access POS sales" customer.

## Automated tests
tests/Feature/RaAccountingSageTest.php, 6 tests; RaAccountingSyncTest still passes. Full suite 2122 pass; the 13 failures are the same ones already failing on main.

## Known limits
- One Sage business per shop; branches are not split into Sage analysis types.
- Payments are allocated in full to the day's invoice; a day whose takings don't match its sales is already held back by the existing check.
- Not yet tried against the real Sage API.
