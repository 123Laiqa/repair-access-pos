# QA: IMEI device checks and WooCommerce stock sync (batch 8, 15 Dec 2026)

Staging only. Both features are switched off by default.

## Switches (.env)
- `RA_IMEI_CHECKS=true` turns on IMEI checks. `RA_IMEI_PROVIDER=fake` (default) gives made-up results; no real provider is built yet.
- `RA_WOOCOMMERCE=true` turns on the WooCommerce screen and `php artisan ra:woocommerce-sync` (not scheduled yet).
- Run `php artisan migrate` first (migration 2026_12_15_800000, additive).

## IMEI checks (owner, manager, staff)
1. POS menu > IMEI checks. Page shows "Test mode" and today's count.
2. Enter a bad number (12345): error, nothing saved.
3. Test-mode answers come from the 14th digit: 9 blocked, 8 finance owed, 7 no record, 6 error, anything else clear. Valid test IMEIs: 356938035643811 (clear), 356938035643894 (blocked).
4. Staff can only pick their own branches; a repair number from another branch or shop is refused.
5. Daily limit (RA_IMEI daily limit 50, config `imei_daily_limit`): failed checks don't count.
6. Buyback review: each intake shows its latest IMEI check, or "not checked yet". Display only; approval is unchanged.
7. Audit log `device_check.run` holds only the last 4 IMEI digits.

## WooCommerce (owner only)
1. POS menu > WooCommerce. Paste store address and a Read/Write REST key (ck_/cs_). Keys are stored encrypted and never shown again.
2. Private or http addresses are refused. New connections start "Not syncing".
3. Test connection does a read-only call. Start syncing, then Sync now.
4. Products are matched by SKU to simple WooCommerce products; stock comes from the chosen branch or all branches; prices are sent only if the owner ticks the box.
5. A key the store refuses pauses syncing and shows the reason. Disconnect deletes the key and product links.

## Known limits
- No real IMEI provider yet (needs an account and API docs, e.g. CheckMEND).
- WooCommerce: simple products only, no variations, no order import; `ra:woocommerce-sync` isn't on the scheduler.

## Tests
`php artisan test tests/Feature/RaConnectionsTest.php`: 7 pass. Full suite: 2100 pass, 13 failures that also fail on main.
