# Full POS app: front end (26 Dec 2026)

**State:** built, waiting for the owner's approval. Nothing is connected to the POS yet, and nothing after the front end starts before that approval.

- **What:** all 288 pages of the web POS in the phone app (`mobile/staff/src/full`), from the owner's drawing. Every page name was checked against
  `php artisan route:list`: 288 of 288 are real pages. Three stay on a computer and say so (print agent, desktop till, old dashboard).
- **Eva:** her screen is there to look at. Its buttons do nothing.
- **Review build:** `deploy/admin-app-review/index.html`, one file, made-up shop, no requests to any server.
- **The app in use today** is unchanged: its build has none of `src/full` in it. One library was added, `react-native-svg` 15.16.0 (the version Expo 58 lists).
- **Tests:** `test/full-app-press.cjs` (every button on 312 screens, upright and sideways) and `test/full-app-jobs.cjs` (13 jobs, such as a sale, a booking,
  buying a phone, sign-in, browser Back, and what a manager can open). Both pass. Run in Chromium only, not yet on a real iPhone or Android phone.
- **Rollback:** delete the review files from the web address. No migration, no server change.
