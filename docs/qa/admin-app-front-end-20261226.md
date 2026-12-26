# Full POS app: front end (26 Dec 2026)

**State:** built, waiting for the owner's approval. Nothing is connected to the POS yet, and nothing after the front end starts before that approval.

- **What:** all 288 pages of the web POS in the phone app (`mobile/staff/src/full`), from the owner's drawing. Every page name was checked against
  `php artisan route:list`: 288 of 288 are real pages. Three stay on a computer and say so (print agent, desktop till, old dashboard).
- **Fits the shop (owner, 26 Dec):** the app shows only what the shop does. Switches for repairs, phones, parts and accessories, with four ready setups, and
  public, trade or both kinds of customer. The test shop opens as *Parts and accessories*: no repairs, no phone buying, and Prices has Parts and
  Accessories, each with shop and trade prices. It is set in Plugins, which is where the web POS keeps the same choices (*What you mainly sell*).
- **Layouts:** the web POS's own layouts (all but the two that are only for named shops) set the phone's bottom buttons, first page and colours. Fonts and
  corner shapes stay the app's own. `php scripts/pos-layouts.php` copies them from `pos/config`.
- **Not in the web POS yet:** *Part prices* (`ra.grid.parts`). The POS has repair, buy and sell, and accessory price sheets, but none for parts, so that sheet
  has to be built when this page is connected. Part prices themselves are already there, on products and price lists.
- **Eva:** her screen is there to look at. Its buttons do nothing.
- **Review build:** `deploy/admin-app-review/index.html`, one file, made-up shop, no requests to any server.
- **The app in use today** is unchanged: its build has none of `src/full` in it. One library was added, `react-native-svg` 15.16.0 (the version Expo 58 lists).
- **Tests:** `test/full-app-press.cjs` (every button on 313 screens for each of the four kinds of shop, upright and sideways, and no words about work the shop
  does not do) and `test/full-app-jobs.cjs` (21 jobs, such as a sale, trade prices, a booking, buying a phone, changing the kind of shop, every layout with
  every kind of shop, sign-in, browser Back, and what a manager can open). Both pass. Run in Chromium only, not yet on a real iPhone or Android phone.
- **Rollback:** delete the review files from the web address. No migration, no server change.
