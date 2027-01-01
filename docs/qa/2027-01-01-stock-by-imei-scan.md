# Stock In and Stock Out by IMEI scan: hand-over for "Repair Access POS – Main chat"

Built and tested only. **Not released, not merged, off for every shop.** The owner approved the plan on 1 January 2027 for the test shop
(shop 24) only. Shop 44 and every other shop each need the owner's own later yes.

- Branch: `claude/stoic-newton-p6w4es`, from `main` at db11c12. Code: up to commit `7757061`; the notes are the commit after it.
- Switch: `RA_SCAN_STOCK_SHOPS`. `0` = off (default). `24` = the test shop. `ra-release.sh` accepts only `0` or `24`; add a shop there after its yes.
- Database: one new, empty table, `ra_unit_second_imeis` (migration `2026_12_31_235000`). No existing table or row changes. It is in
  `expected-pending-migrations.txt` and in the "Clear test data" list. Until the table exists the switch does nothing.

## Worth knowing first

- **Shop 24 is also in `RA_PHONE_TRADE_SHOPS`.** "Off for phone traders" would have hidden this on the test shop. So: a shop named by its
  number gets it; `all` leaves out phone traders and test copies. Shop 24 keeps its own phone trader pages as well. At shop 24 each phone can have its own
  price, so there the price typed in Stock In belongs to that phone; in other shops it is the price of every phone of that kind, and the form says so.
- The camera button needs `RA_CAMERA_SCAN`, already on.
- In the simpler Overview layout there are no Stock In and Stock Out cards, so both scan links are first under More.
- The shared camera script has a new mode for IMEIs only. The existing modes are unchanged; its address goes from `?v=1` to `?v=2` for everyone.

## What it does

| Page | Address | Who |
|---|---|---|
| Stock In | `/pos/stock/in` | owner, manager (own branches) |
| Stock Out | `/pos/checkout/scan` | owner, manager, cashier |
| Take out without a sale | on Stock Out | owner, manager, with a reason |

- The notes from reading the code at 7d2e356 were checked against db11c12 and hold.
- Known phone: the first 8 digits are matched with the shop's own earlier phones, either IMEI. Else search by name, else a short form. No outside look-up.
- **Sold before:** "Customer return" opens Returns on that receipt. "Bought back" opens Buy a device with the phone and IMEI filled in. With the switch on, that
  page accepts a phone sold before: the same record comes back into stock, and the old sale keeps its cost and receipt. With it off, it refuses as now.
- **Two IMEIs:** both are saved and either one finds the phone in Stock In, Stock Out, Checkout and the search at the top. Neither can be added again as
  another phone, also not through the old Add stock page.
- **Counted without an IMEI:** if the branch already counts phones like this, the form asks if this is one of them. Yes takes one off that count in the same save.
- **Taken out:** who, when and why are kept on the phone and listed on Stock Out for owners and managers. Scanning it in Stock In can put it back.
- Extra, small: what you paid and the supplier can be filled in (optional), so profit reports are right.
- Checkout says why an IMEI can't be added (sold, other branch, held, not known) instead of "No exact code found".

## Tests (sandbox, made-up shops, phones and IMEIs)

- Full suite on the final code, in four parts at once: 3,993 tests, 3,988 passed, 2 skipped, 3 errors. The three are `RaSalesSiteTest`; they fail the same way on `main`, because they need built sales-website files that are not in the repository.
  Give each part its own `TEST_TOKEN`: without it the parts share one folder for pretend files, and `RaSellerIdsTest` failed in one earlier run for that reason.
- `RaScanStockTest`: 23 tests. Every case in the plan, the roles, branches, two shops, the switch off, the table removed and put back.
- Two at the same moment, on MariaDB 10.11, two real processes each time (`tests/browser/scan-stock-race.php`): 30 pairs (same phone added, taken out, put back,
  bought back, one box read from either IMEI, scanner against the old Add stock page). One went through each time and the count was right. All migrations ran on MariaDB too.
- Real Chromium with a pretend camera, phone and computer size (`tests/browser/scan-stock.cjs`): a box with a shop barcode and two IMEIs, a wrong barcode, a refused
  camera, typing like a handheld scanner, a finished sale. `add-stock-camera.cjs` (live since 31 December) still passes.
- Switch off: 15 addresses as owner and as cashier compared with `main`, the same apart from `?v=2`.
- **Not tried:** a real phone's camera, the Android app, a real handheld scanner, the live server.

## Release, shop 24 only

1. Merge the branch into `main` after review. Read its own full suite result first.
2. `rehearse`, then `release`, as usual. The migration adds the one table. Nothing changes for any shop yet.
3. With the switch still off, open Overview, Add stock and Checkout at one shop: as before.
4. Put `RA_SCAN_STOCK_SHOPS=24` in the `switches` control file and run `switches`.
5. At shop 24, Overview's Stock In and Stock Out open the scanner. At shop 44 nothing has changed.

## Undo, shop 24 only

1. `RA_SCAN_STOCK_SHOPS=0` through `switches`. The old cards and pages are back at once. Phones already added stay in stock and can be sold.
2. Only if the code must go too: revert the merge. Leave the table: it holds the second IMEIs, nothing else reads it.

While it is off, a phone is found by its first IMEI only, as before.

## What to try on the test shop

Made-up boxes to scan: `docs/qa/2027-01-01-made-up-phone-boxes.png`, open on a screen or printed. The numbers can be typed too: 350000000001012 and
350000000001020 (one box), 350000000001038, 350000000001046, 350000000001053. Scan one box at a time.

1. Overview on a phone: tap Stock In and allow the camera. Point it at a made-up box with two IMEI barcodes. Both IMEIs should show as one phone.
2. Fill in the details, add it, then scan the same one again: "Already in stock".
3. Scan three more of the same model with "Keep scanning" and add them together.
4. Point it at the shop barcode on a box: nothing should be taken.
5. Refuse the camera once and type the IMEI in the box.
6. Stock Out: scan the second IMEI of the first phone, press Sell, scan another at Checkout, and finish with a cash sale.
7. Scan that sold phone in Stock Out (date and receipt) and in Stock In (Customer return, Bought back).
8. Take a phone out as faulty with a reason, then find it in the list on Stock Out.
9. Sign in as counter staff: no Stock In, no "Take it out without a sale".
10. In the Android app: Menu, then Stock In and Stock Out. And once with a real handheld scanner on a computer.
