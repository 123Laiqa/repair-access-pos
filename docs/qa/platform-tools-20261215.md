# Platform tools (competitor gaps batch 5), 15 Dec 2026

Branch `claude/competitor-gaps-batch5`, built on top of batch 4 (`8c9b886`). Staging only. Nothing here needs a third-party account.

## Switches (all off by default)

| Switch | What it turns on |
|---|---|
| `RA_CUSTOMER_MERGE` | Customers > Find duplicates, and the merge screen (owner, manager) |
| `RA_WEBHOOKS` | Integrations > Webhooks (owner) |
| `RA_SHOP_API_KEYS` | Integrations > API keys (owner) |
| `RA_EMAIL_REPORTS` | Email reports (owner, manager) |

Run `php artisan migrate`, which applies `2026_12_15_500000_create_ra_platform_tools`. At go-live, schedule `php artisan ra:platform-run` to run every 5 minutes. It queues and sends webhooks, then sends any email reports that are due.

## Merge duplicate customers

- **Finding duplicates:** customers are grouped when they share a phone number (spaces and dashes are ignored) or an email address (case is ignored). Erased, already merged and walk-in records are left out.
- **Merge screen:** shows what moves and anything that blocks the merge. The person merging must tick "I've checked these are the same person".
- **What moves:** every row in a table with `ra_customer_id`, plus `ra_catalog_buy_intakes.customer_id`, moves to the kept record. A test fails if someone adds a new table with `ra_customer_id` and doesn't add it to the list.
- **Loyalty and review choices:** loyalty points from both records are added together. If either record said stop to review requests, the stop wins.
- **Contact details:** the kept record takes the other record's phone, email or address only where it has none. If the other record has a different name, phone or email, that goes into the kept record's notes, along with the other record's notes.
- **The merged record:** it stays as an empty placeholder named "Merged into customer #N", with no contact details. It isn't deleted because issued invoices and history still point at its id. The customer list hides it, and its record page links to the kept record.
- **Record of merges:** every merge is written to the audit log (`customer.merged`) and to `ra_customer_merges`. There is no undo button.

## Webhooks

- **Events:** `customer.created`, `repair.created`, `repair.status_changed` and `sale.completed`. The Send test button sends a `ping` event.
- **How events are picked up:** the run reads new rows using a cursor per shop. When a shop adds its first webhook, the cursor starts at that moment, so old records are never sent. The till and repair screens never wait on a webhook.
- **Allowed addresses:** https only, on the normal port. The address must use a host name, not an IP. It can't contain a user name or password, and localhost and internal names are refused.
- **Checks at send time:** the host must resolve only to public IPs. The connection is pinned to that IP so the address can't be switched to another server partway through (DNS rebinding). Redirects are not followed.
- **Signing:** each request carries the header `X-RepairAccess-Signature: t=<unix>,v1=<hex HMAC-SHA256 of "t.body">`, signed with a `whsec_` secret. The secret is stored encrypted and shown only once, on a page sent with no-store headers. "New secret" replaces it.
- **Customer details:** the customer's name, phone and email are sent only when the owner ticks that option. Otherwise only the customer id is sent.
- **Retries:** a failed delivery is tried again after 1, 5, 30, 120 and 360 minutes, then marked failed. The owner can retry a failed delivery by hand. After 50 failures in a row, the webhook switches itself off.
- **Limit:** 10 webhooks per shop.

## Owner API keys

- These are the same keys and scopes the Super Admin can already issue (W128, `ra_api_clients`). Each key has one scope.
- A shop can have 20 live keys.
- Each key is shown once and only its hash is stored. Owners can revoke a key. Issuing and revoking are both written to the audit log.

## Email reports

- **Who gets them:** owners and managers sign themselves up. The report goes only to the email on their own staff account.
- **Periods:** the daily report covers yesterday. The weekly report covers last Monday to Sunday. Both use London time.
- **Timing:** reports go out after 07:00 London time, once per person per period.
- **Contents:** takings, VAT, refunds, sales by branch, the 5 best sellers, and repairs booked, collected, still open and overdue.
- **Who doesn't get them:** disabled or removed staff, and staff from another shop.
- **Failures:** a failed send is recorded but not retried automatically.

## Tests

- `tests/Feature/RaPlatformToolsTest.php`: all 9 tests pass.
- Full suite: 2082 pass and 13 fail. The 13 are the same tests that already fail on unchanged main in this environment: the financial cash session route test and refund tests in the gift card, loyalty, retail acceptance and staff commission suites.

## Existing files changed

- `routes/web.php`: now requires `routes/ra_platform_tools.php`.
- `RaOperationsController::customers`: hides merged records from the customer list.
- `ra/operations/customers.blade.php`: adds a "Find duplicates" button.
- `ra/operations/customer_record.blade.php`: shows a notice on a merged record, linking to the kept record.
- `ra/layout.blade.php`: adds 3 nav items.

## Rollback

1. Run `php artisan migrate:rollback --path=database/migrations/2026_12_15_500000_create_ra_platform_tools.php`.
2. Restore the changed files from batch 4. The BEFORE file lists their batch 4 hashes.
