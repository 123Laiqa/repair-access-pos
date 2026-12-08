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
| POS-07 refunds in today's totals | this batch | 1 test | Pending release |

## Rollback

Each release backed up the database and replaced files on the server first
(`ra-run/deploy-backups/`). New tables roll back with `migrate:rollback`.
