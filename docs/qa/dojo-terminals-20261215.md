# Dojo (formerly Paymentsense) card terminals, 15 Dec 2026

Branch `claude/competitor-gaps-batch14`. Staging only. Switched off by default (`RA_DOJO=false`).

## What it does
- Adds Dojo as a third provider in POS > Settings > Card terminals, beside SumUp and Worldpay. It shows only when `RA_DOJO=true`.
- Per terminal: the shop's Dojo API key (stored encrypted, shown masked) and the Dojo terminal ID. "Test connection and list terminals" checks the key and lists the account's terminals.
- At the till, "Send amount to terminal" creates an auto-capture payment intent in GBP and a Sale terminal session (Dojo Pay at Counter API, `https://api.dojo.tech`, version header `2026-02-27`).
- The till polls. A payment counts as approved only when Dojo's payment intent itself shows `Captured` for the same amount in GBP. Declined, expired, rejected signature and authorised-but-not-captured are recorded as failed; Canceled as cancelled.
- When Dojo asks for a signature check, the till shows "Signature matches" / "Signature does not match". The answer is audited (`terminal.signature_checked`).
- Cancel works only before the card is presented, as Dojo allows. Once the card is being read, the till says to wait for the result.
- Webhook `POST /payments/terminals/dojo/{token}` (payment_intent.status_updated). The body is never trusted; it only triggers a re-check with Dojo.
- The approved payment attaches to the sale through the existing card terminal checks (full card payment, same branch, used once).

## Settings
- `RA_DOJO` switches it on. `RA_DOJO_SIMULATE=true` uses a built-in simulator instead of Dojo (no network calls): the second status check finishes the payment; amounts ending in 13p are declined, 42p asks for a signature check.
- Test (sandbox) mode uses Dojo's public sandbox IDs (`softwareHouse1`, `reseller1`). Live mode needs `DOJO_SOFTWARE_HOUSE_ID` and `DOJO_RESELLER_ID`, which Dojo issues to Repair Access; until then live payments are refused with a clear message.
- No migration: it uses the existing `ra_card_terminals` and `ra_terminal_payments` tables.

## Tests
`tests/Feature/RaDojoTerminalTest.php`, 6 tests: switched off by default; full approved flow to a completed sale with the headers and body checked; wrong amount and decline not approved; cancel refused once the card is read and webhook re-check; simulator flow; live mode without software house ID, and another shop can't see the payment.
Full suite: 2132 pass, 13 failures that already fail on main.

## Not tested against the real service
Calls follow Dojo's published step-by-step guide but have not been run against a Dojo sandbox account or a real terminal. The response shape of `GET /terminals` should be checked on first sandbox use. Dojo's webhook signature is not checked; results are always re-read from Dojo instead.

## Accounts needed (owner)
- Dojo developer account with a sandbox API key, to test.
- Dojo software house / partner registration so Dojo issues the live software house ID and reseller ID (Dojo runs its own integration QA checklist first).
- Each shop's own Dojo merchant account and API key, entered in Card terminals.
