# Full POS app: front end (26 Dec 2026)

**State:** approved by the owner on 26 Dec 2026 (retail view 14:03 UTC, parts and accessories view 14:20 UTC). Connecting it to the POS has started: see *Connected, batch 1* below. The review build itself still talks to no server.

- **What:** all 288 pages of the web POS in the phone app (`mobile/staff/src/full`), from the owner's drawing. Every page name was checked against
  `php artisan route:list`: 288 of 288 are real pages. Two stay on a computer and say so (print agent, desktop till). The Old dashboard's 18 sections are pages too, for the shop that has it.
- **Fits the shop (owner, 26 Dec):** the app shows only what the shop does. Switches for repairs, phones, parts and accessories, with four ready setups, and
  public, trade or both kinds of customer. The test shop opens as *Parts and accessories*: no repairs, no phone buying, and Prices has Parts and
  Accessories, each with shop and trade prices. It is set in Plugins, which is where the web POS keeps the same choices (*What you mainly sell*).
- **One app, and each shop's account gets its own version (owner, 26 Dec):** the email used at sign-in decides it; the sample accounts are listed under the
  sign-in box. The parts and accessories account follows that trader's earlier dashboard, reviewed from the 18 Dec walkthrough and the sections in
  `RaSptDashboard::PAGES`: orders, new shops and new devices to approve, app customers, four price lists with a web and an app price, support tickets, push
  notifications, delivery types, referrals, brands to models, app pages, banner, users and roles. Its *Products* pages are the POS's own Products page. Other POS tools
  are off for that account, in 13 groups in Plugins, until it switches them on. All records are made up.
- **Layouts:** the web POS's own layouts (all but the two that are only for named shops) set the phone's bottom buttons, first page and colours. Fonts and
  corner shapes stay the app's own. `php scripts/pos-layouts.php` copies them from `pos/config`.
- **Part prices:** the web POS already has them, on `ra.price-grid` (models by parts, till price, price lists or stock). An earlier note here said it did not; that was wrong.
- **Eva:** her screen is there to look at. Its buttons do nothing.
- **Review build:** `deploy/admin-app-review/index.html`, one file, made-up shop, no requests to any server.
- **The app in use today** is unchanged: its build has none of `src/full` in it. One library was added, `react-native-svg` 15.16.0 (the version Expo 58 lists).
- **Tests:** `test/full-app-press.cjs` (every button on 334 screens for each of the four kinds of shop, upright and sideways, and no words about work the shop
  does not do) and `test/full-app-jobs.cjs` (26 jobs, such as a sale, trade prices, packing an order, approving a shop, signing in as another shop, a booking, buying a phone, changing the kind of shop, every layout with
  every kind of shop, sign-in, browser Back, and what a manager can open). Both pass. Run in Chromium only, not yet on a real iPhone or Android phone.
- **Rollback:** delete the review files from the web address. No migration, no server change.

## Connected, batch 1 (26 Dec 2026)

Built and tested on made-up records in a local POS. **Not released, not built as a phone app, not tried on a real phone.**

- **One app, the login decides.** Sign-in is the POS's own (email, password, code). `GET /api/v1/staff/setup` then says what the shop is. An owner or manager of a shop with
  its own dashboard gets the approved dashboard app (`mobile/staff/src/desk`); everyone else gets the staff app that is in use today. No made-up records are in this build.
- **Works on real records through the POS:** Home, orders and their status, new shops (approve with a price list), new devices (approve, reject), app customers
  (discount, suspend, reactivate), support tickets (read, reply, status), web and app prices per price list, notifications to customers, and 14 read-only lists.
  New sale, products and stock, repairs (if on), printers and signed-in phones are today's connected screens. Home refreshes every minute.
- **Asks first:** cancel an order, reject a device, suspend, send to all customers, any App price. The server refuses these without a yes. A price changed elsewhere is not written over.
- **Server:** `RaMobileDeskController`, `RaMobileDesk`; changes go through `RaSptDashboard::change()`, so rules and audit are the web page's.
- **Faults fixed in today's phone sale:** a tracked phone asks for its IMEI; a sale the till refuses says *Not sold* and keeps the basket; the basket is checked before a card is charged,
  and if recording still fails after payment it says so and only records again, never charges again. Sign-in has its own request limit, so a busy shop can't lock a colleague out.
- **Practice copy:** has shops, a device and a ticket to try, and its prices now show (they were blank on the web page too).
- **Not connected yet:** the other approved pages (reports, connectors, marketing, settings, adding or removing products, brands and so on), layouts for other shops, the approved look for
  other shops, Eva. *Ask for quote* and *Hide* on a price, and changing accessory prices, are not in the dashboard's own service.
- **Switches, all off by default:** `RA_MOBILE_STAFF_API_ENABLED` (already needed by today's app), new `RA_MOBILE_FULL_APP`, `RA_SPT_DASHBOARD_ENABLED` with its shop list, and
  `RA_SPT_WRITES_ENABLED` for changes. `RA_SPT_SAMPLE_SHOP_IDS` gives our own test shop the practice copy. No migration.
- **Order of release:** server first, then the switch, then the phone build. A new phone build on an old server simply shows today's app.
- **Tests:** `RaMobileDeskTest` (7: off switch, shop against shop, roles, every step, read-only mode, faults not leaking, sign-in limit, figures, card check); `mobile/staff/test/desk-connected.cjs` signs in as
  three people against a local POS and does 28 checks. Not tested: a real card payment, a real phone, the live dashboard service.
- **Whole POS suite:** 332 of 333 test files pass; `RaSalesSiteTest` needs the sales website built first (`website/posweb/dist`), not touched here.
- **Practice only for now (owner, 26 Dec):** `RA_MOBILE_FULL_APP_PRACTICE_ONLY` is on by default. The dashboard app then opens only for the practice copy; a shop with a real dashboard keeps today's app and none of its records can be read or changed from the phone.
- **Rollback:** `RA_MOBILE_FULL_APP=false`; every login gets today's app.
