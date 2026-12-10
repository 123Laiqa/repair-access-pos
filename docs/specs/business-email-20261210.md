# Business Email inside POS (addendum section 2) — 10 Dec 2026

Status: built behind `RA_BUSINESS_EMAIL_ENABLED` (default **off**). Staging only until approved.

## What it does
- Menu item **Business Email** (owner, or staff with a shared mailbox).
- Owner connects a mailbox with IMAP + SMTP over TLS only (IMAP 993/143 STARTTLS, SMTP 465/587 STARTTLS).
  The POS logs in before saving; the password is stored encrypted with the app key and removed on disconnect.
- Mail servers on private/reserved addresses are refused (SSRF guard); certificates are verified.
- Owner shares a mailbox with staff as read-only or read-and-send; every change is audited.
- Inbox, Sent (detected IMAP Sent folder; a copy of each sent email is saved there), message view,
  reply / reply all (threaded with In-Reply-To/References), forward (with chosen original attachments),
  attachments (5 files, 10 MB each, 15 MB total; executable types blocked), drafts (private, body encrypted).
- Incoming email is shown as plain text only; HTML from outside senders is never rendered.
  Attachments download as `application/octet-stream` with `nosniff`.
- A repeated submit of the same form never sends twice (client token); a failed send can be retried.
- The owner can mark one mailbox as the **marketing sender**: newsletter emails then go out from it.
- Support-access sessions and Super Admin cannot read shop mail. All lookups are scoped to the user's shop.

## Not done / blocked
- **Create a new mailbox on the hosting account (cPanel UAPI)**: blocked, needs hosting mapping and
  credentials plus approval. `provisioning_enabled` stays false.
- Run against a real IMAP/SMTP server: not done in this batch (tests use an in-memory connector).
  Do it on staging with a test mailbox before switching on anywhere.

## Rollback
Switch `RA_BUSINESS_EMAIL_ENABLED` off (all routes 404, menu hidden, newsletter falls back to the POS sender).
The migration is additive; `php artisan migrate:rollback --step=1` drops the four `ra_business_*` tables.
