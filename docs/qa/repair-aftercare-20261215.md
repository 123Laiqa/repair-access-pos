# Passcodes, intake forms and Google review requests (staging QA, 15 Dec 2026)

Branch `claude/competitor-gaps-batch3`, built on top of `claude/marketing-tools-batch2`. Staging only; every switch is off by default.
Covers these P1 items from the competitor gaps note: passcode or pattern captured at intake, custom intake forms and digital waivers,
Google review request after collection, and the first per-customer contact preference (review requests on or off).

## What it adds
- **Device passcode or pattern** on each repair (owner, manager, cashier, technician in their branches). Stored encrypted. "Show passcode" records who looked and how many times, is never kept in the session and is sent with `Cache-Control: no-store`. Deleted automatically by `ra:repair-aftercare` once the repair is collected or cancelled, even if the switch is later turned off, and when the customer is erased.
- **Repair forms** (owner): data loss, water damage and similar wording. A form can be needed for every repair. The customer ticks to agree and types their name on the shop's screen. The exact wording, its sha256 and the version are kept with the repair; editing a form starts a new version.
- **Google review requests** (owner): one message per collected repair after a chosen delay (0 to 72 hours), by email or by text. Texts go through the SMS credits from batch 1 and only to customers who agreed to texts for that repair. Only repairs collected after requests were turned on are asked. Emails carry a signed stop link (GET shows a button, POST stops), and staff can mark a customer as not wanting requests. Review link: the shop's own link, else the branch's Google place ID, else the website review link.

## Switches (`config/ra_aftercare.php`)
`RA_REPAIR_PASSCODES`, `RA_REPAIR_WAIVERS`, `RA_REVIEW_REQUESTS` (all false). `RA_REVIEW_WINDOW_DAYS` defaults to 14.

## Scheduler
`ra:repair-aftercare` is not added to the scheduler yet (same as batches 1 and 2). At go-live add it, for example every 10 minutes, so passcodes are deleted promptly.

## Tests
`php artisan test --filter=RaRepairAftercareTest`: 9 pass. Full suite: 2068 pass, 13 fail, the same 13 that fail on unchanged main in this environment.

## Owner checks before switching on
- Review request emails go to real customers once switched on; the owner should confirm the wording and that the shop is happy to ask by email or text.
- No third-party account is needed for this batch. Text requests need the Twilio account from batch 1.

## Rollback
`php artisan migrate:rollback --path=database/migrations/2026_12_15_300000_create_ra_repair_aftercare.php`, restore the changed files from the BEFORE hashes, and remove the new files listed in the manifest.
