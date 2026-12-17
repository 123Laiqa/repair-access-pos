# QA evidence — Claude batches, 8 December 2026

Sandbox proof is the automated suite (PHPUnit, SQLite, synthetic shops).
Live readiness is the separate "Live" column. No hostnames or customer data here.

| Item | Commit | Sandbox | Live |
|---|---|---|---|
| Counter booking access synced from live | 4e521d5 | 4 tests | Already live (source synced from it) |
| S-05 booking-copy emails (flag `RA_BOOKING_COPY_EMAILS`, off) | 164c03d | 10 tests | Deployed, switched off; no copies sent |
| S-01…S-11 settings gaps | 164c03d | covered in the 10 tests | **15/15 live checks passed** on the owner's test shop through the real bookings API (valid booking, replay, closed day, switched-off method, card not enabled, foreign branch, branch + £0 waived fee, no copies while off). Settings snapshot restored, test booking and temporary API key removed. |
| Wave 02 duplicate checkout submission | b2afb1d | 4 tests | Protection already live; one live sale verified earlier |
| Stock requests backend (3 switches, off) | 710d567 | 13 tests | Deployed, switched off. Screens blocked on an approved design. |
| Warehouses hidden from public site | f5b7344 | 1 test | Deployed |
| Super Admin Commissions & billing (platform Stripe) | 2988807 | 6 tests | Deployed; pages render on live; charging off; keys not yet entered |
| CRM shop links | live data fix | — | Wrong links removed (backed up); Phone Labs client linked to its POS shop and branch; audited |
| POS-01…POS-08 | existing | 11 tests (were already built) | — |
| POS-07 refunds in today's totals | ed49c2b | 1 test | Pending release |

## CLAUDE.md backlog (12 items) — built, awaiting staging/live verification

Every new feature has its own Manage features switch, **off by default**. Screens are
JSON endpoints or small additions to existing pages until designs are approved.

| Backlog item | Commit | Sandbox | Notes / blockers |
|---|---|---|---|
| Reloadable gift cards | fcb5f11 | 8 tests | Issue/reload, partial redemption, refund back to the card, retries safe, cash in till ledger |
| Customer loyalty points | f638c58 | 6 tests | Earn per £, pay with points, reverse on money refunds, restore on points refunds |
| Staff sales commissions | a800842 | 4 tests | Rate frozen at sale, returns adjust at original rate, per-employee period report |
| Device diagnostics import | 5280ee1 | 5 tests | JSON/CSV; IMEI/serial match; unmatched needs confirmation; repeats flagged |
| Signature on paired customer display | 921c94d | 4 tests | Device token pairing; bound to repair + quote version + terms hash; expiry/cancel refused. Display app screen needs design |
| Repair pickup code | b37696f | 6 tests | 6-digit, expiring, single use, named collector, 5-try lock, reissue replaces |
| Warranty period + claim assignee | 36c1614 | 2 tests | Coverage snapshot on claim; assignee must be branch staff |
| PO expected delivery date | 3203068, 2a51833 | 2 tests | Nullable; shown on order, goods-received page and supplier document |
| Supplier email cover note | 3203068 | 2 tests | Previewed, saved in dispatch snapshot hash, used on send and retry |
| Shop-controlled payment link expiry | a0084e1 | 3 tests | 35 min–23 h (provider 30 min–24 h); default 45; existing links unchanged |
| Marketing idea filters | 9dbd87c + CRM | 2 tests; CRM live smoke | POS side done. CRM (8 Dec, applied on the server, source not in a repo): `daily_tips.topic` + `channels` (additive migration `2026_12_09_210000`), office editor fields, portal tips feed returns them. Rollback: restore the backed-up files and roll back that migration. Branch limits stay POS-side (CRM tips are shared by every shop, so CRM sends no branch list) |
| Online order dispatch cut-off | b1bac4c | 5 tests | Branch-local cut-off, weekdays, closures, both 2026 UK clock changes. Storefront display needs design |

## Trial billing test mode (17 Dec 2026)

| Item | Branch | Sandbox | Notes |
|---|---|---|---|
| Accepted trial terms kept per shop; dates re-confirmed if they moved; repeated failed-payment notices fixed | claude/trial-billing-test-mode-20261217 | 7 end-to-end tests (fake Stripe test client, signed webhook) | Not deployed. Stripe test keys not entered. Live charging off. See docs/ops/trial-billing-test-mode-20261217.md |

## Rollback

Each release backed up the database and replaced files on the server first
(`ra-run/deploy-backups/`). New tables roll back with `migrate:rollback`.
