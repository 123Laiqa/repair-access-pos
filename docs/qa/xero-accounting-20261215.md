# Xero accounting export, 15 Dec 2026

Branch `claude/competitor-gaps-batch15`. Staging only. Switched off by default (`RA_ACCOUNTING_XERO=false`), and the accounting feature itself is in no plan yet.

## What it does
- Adds Xero as a real provider to POS > Settings > Connected accounts > Accounting, next to Sage (batch 12). The shop owner signs in on Xero's own page, picks the organisation and types its name to confirm.
- Each branch's day goes to Xero as one authorised sales invoice (ACCREC, amounts exclusive of VAT, with the VAT amount from each sale as recorded) to a "Repair Access POS sales" contact, one payment per payment method applied to that invoice, and for refunds one sales credit note (ACCRECCREDIT) with refund payments.
- Mapping: sales and refunds map to a Xero revenue account code, each VAT rate to a Xero tax type, each payment method to a Xero bank account ID. "Show my Xero account IDs" lists them.
- Retry safety: every create sends an Idempotency-Key, every document has a fixed reference (RA-branch-date, -CN, -P-method, -R-method), and a retry first looks for the reference. A document with that reference but a different total stops the day with a message. If Xero works out a different total from ours (wrong tax mapping), the day is marked failed for review.
- Tokens are kept encrypted; Xero's rotating refresh token is saved after every refresh. An expired sign-in pauses export and is audited; signing in again keeps the connection and mapping. Disconnect revokes the sign-in at Xero.
- Scopes (granular, for Xero apps made after 2 March 2026): offline_access accounting.invoices accounting.payments accounting.contacts accounting.settings.read. Can be changed with XERO_SCOPES.

## Refactor
The Sage sign-in code is now shared: `oauthStart`/`oauthCallback` serve both Sage and Xero. Sage URLs, route names and session keys are unchanged, and the Sage tests pass unchanged.

## Tests
`tests/Feature/RaAccountingXeroTest.php`, 5 tests against a faked Xero. `RaAccountingSageTest` and `RaAccountingSyncTest` still pass. Full suite: 2137 pass, 13 failures that already fail on main.

## Not tested against the real service
Built from Xero's published API, not yet run against a Xero demo company. Check on first use: the `where` filters on Reference, and that `accounting.settings.read` is accepted for a new app.

## Possible overlap
ChatGPT may be working on QuickBooks in the same accounting area (`AccountingSync::provider`, the accounting controller and page). Whoever merges second should expect small conflicts there.

## Accounts needed (owner)
- A Xero developer account and a Xero app (web app) with redirect URI `https://<pos host>/pos/settings/accounting/xero/callback`; set XERO_CLIENT_ID and XERO_CLIENT_SECRET.
- A Xero demo company (free) to test with.
- For more than 25 connected organisations, Xero's app partner programme and certification.
