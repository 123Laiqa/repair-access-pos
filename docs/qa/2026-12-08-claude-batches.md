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

## 18 Dec 2026 — Retail themes: trade-in (Sell) journey and giveaway banner

Reported by the owner: the device trade option in the retail website themes was not working, and "Sell my device" showed iPhone 17 256 GB.

Findings (local browser walk-through of the core storefront that every retail theme skin uses):
- Theme Store live demos had **no trade-in sample offers**, so Sell showed "0 products" / "No matching items available" in every retail theme demo.
- Choosing a device to sell **preselected its highest-priced storage option** (for example 256 GB) instead of letting the customer choose; with a live shop's offers this shows e.g. "iPhone 17 256GB" without the customer picking it.
- A shop with no published trade-in prices showed empty Sell grids and "Get started" led to an empty catalogue.
- Premium Repair (V3) (`phonelabs-v3`) hides Sell on live shops by design ("Selling online isn't part of this website yet"); its preview-only sell form is unchanged.

Changes:
- `dedicated-shop.html`: `sellStartVariant()` — a model with several storage/RAM/colour options starts with none chosen ("Choose your device specifications", Continue disabled); one-option models go straight to conditions. No trade-in prices → "Get your valuation in store" notice and Get started opens the store page.
- `RaThemeShop::sampleItems()`: sample trade-in offers (4 models, one with two storage options, 3 conditions each).
- Giveaway banner: `RaGiveaways::websiteBanner()` adds `profile.giveaway` only while `RA_GIVEAWAYS` is on and the shop has an open giveaway that has started; the storefront links only to `/giveaway/{32-char token}`. Demos show a sample banner whose button says entries are off.

Tests: `RaStorefrontSellAndGiveawayTemplateTest` (3), `RaGiveawaysTest` (+1, cross-shop and switch checks), `RaThemeShopTest` demo test extended. Full suite 2468 passed.
Browser evidence (local, sample data): multi-storage model → specs chooser → 128GB → Good £200 → step 3 summary "128GB storage · Good"; single-option model → conditions directly; empty offers → notice → Get started → /stores; giveaway banner on Repair and Sell home pages, demo button toast.
Rollback: revert the merge commit and re-run the release (no migration, no data change). The giveaway banner stays hidden while `RA_GIVEAWAYS` is off (live: off).

## 18 Dec 2026 — Repair Agent chat (website icon, owner permission, POS support chat)

Requested by the owner (relayed from the other session, voice): website live chat as one small "Repair Agent" icon at the bottom right that shows short messages; Repair Agent asks the POS admin before replying to website chats; the same Repair Agent in the POS lets shop staff talk to the Repair Access support team; Ollama answers (prices with a greeting, human handover) are Dot's side.

Batch 1 — website chat (`RA_LIVE_CHAT_ENABLED`, off on live):
- `widget.js`: round icon with a "Repair Agent" name tag; short messages (welcome or the shop's welcome message, price help when automated replies are on, online/offline) shown one at a time each visit; × hides them for the visit; panel title "Repair Agent". Messages are written with textContent.
- `RaLiveChat::publicStatus` adds `agentName` and `tips`.
- Owner permission: Live Chat inbox shows "Repair Agent would like to reply to your website chats" (owner only, only while `RA_LIVE_CHAT_AI_AVAILABLE` is on, chat on, AI replies off). Allow turns AI replies on with the shop's other settings unchanged (audited); Not now hides it for 7 days (audited).

Batch 2 — POS support chat (`RA_SUPPORT_CHAT_ENABLED`, new, off by default):
- Migration `2026_12_18_050000_create_ra_support_chat` (additive: `ra_support_chat_threads`, `ra_support_chat_messages`).
- POS: Repair Agent icon bottom right for active shop users (not support-access sessions); greeting warns not to share passwords or card details; unread badge and "You have a reply" message; idempotent sends (client token).
- Super Admin → Support chats: inbox (open/closed), thread, reply (idempotent), close. Each shop user sees only their own conversations; no email or outside sending.

Tests: `RaLiveChatTest` +2, new `RaSupportChatTest` (4). Full suite 2474 passed. Migration also run on local MariaDB 10.11.
Browser evidence (local, synthetic shop/users): website icon + tips + panel title; POS owner sends "How do I print a repair label?", Super Admin inbox shows "1 new", reply appears in the POS panel within one poll.
Rollback: switches off = no change visible. Code: revert the merge and re-run the release; the two new tables can stay (unused) or be dropped by the migration's down().
Not built here: Ollama answers for support chat (Dot's AI side; the website chat already has the AI worker connection).

## 18 Dec 2026 — Theme Store: combined-shop designs (step 1 of the owner's design order)

Owner-approved order (18 Dec): combined shops → premium themes → POS public website → own multi-vendor marketplace design.

- Six new look-only designs on the approved storefront (`tools/storefront-themes/generate_skins.py`, 31 designs; the 25 earlier designs regenerate byte-identical):
  - Accessories & Parts: Fix & Kit, Spare & Case
  - Accessories & Devices: Phone & More, Handset House
  - Devices, Accessories & Parts (all-in-one): Tech Superstore, One Stop Mobile
- New Theme Store filters `accessories_parts`, `accessories_devices`, `all_in_one`.
- Live demos now show only the shop type's sections (`RaThemeShop::demoSections`): all-in-one Buy/Accessories/Parts, accessories+parts Accessories/Parts, accessories+devices Buy/Accessories, and accessories-only now Accessories only (it previously showed all four sections). Repair-shop designs are unchanged.
- Thumbnails 640×1600 desktop and 390×2400 mobile, taken from the local demos.

Evidence: local demos (theme shop on, synthetic sample data) showed the expected header tabs for all six plus Case Studio and Classic Retail, with no page errors. Tests: `RaThemeDesignsTest` updated (31 designs, groups) and a new demo-sections test. Full suite 2475 passed.
Rollback: revert the merge; no migration and no data change. Theme Store stays off on the Burnley live hosts (`RA_THEME_SHOP_ENABLED`).

## PR 135 (18 Dec 2026): nine premium (paid) Theme Store designs

- Step 2 of the order the owner approved on 18 Dec: combined shops → **premium** → POS website → marketplace design.
- `generate_skins.py` gains a premium look layer. It adds:
  - glow shapes behind the hero;
  - gradient buttons that lift;
  - cards that rise, with a picture zoom;
  - a gradient rule under section headings and a gradient edge on the footer.
- Each design also has one signature style:
  - **glass**: frosted header and search;
  - **aurora**: a slowly moving hero gradient;
  - **editorial**: large display headlines and rules between sections;
  - **luxe**: a spotlight hero and a gradient logo.
- Motion turns off under `prefers-reduced-motion`. All colours come from the design variables, so shop branding still recolours the page. The underlying storefront is unchanged (the test strips the skin and compares the page with the core template).
- The nine designs, by group:
  - Retail repair: aurora-repair, glasshouse, noir-gold, editorial-fix
  - All-in-one: flagship-store
  - Accessories & devices: pulse-mobile
  - Accessories only: atelier
  - Trade devices: prime-devices
  - Trade parts: parts-pro-elite
- Manifests carry `"tier": "premium"`. **No price is set.** Each card shows "Premium design: price coming soon", a quote returns `unavailable`, and checkout refuses the design until Super Admin sets a price in the Theme catalogue. Setting prices is the owner's decision.
- Total designs: 40. The existing 31 regenerated byte-identical.
- Tests: RaThemeDesignsTest updated (40 designs, group counts, a premium tier/price test). Theme tests: 34 passed. Full suite: 2475 passed.
- Local browser: all nine demos load with no page errors. Each shows its own section tabs. A contact sheet was reviewed.
- Rollback: delete the nine folders, or revert the merge. No migration, no switch change.

## PR 136 (18 Dec 2026): theme purchases closed on live, and a whitelisted switches action

- The owner asked to turn on the themes and live chat on live. On live, the Theme Store and theme shop switches were already on but `RA_THEMES_ENABLED` was off. The theme gateway was unset, which means the *simulated* gateway, so a shop could have "paid" on a test page and received a licence.
- New `RA_THEME_GATEWAY=off`: `RaThemeStore::purchasesClosed()` refuses any checkout with a total above £0 before a hold or order is made. The use page shows "Theme purchases open soon" with a preview link and no payment button. Super Admin licence grants and free switches still install.
- `deploy/cpanel/ra-release.sh` has a new `switches` action. It accepts only `RA_THEMES_ENABLED`, `RA_LIVE_CHAT_ENABLED` and `RA_SUPPORT_CHAT_ENABLED` (true/false) and `RA_THEME_GATEWAY=off`. Any other name or value stops the action with nothing changed. A dated `.env` copy is kept and restored if the smoke test fails. Tested locally with a fake `.env`: allowed set applied; live payments, `stripe` and injected values refused.
- Live chat stays off for every shop until that shop turns it on in its Live Chat settings. AI replies stay off (`RA_LIVE_CHAT_AI_AVAILABLE` is not touched).
- Tests: RaThemeStoreTest +1 (14 passed).
- Rollback: restore the `.env` copy named in the log, or run `switches` with the earlier values.

### 18 Dec 2026: switches set on live, plus one more allowed switch (PR 137)

- Live `switches` run (log `ra-release-20261218-002549-switches.log`) set `RA_THEME_GATEWAY=off`, `RA_THEMES_ENABLED=true`, `RA_LIVE_CHAT_ENABLED=true` and `RA_SUPPORT_CHAT_ENABLED=true`. Smoke test same as the last release (the main domain answers 404 from the app because it is served by the separate website). `.env` copy: `~/backups/env-20261218-002549`.
- The theme demos still answered 404: the portal split serves `/theme-demo/*` and `/storefront-preview/*` only with `RA_THEME_PAGES_ON_PORTAL_HOSTS=true`. Added that name (true/false) to the allowed switches.

## PR 138 (18 Dec 2026): POS UX batch from the owner's live walkthrough

The owner's requests (18 Dec, after logging in to the live POS):
- improve the UI/UX;
- add Manage features and a Mailbox to the sidebar;
- let shops create and use business email (cPanel), with instructions and a default `pos@` address;
- make Website Management a few steps the shop can follow, with optional steps it can skip;
- improve the Stock In, Stock Out and Book Repair cards.

What changed:
- **Sidebar (starter menu):**
  - **Mailbox** appears when Business Email is on and the user can use a mailbox.
  - **Manage features** appears for the owner, not during a support session.
  - Both sit just above Settings, and the Settings page no longer lists them twice.
- **Mailbox:**
  - new `WhmMailboxProvisioner`. It creates `name@shop-domain` inside the reseller-owned cPanel account that hosts the shop's verified domain, using the WHM driver's server-only token.
  - Only the `Email::list_pops` and `Email::add_pop` calls are used. It never deletes, edits or reads an existing mailbox. An address that already exists is reported, not recreated, and another reseller's domain is refused.
  - The password is 20 random characters, stored encrypted by the POS connection and shown to the owner once.
  - The form suggests `pos` for a shop's first address.
  - A "How to create and use your business email" guide on the Mailboxes and new-address pages gives the steps and the IMAP/SMTP settings.
  - Off unless `RA_EMAIL_PROVISIONING_ENABLED=true` and `RA_HOSTING_DRIVER=whm` with the WHM settings. Until then requests are saved as "Waiting: not set up yet", as before.
- **Website Management:**
  - opens as **Set up your website**: 10 ordered steps, a progress bar, Mark as done, Skip for now (optional steps only) and Reopen.
  - A saved website domain counts as done automatically.
  - "All settings" keeps the earlier page.
  - New table `ra_website_setup_steps` (additive migration `2026_12_18_090000`). Each change is audited. Owner only, per shop.
  - Switch `RA_WEBSITE_SETUP_STEPS` (default on); off shows the earlier page.
- **Overview cards:**
  - Stock In, Stock Out and Book Repair redesigned with line icons, a coloured header strip, a visible start button, quick links (Inventory/Products, Customers, Repair tickets) and a hover lift. Reduced motion is respected.
  - Permissions, disabled reasons and active-branch links are unchanged. The Book Repair wording no longer says "walk-in".
- **Release switches:** `RA_BUSINESS_EMAIL_ENABLED` and `RA_EMAIL_MANAGEMENT_ENABLED` (true/false) added. Mailbox creation (`RA_EMAIL_PROVISIONING_ENABLED`) is deliberately not on that list.
- **Not found:** `pos@phonelabsburnley.co.uk` does not exist on the phonelabs cPanel (read-only list of addresses). `phonelabs.co.uk` is on another cPanel account that this session has no token for.

Tests:
- new RaWhmMailboxProvisionerTest (3) and RaWebsiteSetupStepsTest (3);
- RaStarterMenusTest +1, RaEmailManagementTest +1;
- navigation test uses `?view=all`;
- full suite: 2484 passed.

Local browser checks:
- sidebar shows Overview, Checkout, Repairs, Stock, Website Management, Marketing, Mailbox, Manage features, Settings;
- the overview (desktop and phone), setup steps, Mailboxes guide and new-address pages render with no page errors.

Rollback:
- revert the merge;
- `RA_WEBSITE_SETUP_STEPS=false` restores the earlier Website Management page;
- the new table can stay, or be dropped by the migration's down().

## 18 Dec 2026: SPT Manchester "App dashboard" in the POS (phase A)
- Owner request (18 Dec): the SPT shop gets a copy of its app admin inside the POS, same menus and look; changes made in either place show in both because both use SPT's own API.
- Built from SPT's documented dashboard API and a read-only walkthrough of its admin (shared folder, 18 Dec).
- Sidebar button "App dashboard" (allowlisted shop, owner/manager); 21 pages in SPT's order plus a support-ticket thread. SPT-style stat cards, filters, page sizes and paging. Dashboard cards use real orders, customers and approvals.
- Changes behind a second switch, RA_SPT_WRITES_ENABLED (off): order status (Cancelled needs a confirm tick), device login approve/reject, business verification approve with price list, customer discount and suspend/reactivate, ticket reply/status, push broadcast (confirm tick, minimum length). Each change sent is audited (spt.<action>). No stock or catalogue edits yet: they need a version check first.
- Sign-in: the POS uses its own SPT admin account from the server environment only; the session is kept encrypted for up to 20h. Contact details partly hidden by default (RA_SPT_MASK_CONTACTS).
- Tests: RaSptDashboardTest 4; full suite 2487 passed.
- Release switches added: RA_SPT_DASHBOARD_ENABLED, RA_SPT_WRITES_ENABLED, RA_SPT_DASHBOARD_SHOP_IDS. The API address and sign-in are typed into the live .env by the owner or Dot.
- Blocked: live check needs the POS's SPT admin account in the live .env. Next: stock/catalogue edits with a version check, product pricing grid, app orders and stock linked to the regular POS.
- Rollback: RA_SPT_DASHBOARD_ENABLED=false, or revert this PR.

## 18 Dec 2026: SPT Manchester App dashboard (live check + phase B)

- PR 145 (112aff5): `ra:spt-check` read-only operator check (counts, column fill, field names; never values), release
  actions `sptcheck` and `switchesundo`, newline-safe switch writes. Released live; dashboard switched on for one shop.
- Live check: all 21 pages answered with SPT's real data; column mappings matched SPT's field names. Blank cells
  come from gaps in SPT's own data (phones, unlinked orders, release years).
- PR 147 (e83513a): phase B. Product edits (name, SKU, stock, shown) and product price grid with per list/channel
  price setting. Both refuse to save when SPT changed the record after the page opened; App prices need a confirm
  tick because SPT notifies app users. Behind `RA_SPT_WRITES_ENABLED` (still off). Released live; grid reads real prices.
- Tests: full suite 2489 passed. Rollback: switch `RA_SPT_DASHBOARD_ENABLED=false`, or `switchesundo`.
- Blocked on SPT's side: stock adjust/history calls, a "changed since" filter and paging for orders/products, needed
  for a reliable two-way stock and order sync with the POS.

## 18 Dec 2026: SPT copy into the POS, two-way sync, price grid

- PRs 150–152 and follow-ups: "Copy SPT into the POS" (preview with fingerprint, owner approval, one transaction,
  undo while unused), `ra_spt_sync_state` (additive migration), two-way sync (`ra:spt-sync`, every 5 minutes),
  Old dashboard name, price grid (`/pos/price-grid`).
- Live: the owner approved preview 3d9844b35829 in chat; copy applied 18 Dec 09:00 UK (453 models, 1,021 products,
  45,473 units, 683 prices, 100 customers). Sync dry run: 1,021 checked, 0 differences; `RA_SPT_SYNC_ENABLED=true`.
  `RA_SPT_SYNC_APP_PRICES` stays off (SPT notifies app users on App price changes).
- Tests: full suite 2492 passed. Rollback: `RA_SPT_SYNC_ENABLED=false`; copy undo on the copy page while unused.
- Open: SPT staff logins (owner to supply names/roles/emails); App price sync decision.

## 18 Dec 2026: trial starts on delivery (Super Admin delivered date)
- Owner request (18 Dec, voice): no payment until the shop is delivered to the customer and they start using it; the trial starts on the delivery day. He said yes to a delivered date per shop in Super Admin.
- Switch `RA_TRIAL_START_ON_DELIVERY` (off). When on, every new shop's plan is created waiting for delivery: nothing is collected or retried, no trial countdown runs, and the shop's website is never taken offline for payment.
- Super Admin → Commissions & billing → "Shop delivery and trial start" (`/admin/billing/delivery`): Mark delivered (today or earlier) recounts every plan date from that day with the numbers the owner accepted (30-day schedule: day 8 collection, day 30 trial end; monthly plans: free month from delivery). "Hold until delivered" puts an existing shop on hold while nothing has been paid on it.
- Unchanged after delivery: failed payments and retries, Paid offline, cancelling and refunds. A held plan keeps waiting even if the switch is turned off.
- Owner pages (welcome, Plan and billing, Manage Subscriptions), the welcome email and the payment step say the trial starts on delivery. The payment-step terms wording while on is version 2026-12-18 and needs the owner's approval before the switch goes on. The public signup and pricing pages still show signup-day dates.
- Tests: RaShopDeliveryTest 12; full suite 2500 passed.
- Rollback: `RA_TRIAL_START_ON_DELIVERY=false` (held plans still wait; mark them delivered or revert); the migration's down() drops the four new columns.

## 18 Dec 2026 — PR 143 release batch (mailbox, marketing, repair price grid, stock flow) + budget + mailbox settings

- PR 143 merged into main (conflicts in `deploy/cpanel/ra-release.sh`, `manage_prices.blade.php`, `starter_nav.blade.php` resolved by keeping both sides).
- Marketing plans: the three unpriced drafts are replaced by Dot's draft prices, awaiting the owner's review (GBP per shop per month, AI / Human / AI + Human). Marketing channel cards, plans and Studio chat were switched back off on live at 12:12 UTC until the access fix is done:
  Google Ads management 79/179/139, Local SEO 69/199/149, Social media management 59/159/119, Banners and graphics 29/89/59,
  Short videos and reels 49/149/99. Ad spend is separate. A shop can combine services; a new choice replaces only a pending
  choice in the same service. Wider services show "Request a quote". Choosing never charges.
- Google Ads "Control my budget" (approved design): dropdown with one daily budget box and the helper text
  "Enter the daily budget you want to spend on Google. Setting the budget to zero stops all your ads." Owner only; saved and
  audited (`ra_marketing_ad_budgets`); nothing is sent to Google from this action. Shows only where Google Ads is switched on.
- Super Admin > Mailbox settings: price per mailbox and free trial days (`ra_mailbox_pricing`). Charging stays off
  (`RA_MAILBOX_CHARGING_ENABLED`, default false, not in the release switch allow list), so mailboxes are free.
- Tests: RaMarketingPlansTest, RaMarketingTest (budget), RaMailboxPricingTest (new). Full suite 2549 passed.
- Rollback: the single additive migration `2026_12_18_120000_pos_mailbox_marketing_prices_stock` drops its own tables on
  rollback; switches revert with `run.sh switchesundo`.

## 18 Dec 2026 — Old dashboard drag and drop fix (brands, devices, models, products)

- Devices, models and products show drag handles without a filter: rows are grouped by parent and drag only within their own
  brand / device / model; paging stays. Choosing a parent still shows the whole group on one page.
- Saving merges the dragged rows into the parent's full current order from SPT (rows on other pages keep their places),
  then reads SPT again and only says "saved" if SPT kept the new order; otherwise it says it was not saved.
- Letting go anywhere on the screen (even outside the table) now saves; before, the drop could be missed.
- Audit rows record SPT's HTTP status; `sptcheck` lists the last 15 catalogue writes (action, ok, status, count only).
- Tests: RaSptCatalogueTest (stateful SPT fake: order survives a reload; SPT ignoring the order is reported). Browser check
  with Playwright on the rendered page. Full suite 2549 passed.
- Rollback: redeploy the previous release; no migration.
- Follow-up: live SPT sends /models 100 at a time (453 in total), so the Models page only listed the first 100 and a
  device's later models could not be reordered. Lists the POS pages itself are now read in full (all SPT pages), for both
  the page and the reorder check. Test: `test_a_paged_spt_list_is_read_in_full`. Full suite 2550 passed.

### Keep it free (18 Dec 2026, owner request relayed from the main chat)

- One platform-wide Super Admin setting, `/admin/keep-free` (table `ra_platform_flags`, key `keep_free`; falls back to
  `RA_KEEP_FREE`, default off). While on, nothing can charge: subscription and trial collection return nothing due,
  platform billing statements are off, platform store and theme purchases complete at £0 (theme licences recorded with
  source `free`), Growth Centre offers accept without checkout, marketing balance is not deducted, marketing Studio is open,
  and new trial signups skip the card step (gateway `free`, label "Free while testing", not paid offline).
- Switching it off needs the typed confirmation START CHARGING; both directions are audited (`platform.keep_free_on/off`).
- Shops that signed up while free have no card on file, so they stay out of collection after the switch goes off until a
  card is added (follow-up: a "add a card" step for those shops before charging starts).
- Tests: RaPaidOfflineTest (2 new), RaThemeStoreTest (1 new). Full suite 2553 passed.
- Rollback: set `RA_KEEP_FREE` back to its previous value via switches, or `switchesundo`; the migration only adds a table.

### Repair Access home page design live (18 Dec 2026)

- The owner-approved 18 Dec home page design (`website/home-design-20261218`) is live on phonelabsburnley.co.uk. Its
  links go to the POS subdomain. Integrations that are not built yet, the trade ordering and delivery parts of the
  Repair Agent video, and the app store apps are marked Coming soon.
- The first upload was blocked by the site's strict security policy (no scripts and no inline styles), so it was
  restored from backup within minutes. The page was then split into `home.css` and `home.js`, and the policy was
  widened only for same-site scripts, Google Fonts, inline styles and `data:` images.
- Checks: in a headless browser against live, there were no console or policy errors; the nav dropdowns, feature,
  app and integration pages, the theme store (including opening a theme in a new tab) and the booking demo all
  worked; and there was no sideways scroll on a phone. The POS login, start-trial, terms and privacy pages, the
  Super Admin login and the SPT POS login all return 200.
- Rollback: see `website/home-design-20261218/README.md` ("Live").


## SPT website designs on the live catalogue, section switches and "Use this design" (18 Dec 2026)

- Test websites testweb2-6.sptmanchester.co.uk read SPT's public catalogue server-side, read-only (`spt-live.php`): 14 brands, 425 models, 454 parts, real photos. Browser-checked at 1366px and 360px on every site: no errors, no sideways scroll.
- POS > Old dashboard > **Website designs** (`/pos/app-management/spt/website`): Parts/Accessories/Phones switches (owner or manager), published at `/pos/spt-site/settings.json` and read by the sites within about 2 minutes.
- "Use this design": warning, then a second step for the owner only (tick + type `sptmanchester.co.uk`). The POS records a one-time ticket; `spt-apply.php` in the SPT hosting account backs up the current site outside the web folder, copies the chosen site build in and writes `spt-design.json`, which the POS reads back. Undo restores the last backup. No DNS change.
- **Blocked:** `RA_SPT_SITE_SWITCH_ENABLED` stays off until the designs have their own sign-in and checkout (today they send customers to sptmanchester.co.uk for both).
- Tests: `RaSptWebsiteTest` (3), full suite run before release.
- Rollback: switches off; the sites fall back to `spt-sections.json` defaults; the migration `ra_spt_website` is additive.

## Trade website: quick order, orders and invoices, bulk repair booking (18 Dec 2026)

Item 1 of the 18 Dec build list. Extends the existing trade website (apply, approval, price list, basket,
pay-on-account order); nothing there is rebuilt.

- Switch: `RA_TRADE_WEBSITE_BULK_ENABLED` (off by default; also needs `RA_TRADE_WEBSITE_ENABLED` and
  `RA_TRADE_ACCOUNTS_ENABLED`). Off: the four new routes answer 404 and the storefront shows the old trade page.
- Migration `2026_12_18_230000_trade_website_bulk_repairs` (additive): nullable `trade_buyer_id`,
  `batch_reference`, `device_identifier` on `ra_public_repair_requests`. Rollback: `migrate:rollback --step=1`.
- `GET storefront/account/trade/orders`, `GET .../orders/{ref}/invoice` (accepted orders only, printable, noindex),
  `GET|POST .../trade/repairs` (max 50 devices, one batch reference, lands in the shop's Online repair requests
  inbox as pending; staff accept/decline as usual). Approved buyer of this shop only; nothing is charged.
- Storefront `<retail-trade>`: Quick order (SKU or name, quantity per line), Orders and invoices, Book repairs in bulk.
- Tests: `RaTradeWebsiteBulkTest` (7 new plus the 7 batch 2 tests rerun with the switch on): switch off, signed out,
  unapproved, other account, other shop, validation and cap, invoice only after acceptance, status labels.
  Browser check with a stubbed API at 360 px: no page errors, no sideways scroll.

## Website pages for every repair service and product (18 Dec 2026)

Item 2 of the 18 Dec build list. Extends SEO A1 (repair model, product and branch pages, sitemap, schema, overrides),
which already existed and is unchanged while the switch is off.

- Switch: `RA_SEO_SERVICE_PAGES_ENABLED` (off by default). Each shop still switches its SEO pages on itself.
- New: `repairs/{brand}/{model}/{service}`: one page per published repair with price ("from" when branches differ),
  SEO title and description (editable in Website SEO), `Service` + `Offer` + breadcrumb schema, and a Book button that opens
  that model's booking on the website (`/#/repair/product/repair-{id}`, or the shop's own booking path). Listed in the sitemap;
  the model page links each repair to its page.
- Product pages: a Buy now button opens the item on the website (`/#/{buy|accessories}/product/stock-{id}`).
- Website SEO → Page photos: owners and managers add up to 6 photos (JPG/PNG/WebP, 3 MB) per product or repair model.
  Shown on the pages, as `og:image` and as schema `image`. Files in `website-media/{shop}/photo-*`; removing deletes the file.
- Migration `2026_12_18_240000_create_ra_catalogue_photos` (additive). Rollback: `migrate:rollback --step=1`.
- Tests: `RaSeoServicePagesTest` (4 new plus the 7 SEO A1 tests rerun with the switch on): switch off, unpublished and
  other-shop models have no page, booking path override, photo upload/remove, file type, cap, cashier refused, other shop refused.

## Integrations, first group (18 Dec 2026)

Item 3 of the 18 Dec build list. Reconciled the first group against the code: QuickBooks, Xero (and Sage) accounting,
SumUp and Worldpay card readers, Dojo, Royal Mail Click & Drop, Twilio SMS and WhatsApp Business were already built,
each behind its own switch. Added the two that were missing, plus a status list:

- **Stripe Terminal** (`RA_STRIPE_TERMINAL`, off): a new card-terminal provider. The shop's own secret or restricted key
  (stored encrypted) and reader ID; the POS creates a `card_present` PaymentIntent (idempotency key = payment reference),
  sends it to the reader, and counts the payment only when Stripe shows it succeeded for the same amount in GBP. Covers
  decline, wrong amount, a reader-reported failure, cancel, and a refused cancel once the card is being read.
- **PhoneCheck**: the diagnostics import now also reads one-row-per-device CSV exports (IMEI/serial column, test columns
  of Pass/Fail, "Failed"/"Passed" lists). One device per file. A live PhoneCheck API connection is blocked on API access.
- **All integrations** list on the Integrations page (`RA_INTEGRATIONS_DIRECTORY`, off): every agreed integration with its
  real state (Ready / Built, switched off / Coming soon / On hold), so nothing is promised that does not work today.
- No provider is switched on live: that needs each provider's account and the owner's approval per provider.
- Tests: `RaStripeTerminalTest` (4), `RaIntegrationsDirectoryTest` (2), one new diagnostics test.

## Google connections and the Search & visitors panel (18 Dec 2026)

Items 4 and 5 of the 18 Dec build list. Reconciled: OAuth connect with encrypted tokens already existed for Google Ads,
Facebook, Instagram and TikTok (Marketing) and for Google Business Profile (SEO). Added the missing Google Analytics and
Search Console connection and the panel that uses it.

- Switch: `RA_GOOGLE_INSIGHTS` (off). `RA_GOOGLE_INSIGHTS_PROVIDER=fake` (default) shows clearly-labelled sample figures and calls
  nothing; `google` needs a Google OAuth client (`RA_GOOGLE_INSIGHTS_CLIENT_ID/SECRET`, server .env only).
- Website SEO → Search & visitors: owner connects Google (read-only scopes analytics.readonly + webmasters.readonly; state checked;
  tokens encrypted; disconnect deletes them), chooses a GA4 property and a verified Search Console site from what Google lists,
  then sees visitors, visits, pages viewed, Google clicks, impressions, click rate, average position and top searches for
  Today, Yesterday, This week (Monday to today) and Last month (UK dates), and a Countries tab. Managers can view; cashiers cannot.
- Migration `2026_12_18_250000_create_ra_google_insights_connections` (additive). Rollback: `migrate:rollback --step=1`.
- Tests: `RaGoogleInsightsTest` (4): off by default, UK date ranges across the clock change, sample mode, faked live flow
  with forged state refused, unverified sites hidden, tokens encrypted, disconnect.
- Not done here: the Ollama browser layer (Ollama and the VPS are Dot's; recorded as a hand-over note, not built).

### 18 Dec item 6 — SEO and AI search plans in Marketing → Plans

- Data migration `2026_12_18_260000_add_seo_marketing_plans` adds five rows to the existing `ra_marketing_plans` table
  (skips any key that exists): SEO Basic £10, SEO Plus £20 (owner's prices), and AEO, GEO and AI Overviews under "AI search"
  with no price ("Price to be confirmed", cannot be chosen until Super Admin sets one).
- Uses the existing plans page and Super Admin → Marketing plans editor; choosing a plan only records a request, nothing is
  charged (Keep it free stays on). Visible only where `RA_MARKETING_PLANS_ENABLED` is on.
- Rollback: `migrate:rollback --step=1` removes the five rows unless a shop has already requested one.
- Tests: `RaMarketingPlansTest` (6, one new; priced-plan count 15 → 17). Full suite 2599 passed.

### 18 Dec item 8 — Invite buttons, referral credit, wallet on Stripe Connect

- Switches (both off): `RA_INVITE_BUTTONS` (header Invite button with hover message, always-visible left-menu message,
  See more page `/pos/invite`), `RA_WALLET_ENABLED` (wallet `/pos/wallet`, Stripe Connect sign-up, trade order payment
  step). `RA_WALLET_PROVIDER=fake` (default) is sample-only and refused on production; `stripe` uses the platform Stripe
  keys from Platform billing with Connect (Express accounts, destination charges, commission as application fee).
- Traders: "Invite shops for free", explained and linked to the existing Invited shops page. Retailers: "Invite shops and
  get credit": personal link `/register?ref=CODE`; credit added once the referred shop has been approved for a month and
  Super Admin has set an amount (Super Admin → Invites & wallet; empty = "to be confirmed", nothing credited).
  Self-referral, unknown codes and trader codes never count; settling is idempotent (daily `ra:wallet-referrals`).
- Trade payment: buyer owner/manager pays an accepted order by card; the trader must have connected Stripe. Commission
  is the new Platform billing fee type "Trade payment commission" (per shop or global), else 1%. Stripe confirms payment
  before it is recorded; trader wallet shows earnings, commission, net. One payment per order.
- Subscriptions: `RaWallet::splitSubscription` takes wallet credit first, then card, idempotent per source, with a
  per-shop switch. **Not yet wired into subscription charging** (charging is off; Keep it free stays on).
- Not built (owner decisions): credit amount, when payouts start, monthly commission billing for traders who won't
  connect Stripe, and using trade earnings (held in the trader's own Stripe account) for subscriptions.
- Migration `2026_12_18_270000_create_ra_wallet` (additive). Rollback: `migrate:rollback --step=1`.
- Tests: `RaWalletTest` (8). Full suite 2607 passed.

### 18 Dec item 9 — Manage Features as a catalogue (filters, switches, cards, integrations)

- Switch: `RA_FEATURES_CATALOGUE` (off by default). Adds status filters (All, On, Off, Paused, Outside your plan,
  Integrations) and a group filter that combine with the existing search; features laid out as cards; the Turn on/off
  button becomes an on/off switch (same form and rules); a Settings link on each card whose feature is on and has a
  settings page (`RaShopFeatures::SETTINGS`); an Integrations section built from `RaIntegrationsDirectory` with each
  service's real state and a Settings link where it works today.
- eBay: **blocked** (marketplaces on discussion hold) — shown as "On hold", no connector built or switched on.
- Filters only show and hide cards; they never change a setting. Owner only, as before.
- Tests: `RaPosFeaturesNavigationTest` (11, one new). Browser check at 360px: filters, group select, search,
  no-match message, no horizontal scroll, no page errors. Full suite 2608 passed.
- Rollback: switch off `RA_FEATURES_CATALOGUE` (no migration).

### 18 Dec item 10 — "Add a card" step for shops that signed up free

- Switch: `RA_ADD_CARD_STEP` (off). On Plan and billing, an owner whose plan was created while Keep it free was on
  (gateway `free`, no card, not cancelled) sees "Add a card". Stripe Checkout in **setup** mode (no line items, nothing
  charged) with a Stripe customer created once per shop (idempotency key). On return the session is re-read from
  Stripe and must belong to this shop; the plan moves to `stripe_test`/`stripe_live` with the saved card. Keep it free
  still blocks every collection while it is on. Paid-offline and cancelled plans get no card step; managers cannot.
- Super Admin → Keep it free lists free signups still without a card (when the switch is on).
- Tests: `RaAddCardStepTest` (3). Full suite 2611 passed. Rollback: switch off (no migration).

### 18 Dec — Customer email designs (120 designs: 30 emails × 4 looks)

- Source: `pos/resources/email-templates-design/` (from branch `claude/email-template-designs`, 8f200c6), kept as
  designed; copied unchanged to `resources/views/emails/designs/{design}/{key}.blade.php`.
- Switches: `RA_EMAIL_DESIGNS` (picker in Settings → Customer emails) and `RA_EMAIL_DESIGNS_SENDING` (real emails use
  the picked design). Both off by default. Migration `2026_12_18_280000_create_ra_shop_email_designs` (additive: per-shop
  per-email design/colour/on-off, and Super Admin design blocks).
- Owner only: pick a design and colour (shop brand colour, 8 swatches or custom), live preview at desktop/mobile width,
  "Send me a test" goes only to the signed-in owner's own address with sample data, reset one or all. Managers are
  refused; another shop's settings are untouched. Super Admin can switch a design off (Classic cannot be); emails
  then fall back to Classic. Marketing emails default off and always carry unsubscribe.
- Layout checks (automated): all 120 compile with sample data, show the shop name and colour, leave no template tags;
  long names/addresses and any colour (light colours get dark text); logos scaled into the 200×52 box.
- Real sending (when `RA_EMAIL_DESIGNS_SENDING` is on): repair status emails map pending → checked in, waiting approval
  → quote ready, waiting parts → parts delayed, in progress → in progress, ready → ready for collection, completed /
  collected → completed. An email the shop turned off is cancelled, not sent. Unmapped statuses keep the plain email.
- Tests: `RaEmailDesignsTest` (6), `RaCustomerNotifyPrefsTest::test_status_email_uses_the_shops_design_only_when_design_sending_is_on`.
- Not yet verified: rendering in real Gmail/Outlook inboxes (needs a test send to an owner's own inbox).
- Rollback: switches off; the tables are additive and unused when off.

### 18 Dec — Integrations batch A: WooCommerce web orders, Shopify, eBay, Amazon (all off)

- **WooCommerce web orders in** (`RA_WOOCOMMERCE_ORDERS`, needs `RA_WOOCOMMERCE`). Owner ticks "Bring paid web orders into
  the POS"; only orders placed after that come in (status `processing`, read-only pull, no back-fill, no duplicates).
  Orders wait in the WooCommerce page: Accept takes each line out of POS stock by SKU (once; lines without a matching SKU
  are refused), Leave out touches nothing, Mark completed sets the order completed in the shop's own store (WooCommerce
  then sends its usual email) with a private tracking note (`customer_note: false`). Owner only. Migration
  `2026_12_18_290000_add_woocommerce_orders_in` (additive columns).
- **Shopify / eBay / Amazon** connectors in the existing marketplace framework. Marketplace hold stays: each has its own
  switch (`RA_MARKETPLACE_SHOPIFY`, `RA_MARKETPLACE_EBAY`, `RA_MARKETPLACE_AMAZON`), all off, **not** in SWITCH_ALLOW.
  Back Market unchanged.
  - Shopify: shop's own custom-app Admin API token + myshopify address; GraphQL; stock by SKU, prices only if chosen;
    paid unfulfilled orders; fulfil with tracking and `notifyCustomer: false`.
  - eBay: sign-in through eBay's consent page (state checked once, 15 min); refresh token stored encrypted; inventory
    by SKU; orders carry the buyer's eBay username only; shipping fulfilment with tracking. Needs Repair Access eBay
    developer keys (`EBAY_CLIENT_ID`, `EBAY_CLIENT_SECRET`, `EBAY_RUNAME`; sandbox by default).
  - Amazon: Seller Central authorisation (SP-API app, LWA); stock (and optional price) on the seller's own listings;
    merchant-fulfilled orders **without buyer names or addresses** (no restricted-data token ever requested);
    shipment confirmation. Needs `AMAZON_SPAPI_APP_ID`, `AMAZON_LWA_CLIENT_ID`, `AMAZON_LWA_CLIENT_SECRET`.
  - New listings are created on the marketplace itself and link by SKU; marketplace messages are not read.
- Tests: `RaMarketplaceConnectorsTest` (4: off by default, Shopify, eBay state/replay, Amazon no buyer data, tenant),
  `RaConnectionsTest::test_paid_web_orders_come_in_only_when_switched_on_and_accepting_takes_pos_stock`.
- Rollback: switches off; the migration only adds nullable/default columns.

### 18 Dec — Integrations batch B: Square Terminal, PayPal, Mailchimp (all off)

- **Square Terminal** (`RA_SQUARE_TERMINAL`): new provider in Settings → Card terminals, using the shop's own Square
  access token (encrypted). Terminal API checkout with an idempotency key; a payment counts only when Square's own
  payment is COMPLETED for the exact amount in GBP. Cancel at the till cancels the checkout, or settles from Square if
  the card is already being read. Test connection lists paired Terminals. Tests: `RaSquareTerminalTest` (3).
- **PayPal** (`RA_PAYPAL`): owner saves their own PayPal REST app (client ID + secret, checked with PayPal before
  saving, secret encrypted) and ticks "Offer PayPal". Repair payment links then show "Pay with PayPal" next to card.
  Orders v2 with the link id as custom_id; captured once after approval (request id); paid only when the capture is
  COMPLETED for the link's amount in GBP, otherwise the existing amount-mismatch review applies. Test:
  `RaCustomerCommsTest::test_paypal_is_offered_only_when_switched_on_and_counts_only_a_completed_capture_for_the_right_amount`.
- **Mailchimp** (`RA_MAILCHIMP`): owner saves their own API key (encrypted, checked) and Audience ID. Only newsletter
  subscribers (recorded consent) are sent, with `status_if_new` so nobody is ever re-subscribed; unsubscribes in
  Mailchimp are pulled back first and unsubscribes here are sent there. Scheduled every 15 minutes (no-op while off).
  Tests: `RaMailchimpTest` (2).
- Migration `2026_12_18_300000_create_ra_paypal_and_mailchimp` (two new tables, two nullable columns).
- Rollback: switches off.

### 18 Dec — Integrations batch C: two-way calendar, Microsoft 365 calendar, ShipStation (all off)

- **Two-way calendar** (`RA_CALENDAR_TWO_WAY`): per branch, "Read busy times back" makes the website booking slots
  skip times that are busy in the connected calendar (free/transparent events ignored). A booking moved in the calendar
  is flagged on the Calendars page for staff; the POS booking itself is never changed. Tests in `RaGoogleCalendarTest`.
- **Microsoft 365 calendar** (`RA_MICROSOFT_CALENDAR`): same booking sync through Microsoft Graph, one provider per
  branch. Needs a Microsoft Entra app registration (client id/secret in the server .env). Test in `RaGoogleCalendarTest`.
- **ShipStation** (`RA_SHIPSTATION`): read-only tracking import. Owner saves their own API key + secret (checked with a
  read call, encrypted). Shipments are matched to open web orders of the same shop by order number; accepted orders are
  marked shipped, unaccepted ones only get the tracking number (no stock change). Ambiguous or unknown numbers are left
  alone. Never writes to ShipStation. Every 30 minutes (no-op while off). Tests: `RaShipStationTest` (2).
  Veeqo not built (ShipStation chosen; one of the two was asked for).
- **CheckMEND**: blocked. Needs CheckMEND API documents and a partner account; the docs host was not reachable from the
  build environment, so no provider was guessed. The existing IMEI check framework (fake provider) is unchanged.
- **UK parts supplier price lists**: already built (supplier catalogue CSV import with preview/apply). Live supplier
  feeds need each supplier's own API access; none added.
- Migrations `2026_12_18_310000_add_calendar_two_way_and_microsoft`, `2026_12_18_320000_create_ra_shipstation_connections`
  (additive).
- Rollback: switches off.

### 18 Dec — Integrations batch D: Klarna, Clearpay, Klaviyo, Trustpilot (all off)

Taswar asked (relayed 18 Dec) for every listed integration to be built with room for each shop's own keys or account,
and tested on each provider's test service. No provider test accounts exist yet, so these are tested against pretend
services shaped like each provider's published API; a real sandbox run needs the shop's (or Taswar's) test keys.

- **Klarna** (`RA_KLARNA`): owner saves the shop's Klarna API username + password (checked, encrypted), with a
  test-account tick (Playground). Repair payment links show "Pay later with Klarna": Klarna Payments session on
  Klarna's Hosted Payment Page with `place_order_mode=CAPTURE_ORDER`. Paid only when Klarna's order carries this
  link's reference and is CAPTURED for the full amount in GBP.
- **Clearpay** (`RA_CLEARPAY`): merchant ID + secret key (checked, encrypted), test tick. "Pay in 4 with Clearpay"
  (API v2 checkout; needs the customer's email). Captured once: retries look the payment up by token first.
  Test for both: `RaCustomerCommsTest::test_klarna_and_clearpay_are_offered_only_when_switched_on_and_count_only_a_capture_for_the_right_amount`.
- **Klaviyo** (`RA_KLAVIYO`): shop's private key + list ID. Pulls Klaviyo unsubscribes first, then sends consented
  subscribers with their consent time in bulk jobs; unsubscribes are sent too. Nobody is re-subscribed. Every 15
  minutes (no-op while off). Test: `RaKlaviyoTest`.
- **Trustpilot** (`RA_TRUSTPILOT`, needs `RA_REVIEW_REQUESTS`): the shop's own Automatic Feedback Service address
  (must end in @invite.trustpilot.com) is copied (BCC) on email review requests, with the repair reference. Uses
  only the existing review-request rules (consent, opt-out, collected repairs). Test in `RaRepairAftercareTest`.
- Migrations `2026_12_18_330000_create_ra_pay_later_settings`, `2026_12_18_340000_create_ra_klaviyo_connections`,
  `2026_12_18_350000_add_trustpilot_to_review_settings` (additive).
- Rollback: switches off.

### 18 Dec — Integrations batch E: Aircall caller look-up, Parcel2Go price comparison (all off)

- **Aircall** (`RA_AIRCALL`): owner saves the shop's Aircall API ID + token (checked with `/v1/ping`, encrypted) and
  optional webhook token. The page shows a secret per-shop webhook address (`/api/v1/aircall/{48 chars}`) for the
  `call.created` event. For an inbound call from a number matching exactly one customer of that shop, an Insight
  Card (name, up to 3 open repairs) is added to the call. Unknown or ambiguous numbers, other shops' customers,
  outbound calls and other events send nothing. Test: `RaAircallTest`.
- **Parcel2Go** (`RA_PARCEL2GO`): owner saves the shop's API client (checked by getting a token, encrypted), sandbox
  tick. Owners and managers compare courier prices (cheapest first). Quotes only: booking a label spends money and
  is not offered. Test: `RaParcel2GoTest`.
- Not built, still "Coming soon", with the reason:
  - DPD direct: DPD UK's API documents are only given to account holders. ShipStation (built) already covers DPD.
  - RingCentral and Microsoft Teams Phone: each needs an app registered with the provider (RingCentral app review;
    Microsoft Graph calling permissions with admin consent).
  - Deputy: needs a Deputy developer account to check the API before building. BrightHR: no public API found.
  - Mobile Sentrix and Injured Gadgets: supplier APIs need partner access. Their price lists can already be
    imported as CSV in the supplier catalogue.
- Migrations `2026_12_18_360000_create_ra_aircall_connections`, `2026_12_18_370000_create_ra_parcel2go_settings`.
- Rollback: switches off.

### 18 Dec — Integrations shops connect themselves: switched on (Taswar, relayed 18 Dec)

Taswar: every feature that works without him signing up for an account, where the shop uses its own keys or
account, shows in the POS (Manage features / Integrations) for the shop to pick and connect; anything that needs his
account stays hidden. Change: shops now see built-but-off integrations as "Coming soon" (directory keeps `built`
internally). Switched on live: RA_WOOCOMMERCE, RA_WOOCOMMERCE_ORDERS, RA_MAILCHIMP, RA_KLAVIYO, RA_SHIPSTATION,
RA_AIRCALL, RA_PARCEL2GO, RA_SQUARE_TERMINAL, RA_STRIPE_TERMINAL, RA_PAYPAL, RA_KLARNA, RA_CLEARPAY.
Kept off: Xero, QuickBooks, Sage, Microsoft 365 calendar (need platform developer apps); eBay, Amazon (developer
accounts); Shopify and Back Market (marketplace discussion hold); Trustpilot (needs review requests, which email
customers). Rollback: switches off (`switchesundo`).

## 18 Dec — "Switch on all features that could be available for customers" (Taswar, voice call)

- Code: Shopify entry in the integrations directory follows `RA_MARKETPLACE_SHOPIFY` (Taswar's yes for Shopify; eBay and
  Amazon stay on hold) and links to `/pos/marketplaces/shopify`, where a shop enters its own custom-app token.
- Release allowlist gains the shop-facing switches that need no platform account: Shopify, business listings,
  customer services single entry, delivery methods hub, giveaways, help guides, notification panel, reference prices,
  refurbishment, passcodes, repair photos, waivers, review requests, shop API keys, stocktake, supplier catalogue,
  switch-from-another-POS import, price grid for every shop, booking copy emails (shop staff only), newsletter sending.
- Review requests and newsletter sending stay off per shop until that shop turns them on; nothing is sent by the platform.
- Kept off: repair pay links (live charging, needs a specific yes), SMS (needs a platform SMS account), invites and wallet
  (credit amount and Stripe Connect), add-card step, Microsoft calendar, Google Ads API / Business Profile / insights /
  social posting (platform accounts), AI replies, hosting/eNom/DNS/mailbox creation, eBay, Amazon, shop verification.
- Tests: `RaIntegrationsDirectoryTest` (+1). Rollback: `run.sh switchesundo`, or set the switches false.

## 19 Dec — Browser assist: Chrome extension with customer consent (Taswar)

- Rule from Taswar: the customer allows **view** and **control** separately; without permission neither starts.
- Server: `RaBrowserAssist` service, `RaBrowserAssistController` (shops `/pos/browser-assist`, Super Admin
  `/admin/browser-assist`), `RaBrowserAssistApiController` (extension and Repair Agent under `api/v1/browser-assist`).
  Migration `2026_12_19_100000_create_ra_browser_assist` (additive). Switch `RA_BROWSER_ASSIST`, off by default.
- Super Admin settings: shops may start sessions (off), Repair Agent may run sessions (off), and the
  **internal Ollama browser** settings (address, allowed sites, longest session), which cannot be switched on until
  `RA_OLLAMA_INTERNAL_BROWSER` is set for the 128 GB GPU server. Hidden from shops.
- Extension: `browser-extension/` (Manifest V3). One-time 8-character code (10 minutes, single use), device token,
  separate see/control ticks, red banner with "Stop sharing" on the tab, End session, action log. Pages with password,
  card or one-time-code fields are never sent as pictures; those fields are never read or typed into. Permissions are
  checked when an action is queued, when it is delivered, and again in the extension. Screen pictures stay in the cache
  for 30 seconds and are never written to the database.
- Tests: `RaBrowserAssistTest` (6). End-to-end in Chromium with the unpacked extension against a local POS: nothing
  shared after pairing; view only → picture and page reading, typing refused; control → typed and clicked on a test
  page; sign-in page → no picture, password typing refused; banner "Stop sharing" → both permissions off; End → ended.
- Not done here: publishing to the Chrome Web Store (owner's developer account and Google review); the Repair Agent's
  own decision logic (Dot's Ollama side; it uses the AI endpoints with `RA_BROWSER_ASSIST_AI_TOKEN`).
- Rollback: set `RA_BROWSER_ASSIST=false` (every route 404s); the migration's `down()` drops the four tables.

- 19 Dec follow-up: Taswar said yes to shops. `RA_BROWSER_ASSIST_SHOPS` sets the default until Super Admin saves its own choice (test +1, suite 2650). Switched on live.

## 19 Dec — Commercial settings (Taswar: every figure editable from Super Admin)

- Reconciled the 19 Dec call decisions with the code. Most are not built yet. Existing pieces: customer marketplace
  (one seller listing per shop), wallet on Stripe Connect (money never held by Repair Access), platform billing fee rules,
  marketing plan prices, trader invites and invited-shop pricing. Hard-coded figures found: website £850 (config, pricing
  page, theme catalogue messages), invite price presets, POS monthly price (env).
- New: `RaCommercialSettings` + Super Admin → Commercial settings (`/admin/commercial-settings`). Seeded with the agreed
  figures: marketplace commission 5%, no commission on deposits, website £850 with upfront / 2 / 3 instalment perks, 30 days
  notice, 1% on retail-to-trade jobs, trader share 75%, minimum £15 per invited shop per month, 30 days notice before a
  trader charges a free shop, sign-up perks on. Undecided (blank): pickup deposit, voucher amounts, repair commission,
  annual discount, white-label fee. Every change is logged with old and new values.
- Wired now: the website price (theme store checkout line, theme pages, pricing page, grant message).
- Migration `2026_12_19_110000_create_ra_commercial_settings` (additive). Tests: `RaCommercialSettingsTest` (4).
- Rollback: drop the two tables; the code falls back to the same defaults.

## 19 Dec — Super Admin research tools (official APIs only, no scraping)

- Taswar: no scraper of any kind; official Meta and TikTok tools; each admin connects their own account.
- `/admin/research` (`RaResearch`, `RaResearchController`), switch `RA_RESEARCH_TOOLS`, off by default.
  Meta Ad Library (active ads by words and country), Instagram hashtag top posts, Instagram business discovery
  (public business/creator accounts), TikTok Commercial Content API (last 30 days; needs TikTok research approval),
  links to TikTok Creative Center, the Meta Ad Library site and the existing reference-price research.
- Meta app ID/secret and TikTok client key/secret entered in Super Admin, stored encrypted. Each admin signs in with
  their own Facebook account (state-checked OAuth, long-lived token stored encrypted per admin). Results are not stored;
  only search terms and counts are logged per admin.
- Migration `2026_12_19_120000_create_ra_research_tools`. Tests: `RaResearchTest` (4).
- Rollback: `RA_RESEARCH_TOOLS=false`; `down()` drops the three tables.

- 19 Dec follow-up (Taswar): 5% commission confirmed; 2% of each sale funds a voucher pool (he keeps 3%). Defaults Claude chose at his request, all editable: first purchase 2% off; refer a friend £3 store credit each once the friend's first order of £100+ completes; returning customers 1% back as store credit; new vouchers pause when the pool is under £20; the pool can never exceed the commission. Tests +1.

### Research tools for shops (19 Dec, Taswar: "yes build it for shops with their own accounts")
- Shops' owners and managers get `/pos/research` (listed under Integrations → Marketing and reviews as "Meta and TikTok research"); staff and support sessions cannot open it. Owners save the shop's own Meta/TikTok app keys and connect the shop's own Facebook account; managers search with it.
- No fallback to the platform's keys or Super Admin's connection; each shop sees only its own keys, connection and search log. The page shows the shop's Facebook redirect URI to register in its own Meta app.
- Migration `2026_12_19_130000_add_shop_scope_to_ra_research` (additive): nullable `ra_shop_id` on apps, connections and log; app keys unique per shop instead of per provider.
- Same switch as before (RA_RESEARCH_TOOLS, already on). Tests: RaResearchTest 6 (tenant isolation, roles, no fallback, directory). Full suite 2660 passed.
- Rollback: redeploy the previous release; the migration's down() restores the old unique index (delete any shop app rows first).

### Google Drive and Sheets connector (19 Dec, Taswar on the voice call) — built, switched off
- Integrations → Automation → "Google Drive and Sheets" (`/pos/google-drive`). Switch RA_GOOGLE_DRIVE (off; added to SWITCH_ALLOW). Needs a Google OAuth client owned by Repair Access with the Drive and Sheets APIs on (GOOGLE_DRIVE_CLIENT_ID/SECRET, or the Calendar client); until then the page says sign-in is not set up and the directory shows Coming soon.
- Owner connects the shop's own Google account (scope drive.file only: the POS sees only files it created). The POS makes a folder named by the owner with Prices, Products, Stock and Reports sheets.
- Every 5 minutes (scheduler entry, only while switched on; no cron change) and on "Sync now", edited sheets are read:
  - repair and product prices are applied after checks. Not a number → rejected. £0, above £5,000, or a change of more than 3× → held for owner/manager approval;
  - "Ask for quote" yes/no is applied;
  - stock quantities are always held for approval, then applied through RaStockCount::adjust (movement + audit, reservation guard);
  - new rows, other shops' refs and name edits are not applied;
  - the result is written to each sheet's status column, and every change is logged in ra_google_drive_changes;
  - an approval is refused as stale if the POS value changed after the sheet edit.
- Reports sheet: daily sales count/total and repairs booked for 30 days, refreshed hourly.
- Migration `2026_12_19_140000_create_ra_google_drive` (new tables only). Tests: RaGoogleDriveTest 6 (roles, connect, checks, approvals/stale, tenant isolation, scheduled sync). Full suite 2666 passed.
- Rollback: leave RA_GOOGLE_DRIVE off, or redeploy the previous release; drop the two new tables to remove.

### Google Drive folder plan + ImageKit photo storage (19 Dec, Taswar on the voice call) — built, switched off
- Folder plan: "Repair Access POS" → Reports, Repair Prices ("Repair prices" sheet), Stock ("Stock list" sheet), Stock Images.
- Repair prices and stock: edits apply after checks (bad values rejected; £0 / above £5,000 / more than 3× price changes and big stock jumps held). New rows go in: a repair for a model already in the catalogue; a stock row for a named branch, with a new SKU creating the item. Refs are written back into column A.
- Any deleted row is flagged for approval in the POS; nothing is removed until approved. Approving a stock delete sets the count to 0 (stock movement) and hides the item once no branch has any. If over 20 rows and more than half the sheet are missing, nothing is flagged and one notice is logged. Dismissed deletes are not re-flagged until the next rewrite.
- Reports: Sales, Repairs, Stock value, Staff commissions for the current month, refreshed hourly. Each finished month is copied into a "YYYY-MM" subfolder. Sheets are protected with a warning; Google always lets the file owner edit, and the POS replaces any edit at the next refresh.
- Stock photos: drive.file cannot see files the shop drops into Drive, so the shop picks them in Google's file picker (needs GOOGLE_PICKER_API_KEY and GOOGLE_CLOUD_PROJECT_NUMBER). Photos are matched by SKU or barcode (12345.jpg, 12345-2.jpg), each imported once. Phone "Take photo" sits on each product (Products → Photos).
- Image storage: one Repair Access ImageKit account, keys entered in Super Admin → Image storage (private key encrypted). A folder per shop, usage per shop shown to Super Admin. Switch RA_IMAGE_STORAGE (off; in SWITCH_ALLOW). Add-on price `image_storage_addon_pence` (£2) is in Commercial settings. RA_IMAGE_STORAGE_ADDON is off and not wired to billing: it needs Taswar's yes before any charge.
- Migration `2026_12_19_150000_ra_google_drive_folders_and_images` (additive). Tests: RaGoogleDriveTest 9. Full suite 2669 passed.
- Rollback: switches off, or redeploy the previous release.

### Reports kept in the Repair Access Google account, view only (19 Dec, Taswar: "Alright, let's do that") — switched off
- Super Admin → Google Drive reports (`/admin/google-drive`) connects the Repair Access company Google account. It is stored as connection "shop 0" and gets a "Repair Access shop reports" folder.
- On a shop's sync, the POS creates "<shop> reports (shop N)" with Sales, Repairs, Stock value and Staff commissions in that account. It is shared with the shop's Google account as **reader** (no email sent), so Google enforces view only, and a "Reports" shortcut is added in the shop's folder. Monthly subfolders are kept in the same place.
- The shop's own Drive now holds only Repair Prices, Stock and Stock Images. The warning-protection approach is removed.
- Disconnecting a shop removes the reader permission; the sheets stay in the Repair Access account. No reports are made until both accounts are connected. The scheduled sync skips the platform row.
- Tests: RaGoogleDriveTest 9 (platform connect, view-only share, shortcut, unshare on disconnect, monthly subfolder). Full suite 2669 passed. No new migration.

### Trade credit — sell on account (19 Dec, owner: "yes and go live after testing") — built
- Platform switch RA_TRADE_CREDIT (in SWITCH_ALLOW) plus a per-shop Manage features switch "Trade credit" (Sales & Stock, off by default, needs checkout and customers).
- Credit accounts (`/pos/credit-accounts`): owner/manager open an account for a customer with 7/14/30/60-day terms, an optional credit limit and "stop new sales while overdue"; they can pause it. Cashiers can view, sell on account and record payments.
- Till: new payment method "On account (trade credit)". It is stored as a split-payment sale with the whole total as balance due, so the existing payment account stays the record of what is owed, paid, credited and refunded. Refused without a customer, without an open account, over the limit, or while overdue (when set). Each sale gets a credit invoice with its due date.
- Account page: invoices with due date, paid, returns and owed; ageing (current, 1–30, 31–60, 60+ days late); "Record a payment received" spreads one amount over the oldest invoices first, one payment event per invoice; a retried form records once. Needs RA_FINANCIAL_ACTIONS_ENABLED (on live).
- Printable statement with running balance and ageing.
- Overdue reminder emails: command `ra:trade-credit-reminders` (with `--dry-run`), scheduled only when RA_TRADE_CREDIT_EMAILS is on. That switch stays **off** (customer email needs owner approval) and is not in SWITCH_ALLOW.
- Customer merge moves credit invoices, payments and the account (the kept customer's terms win); erasure is blocked while money is owed on account.
- Not covered: the Staff Android app (no on-account option there yet).
- Migration `2026_12_19_160000_create_ra_trade_credit` (3 new tables + feature entitlement). Tests: RaTradeCreditTest 9 (switch off, terms/due date, no account, limit, overdue block, oldest-first part payment + retry, statement, roles, tenant isolation, reminders off). Full suite 2678 passed.
- Rollback: RA_TRADE_CREDIT off (or the shop switch off) hides the option and pages; balances stay on each sale's payment account. Redeploy the previous release to remove the code; drop the three tables to remove data.

### One-go list 1: Super Admin accounts, resell and who connects what (19 Dec call, Taswar: "send that to the other chat for building") — built
- Super Admin → Accounts and resell (`/admin/platform-accounts`, RA_PLATFORM_ACCOUNTS):
  - Priority slots in Taswar's order: Windows code-signing, Meta/WhatsApp/Tech Provider, OpenAI, Anthropic, Google Play, Apple (iOS + Mac), ImageKit (links to its own page) and the Google sign-in app.
  - Other slots: Twilio, email sending, Higgsfield, banner AI, IMEI checks, address lookup, courier labels.
  - Secret fields are encrypted, never shown again and never in the audit log; a blank secret keeps the saved one; "Remove keys" deletes a slot.
- Resell to shops: price per unit and a monthly cap per shop for SMS, WhatsApp, Claude, ChatGPT, promo videos, banners and image storage. A service appears to shops only when it is offered and its account keys are saved. Promo videos cannot be offered until "written OK to resell" is ticked (Higgsfield).
- Shop page "Repair Access services" (`/pos/services`, RA_RESELL, off): the owner switches a service on and may set a lower monthly limit. `RaResell::consume()` counts use per month, warns once at 80% and pauses at the cap. **No usage is charged**: billing for resold services needs Taswar's yes.
- Who connects what: the default rule (the shop connects accounts holding its own money, listings, customers or brand; pure services run through Repair Access). Super Admin can move any integration between the groups. The POS integrations lists show "Runs through Repair Access".
- Migration `2026_12_19_170000_create_ra_platform_accounts` (5 new tables). Tests: RaPlatformAccountsTest 7. Full suite 2685 passed.
- Rollback: switches off, or redeploy the previous release.

### One-go list 2: Direct Debit, Direct Debit perks and the 1% trade commission (19 Dec call) — built, all switched off
- Switches (all in SWITCH_ALLOW, all **off**): RA_DIRECT_DEBIT (mandate pages and sign-up choice), RA_DD_COLLECTIONS (takes real money: needs Taswar's yes, and also platform charging on and "Keep it free" off), RA_DD_PERKS, RA_TRADE_COMMISSION.
- Mandate: the owner starts it from Billing → How you pay (`/pos/billing/how-you-pay`). Stripe Checkout runs in setup mode with Bacs Direct Debit only, so bank details and the Direct Debit Guarantee are on Stripe's page. The mandate is confirmed from the finished session (return link or `checkout.session.completed`) and activated by `mandate.updated`. There is no micro-deposit step: a mandate is flagged "needs check" if its first collection fails.
- Sign-up: with RA_DIRECT_DEBIT on, the payment step pre-selects "Direct Debit (recommended)" and puts "Card only" under "Other options". The choice is saved as the new shop's billing preference, and the card is kept as backup either way.
- Collections (`ra:direct-debit-run`, scheduled daily only while RA_DD_COLLECTIONS is on):
  - It collects open statements from Direct Debit shops. Each statement is collected only once (unique per kind, ref and method).
  - Card payment of a statement is refused while its debit is running.
  - A failed debit is retried once on the card saved on the plan.
  - A wrong amount never marks a statement paid.
- Trade commission:
  - 1% (Commercial settings `trade_commission_bps`) accrues when a trader accepts a trade order. It is waived where the order was paid through the Repair Access wallet, since commission was already taken there.
  - It is collected by Direct Debit at £200 (`trade_commission_collect_at_pence`) or after month end.
  - If both the debit and the card backup fail, the commission goes back into the wallet.
  - New orders to the trader pause (the buyer sees "not taking trade orders") when commission is unpaid more than `trade_commission_pause_days` after month end, or when the trader has no active mandate while "Commission needs Direct Debit" is ticked. The card-only choice is still open, so this is a setting.
- Perks (`RaDirectDebit::perk`):
  - verified badge and top spot for nearby repairs: the `verified` and `featured` flags on marketplace seller cards, with featured sellers listed first;
  - free first premium design in the Theme Store quote.
  - Each perk needs RA_DD_PERKS, its Commercial settings tick and (while "Perks need Direct Debit" is ticked) an active mandate.
  - The Direct Debit discount and extra trial days exist as settings only. Nothing applies them until Taswar decides.
- Super Admin → Direct Debit (`/admin/direct-debit`): mandates (with "needs check"), collections and commission owed per trader.
- Migration `2026_12_19_180000_create_ra_direct_debit` adds 4 tables, including `ra_trade_order_commissions` (the existing `ra_trade_commissions` is the older trade-jobs ledger and is untouched), plus a nullable `billing_method` column on sign-ups. Tests: RaDirectDebitTest 6 (63 assertions), using a fake Stripe client. Full suite 2691 passed.
- Rollback: switches off hide everything and stop collections. To remove the code, redeploy the previous release.

### One-go list 3: trade credit extras (19 Dec call) — built, behind the existing trade credit switches
- Aged debt (`/pos/credit-accounts/reports/aged-debt`, owners and managers only): each customer's balance split into not yet due, 1–30, 31–60, 61–90 and over 90 days late, with totals and a CSV download.
- Sales ledger (`/pos/credit-accounts/reports/ledger?from=&to=`, owners and managers only): every invoice, return credit and payment on account in the period. It also shows the **trade debtors (balance sheet) figure**: owed at the start + sold on account − return credits − payments received = owed at the end. CSV download available. CSV cells starting with a formula character are made safe.
- Staff phone app: `GET /api/v1/staff/credit-accounts?q=` is a read-only lookup of owed, overdue and credit left, and shows whether the customer can buy on account now. It returns 404 unless the shop uses trade credit. The staff app has no checkout yet, so a sale on account itself still goes through the POS checkout.
- **Not built in this batch (needs a decision or money):**
  - SMS reminders. The SMS outbox is tied to repairs and charges the shop's SMS credits, so these will use the batch 4 per-shop messaging and cap.
  - Pay-now links in reminders. They take real money, so they need Taswar's yes.
  - Xero/QuickBooks posting of on-account invoices and receipts. This needs the debtors account mapping chosen per shop and a live accounting connection.
  - Email reminders already exist (`ra:trade-credit-reminders`) and stay off (RA_TRADE_CREDIT_EMAILS).
- Tests: RaTradeCreditTest +1 (10 total), RaMobileStaffApiTest +1. Full suite 2693 passed.
- Rollback: the RA_TRADE_CREDIT or shop switch off hides everything. No migration in this batch.

### One-go list 4: WhatsApp from each shop's own number (19 Dec call) — built, switched off
- Switch RA_WHATSAPP_SHOP_NUMBERS (in SWITCH_ALLOW, **off**). Sending also needs the existing RA_WHATSAPP and text messages on. Without real Meta keys, the provider stays "fake" and nothing is sent.
- Connect (owner only, POS → WhatsApp): Meta's embedded sign-up runs on Repair Access's Tech Provider app. The app ID and configuration ID come from Super Admin → Accounts and resell → Meta. The one-time code is swapped for the shop's token, which is stored encrypted. The app then subscribes to the shop's WhatsApp Business account so replies arrive. A number already connected to another shop is refused. Disconnecting goes back to Repair Access's shared number.
- Monthly limit: every message from the shop's own number (repair updates and inbox replies) counts against the resold "WhatsApp messages" service (`RaResell::consume`). A warning is recorded once at 80% and the inbox shows a banner. At the limit, sending pauses with "This month's WhatsApp limit is reached" until next month or a higher limit. A shop must have the WhatsApp service switched on to send from its own number.
- Inbox (owner, manager, cashier): customer messages are filed by the receiving number. Replies to the shared number go to the shop that last messaged that customer. Messages are matched to the customer by phone, Meta's retries are stored once, and items show as unread until opened. Staff can reply only within Meta's 24-hour window. Outside the window the screen says to call or text instead.
- STOP handling is unchanged: opt-out on every channel.
- Migration `2026_12_19_190000_create_ra_whatsapp_shop_numbers` (2 tables; messages added to the customer merge list). Tests: RaWhatsAppShopNumbersTest 4, with a fake Meta. Full suite 2697 passed.
- Rollback: switch off. To remove the code, redeploy the previous release.

### One-go list 5: admin phone app (19 Dec call) — built, switched off, mobile code only (no store submission)
- **Sell on the phone, offline-capable** (staff app Sell tab; owner, manager, cashier): cash sales only. With no signal, the sale is queued on the phone (AsyncStorage) with its own id. When the phone is back online, the queue is sent to `POST /api/v1/staff/sales`, which runs the normal POS checkout using that id as the checkout token, so a resend never makes a second sale. The server refuses sales older than 72 hours (`offline_max_age_hours`) or dated in the future, and refuses them if stock has run out in the meantime. Those stay on the phone with the reason and can be discarded. Card payments are never taken offline. Switch RA_MOBILE_OFFLINE_SALES (**off**; the route returns 404 while off).
- **Take photo** of a stock item (owners and managers, native app only): `POST /api/v1/staff/stock/{id}/photo` saves it through the existing product image storage (source "phone"). Cashiers get 403.
- **Push notifications**: `POST /api/v1/staff/push-token` registers the phone's Expo push token. `ra:mobile-push` (scheduled every 5 minutes only while the switch is on) tells owners and managers about new repairs, low stock (at or below `low_stock_at`) and new trade orders. Each event is sent once, and tokens the provider rejects are deleted. Switch RA_MOBILE_PUSH (**off**). Turning it on also needs the app's Expo project ID. It uses Expo's push service, a third-party activation, so it needs the owner's yes.
- **Printing** (`mobile/staff/src/escpos.js`): byte builders for an ESC/POS receipt (58/80 mm, £ in code page 858, cut, optional drawer kick), a repair ticket, and ZPL and TSPL barcode labels. They have their own tests (`node --test test/escpos.test.mjs`, 4 pass). Sending over Bluetooth (`src/printing.js`) needs a native dev build with react-native-ble-plx, which is not added as a dependency, so it is not on a screen yet.
- Migration `2026_12_19_200000_create_ra_mobile_push` (2 tables). Tests: RaMobileStaffApiTest +2 (12 total): push goes once and only to owners; an offline sale is idempotent, too-old gives 422, over-stock gives 422, and a cashier photo gives 403. The web export of the staff app builds. Full suite 2699 passed.
- **Not built in this batch (needs provider SDKs, accounts or a decision):**
  - card readers and tap-to-pay in the app (Stripe Terminal, SumUp, Square, Dojo, Teya, Adyen, Clover, Verifone, Ingenico, Zettle);
  - checking the Worldpay result;
  - Brother and DYMO label SDKs;
  - Windows printing;
  - opening the cash drawer automatically from the web till;
  - phone previews of themes and email templates;
  - App Store and Play Store submission (held).
- Rollback: both switches off. To remove the code, redeploy the previous release. Older app builds keep working, because the new endpoints are additive.

### One-go list 4b: WhatsApp additions (19 Dec call) — built, switched off
- **Customer numbers** (RA_CUSTOMER_NUMBERS, **off**): customers get separate *Mobile* and *WhatsApp number (if different)* fields next to the telephone. Repair updates on WhatsApp go to the WhatsApp number when one is saved. Marketing texts use the mobile, then the telephone. WhatsApp offers use the WhatsApp number, then the mobile, then the telephone. Incoming WhatsApp messages are matched on all three numbers. A customer merge fills these numbers in like the other contact details.
- **Opt-in for marketing** (RA_MARKETING_OPTIN, **off**):
  - The till, the advanced repair ticket and fast booking show an **unticked** box with the shop's wording. Ticking it records "Agreed" in the existing append-only consent history for each channel where the customer has a contact (WhatsApp, SMS, email), with the wording, the place and the sale or repair reference. Leaving it unticked records nothing, and walk-in customers are never opted in.
  - The customer page shows a *Marketing at a glance* line (WhatsApp, SMS and email on or off). The existing per-channel choice forms (now including WhatsApp) switch each channel on or off.
  - Service messages (repair updates, receipts, reminders) never depend on these choices.
- **WhatsApp offers: promotions, discounts and giveaways** (RA_WHATSAPP_PROMOS, **off**; POS → WhatsApp offers):
  - Owners and managers write a draft. **Only the owner can approve**, by ticking to confirm the exact wording and number of customers shown, and each approval sends **once**. If the wording or audience changes after the preview, the approval is refused.
  - Offers go only to customers whose latest WhatsApp marketing choice is "Agreed" for their current number, never to numbers that replied STOP, and only from the shop's own connected number. Each message counts against its monthly WhatsApp limit.
  - Messages are sent in batches by `ra:whatsapp-promos`, which is scheduled only while the switch is on. Anyone who stops offers after approval is skipped at send time.
  - The offer uses a Meta-approved marketing template (`RA_WHATSAPP_PROMO_TEMPLATE`, default `shop_offer`: {{1}} shop, {{2}} offer, {{3}} stop link). **The template still has to be created and approved in Meta.**
- **Stop and unsubscribe**:
  - Every offer carries a signed stop link (`/marketing/stop/...`) that records a withdrawal in the consent history. It works without signing in and even if the switch is later turned off.
  - Meta's "Stop promotions" button or a "STOP OFFERS" reply stops offers only, and repair updates continue.
  - A plain "STOP" reply keeps its existing meaning (no more WhatsApp messages at all) and now also records the marketing withdrawal.
- **Coexistence** (RA_WHATSAPP_COEXISTENCE, **off**): the embedded sign-up offers Meta's WhatsApp Business **app** onboarding, so a shop keeps using the Business app on its phone with the same number. Messages the shop sends from the phone (`smb_message_echoes`) appear in the POS conversation. This covers the Business app only, not other providers.
- **Not built: the WhatsApp numbers in the Soft Access CRM (item 3).** The CRM's source isn't in this repository or any repository this session can reach; earlier CRM work was delivered as patches against it. **Blocked** until the CRM code is available. The POS pieces (per-number sender, inbox, consent, approved offers) are ready to reuse there.
- Migration `2026_12_19_210000_add_ra_customer_numbers_and_whatsapp_promos`: 2 columns on customers and 2 tables. The recipient log is excluded from customer merges. Tests: RaWhatsAppExtrasTest 3 (64 assertions), with a fake Meta sender. The stop link is served on the staff address like the other public customer links. Full suite 2702 passed.
- Rollback: switches off. To remove the code, redeploy the previous release. Existing consent records are unchanged.
- **Follow-up (19 Dec call): the admin phone app changes are for both Android and iPhone.** The staff app is a single Expo codebase, so Sell offline, Take photo, push and the printer formats are the same code on both phones.
  - Checked with both `expo export --platform android` and `--platform ios` (both compile) and with `expo prebuild --platform all` (both native projects generate).
  - Platform settings added: the image-picker and notifications plugins; iPhone camera text for photos, with alerts shown while the app is open; an Android "Shop alerts" channel, which the server's push now targets (`channelId: shop-alerts`, high priority); unused Android storage and overlay permissions blocked.
  - Store builds and submission are still held.

### Phone and till hardware, part 1 (19 Dec call): printers and cash drawer — built, switched off
- **Push alerts, set up from Super Admin:**
  - New **Super Admin → Accounts → Expo** entry: the project ID, plus an access token only if Expo's push security is turned on. The phone app gets the project ID from the server (`context.app.push_project_id`), so no app rebuild is needed.
  - `RA_MOBILE_PUSH` stays off, and push counts as off until a valid project ID is saved. When a token is saved, the server sends it with every push.
  - Taswar's yes is on record, but it isn't switched on yet. Still needed from him:
    1. an Expo project;
    2. an Apple push key and a Firebase key, uploaded to Expo;
    3. store builds.
- **Phone app (Android and iPhone), Bluetooth printing** (`RA_MOBILE_PRINTING`, **off**):
  - Account › Printers: scan for printers, pick a receipt printer and a label printer, set the paper width and the ZPL/TSPL label language, choose drawer-after-cash, and test.
  - Sell prints a receipt after a cash sale and kicks the drawer.
  - Stock has *Print label*.
  - The app now uses react-native-ble-plx: Android asks for Bluetooth "Nearby devices"; iPhone shows its Bluetooth permission message.
  - Checked: export compiles for both platforms, and prebuild generates both projects with Bluetooth permissions.
- **Desktop till (Windows and Mac): printers and the automatic cash drawer** (`RA_DESKTOP_PRINTING`, **off**):
  - *Printers and cash drawer* screen, with silent receipt printing after a sale and a drawer pulse after cash sales (Windows spooler raw via PowerShell/winspool; Mac via `lp -o raw`).
  - Label sheets print silently to the label printer. Brother and DYMO label printers work here through their normal drivers.
  - POS pages get two narrow calls, accepted only from the till's own POS address. The receipt hook runs only on the page shown straight after a sale, never when a receipt is reopened.
- Tests:
  - desktop `test/devices.test.js` 3;
  - RaCheckoutDuplicateSubmissionTest +1 (hook only after a fresh sale, only when on);
  - RaMobileStaffApiTest updated (push needs a project ID; Bearer token; printing flag);
  - escpos 4.
- Brother and DYMO **on phones** need a native module around Brother's SDK, and DYMO has no supported phone SDK.
- Rollback: switches off. The desktop and phone settings are local and do nothing while the switches are off.

### Phone and till hardware, part 2 (19 Dec call): card readers and Tap to Pay in the phone app — built, switched off
- **Switches:** `RA_MOBILE_CARD_PAYMENTS` together with `RA_STRIPE_TERMINAL`, both **off**. This takes real card payments, so it stays off until Taswar says yes. It is deliberately not on the release-menu allow list.
- **Server** (staff API, `/api/v1/staff/card/*`), on the shop's own Stripe account through its Stripe terminal:
  - `setup` lists this branch's Stripe terminals.
  - `token` returns a connection token, tied to the terminal's new optional **location ID** (`tml_…`, set in Settings › Card terminals).
  - `payments` creates a card-present payment that is marked as made on a phone. `payments/{id}` re-checks the payment with Stripe; `cancel` cancels it.
  - `sales` records the sale through the till's own checkout (`card_recorded` plus `terminal_payment_id`), and only once Stripe says the payment succeeded. The amount must match the basket, and each payment can be used once.
  - A phone payment never cancels or reads the counter reader's action. Other branches get 404.
- **App:** `src/CardPay.js` (Stripe Terminal RN SDK 6.0.0) gives Sell a *Take card* button with *Tap to Pay on this phone* or *Bluetooth card reader*. Test keys use the simulated reader.
  - Config plugin: Android `TerminalApplicationDelegate` and the Tap to Pay process guard; iPhone Bluetooth, location and local-network wording.
  - The Apple Tap to Pay entitlement is **not** added until Apple grants it.
- **Checks:** export compiles for Android and iOS; prebuild for all platforms passes.
- **Test:** RaMobileStaffApiTest `test_phone_card_payments_are_checked_with_stripe_before_the_sale` (37 assertions; full suite 2704 passed). It covers the switch, the location-ID check, branch scope, not-paid refused, amount mismatch refused, one sale per payment, and cancel leaving the counter reader alone.
- **Needed from Taswar before switching on:**
  - Apple's Tap to Pay on iPhone entitlement (request it in the Apple developer account).
  - Stripe live approval for Tap to Pay.
  - A Stripe location, plus the shop's restricted key, entered in POS Settings › Card terminals.
  - An NFC Android phone or iPhone XS or later.
  - Native EAS store builds.
- **Rollback:** switches off. The terminal's location ID field is optional and ignored while the switch is off.

### 19 Dec call: SPT catalogue dry run and POS layout changes — live for all shops
- **SPT dry run** (read-only; release action `sptmatch`, command `ra:spt-catalogue-match`). Result:
  - All 1,021 of SPT's POS products match a brand, device type and model, with SPT IDs kept. All 453 models are already in the POS catalogue.
  - Issues found:
    - The product names hold only the part type.
    - The "iPads" and "Honor Pads" lines were typed as Phone (37 models), because of the plural. The type rule is now fixed for future copies; the existing models wait for the owner's OK.
    - 556 products are at £0.00 (529 have no SPT price either).
    - One duplicate (S22 Ultra 1:1 OLED With Frame).
    - 12 groups of part-name spellings.
  - The rename and the type move wait for the owner's review of the list.
- **Manage Repair Prices** (Book a repair) opens `/pos/grids/repairs`. The older `/pos/repair-prices` redirects there, and stays reachable with `?classic=1` for its "Ask for quote" setting.
- **Product catalogue** is a starter-menu button for owners and managers (catalogue manager home).
- **Section tabs**: every page inside a starter section (Stock, Trade Orders, Marketing) shows "← Stock" and that section's pages as tabs, so you can go from Products to Inventory directly.
- **Folding menu** on every page:
  - The menu folds to icons once the pointer moves onto the page, opens over the page on hover, and folds again when the pointer leaves.
  - "Keep menu open" pins it (saved in the browser). Phones are unchanged.
- **Price grids** (parts grid, repair grid, device buy/sell grid):
  - Columns are narrow by default, headings wrap, and each column, including the model column, can be dragged wider or narrower (double-click resets).
  - Widths are kept per user in the browser, with a "Reset column widths" button.
  - The horizontal scrollbar stays under the grid.
- **Products › Bulk edit** (`/pos/products/bulk`, owners and managers): every product column, brand/model and stock per branch on one full-width page, in the same grid. It is view-only until the owner's bulk-edit rules arrive.
- **Tests:** full suite 2707 passed. RaSptCatalogueMatchTest; RaStarterMenusTest +2; RaPosToolsTest (redirect); RaDevicePriceGridTest (columns). A browser check confirmed resizing, saving and reloading the widths.
- **Rollback:** revert the release. No migrations.

## 19 Dec call (later): SPT record and step check; Stock catalogue buttons, back links, Series switch, filters, editable grids

- **SPT record (PR 212, read-only):** full verified database backup taken first (`~/backups/spt-before-catalogue-20261219-055444.sql.gz`, 519 tables). New `ra:spt-step-check` compares SPT with the POS in the owner's order. Live result: brands MATCH (8 with models), models MATCH (453/453), products MATCH (1,021/1,021, same SKUs and names), stock and prices MATCH (0 differences; 529 have no SPT price). Device types DIFFER: 29 iPad and 9 Honor Pad models sit in Phone and should be Tablet. Nothing changed; the move waits for the owner. The full list went to the owner's Drive as a sheet, not the public repo.
- **Stock / catalogue (all shops):** the sidebar "Product catalogue" button is removed. The Stock page has "Catalogue management" and "Device types, Brands & Models" buttons at the top. Catalogue pages left Settings and now belong under Stock.
- **Back links:** every sub-page links back to the page above it (Bulk edit → Products, Inventory grid → Inventory, catalogue page → Catalogue Overview → Stock, settings page → Settings).
- **Series step:** `ra_shops.catalogue_series_enabled` (migration 2026_12_19_220000), off for every shop. The owner turns it on from the Device types page. With it off, the Series fields are not rendered, so editing a model keeps its saved series. The price-grid "Device" filter is unchanged.
- **Filters:** Brand → Device type → Model filters (brand first, as on SPT) on Products, Inventory, Products bulk edit and the Inventory grid, scoped to the shop.
- **Editable grids:** Products bulk edit has editable name, SKU, category, barcode, sale/cost price and active. The new Inventory grid (`/pos/inventory/grid`) has editable sale price plus quantity, box and row per branch. Both have row ticks with "Fill selected rows", Save, undo and full screen. Each cell is checked against the value shown when the page opened (stale pages are refused). Quantity edits go through the normal stock adjustment as "correction" movements. IMEI-tracked items stay one-at-a-time. Owner/manager only, branch-scoped, audit logged.
- Tests: `RaStockGridTest` (5), updated `RaStarterMenusTest`; full suite 2,719 passed. Browser check of fill, save, error marking and full screen: no JS errors.
- Rollback: revert the PR. The migration only adds one column (down drops it).

## Repair Agent chat gives an instant reply (22 Dec 2026)

- Cause of "no reply" (live check, counts only): the icon was people-only and nobody had answered; 12 messages waited in Super Admin, Support chats.
- Now replies at once from approved help guides and POS pages (`RaSupportAnswers`, word matching, no AI model), stops when a person replies, and
  still leaves every message unread for support. Super Admin's menu shows how many chats are waiting.
- Rollback: `RA_SUPPORT_CHAT_INSTANT=false`. No migration. Tests: `RaSupportChatTest`. Live check: `chatcheck` / `chattest` (ZZ test shop only).
- Not done: answers from the VPS models. That needs a worker on the VPS (Dot).

## 22 Dec 2026: Plugins page (owner, voice call)

- One **Plugins** button replaces **Settings** and **Manage features** for shop owners. One search covers every feature switch, every app
  the shop can connect and every settings page. Other staff keep Settings, because they can't switch features.
- No data or access change: switches post to the same address, and `/pos/menu/settings` sends owners to the new page.
- Tests: `RaPluginsPageTest` (nothing from the two old pages is lost, other shops untouched, staff access unchanged, fallback works).
- Rollback: `RA_PLUGINS_PAGE=false` brings both old pages back. No migration.

## 22 Dec 2026: simpler Checkout (owner, voice call)

- Layout chosen after comparing 20 POS systems: items on the left; basket, payment choice and
  one button on the right. Branch is hidden for shops with one branch. Less used tools are folded away.
- Payment, stock, price and discount rules are unchanged: both layouts share the same partials and post to the same address. Exchanges keep the
  earlier layout.
- Tests: `RaSimpleCheckoutTest` (same fields, payment methods and actions in both layouts); a browser run sent the same sale from both.
- Rollback: `RA_SIMPLE_CHECKOUT=false`. No migration.

## 22 Dec 2026: POS layouts (owner, voice call)

- Default "Simple" plus three others (working names: Till first, Workshop, Quick counter) at `/pos/layouts`, opened from Plugins. Owners only.
- A layout is a menu order, extra menu buttons and a list of features (`config/ra_layouts.php`). Features stay ordinary plugins. The page lists what
  will be switched on, and the owner can untick any of it. Changing layout never switches a feature off. Own menu changes are kept per layout.
- Switch check: each of the features in the sample plan was switched off and on in turn against every sidebar page. No server errors, and every page came back.
- Tests: `RaShopLayoutsTest` (4). Migration `2026_12_22_140000_create_ra_shop_layouts` (new table only).
- Rollback: `RA_LAYOUT_THEMES=false` returns every shop to the standard menu.

## 22 Dec 2026: Stock In and Stock Out by shop type (owner approved)

- Trade: bulk add stock, receive purchase orders / trade orders, bulk sale. Repair and retail: add parts and accessories, buy a device from a
  customer / start a sale. Both: both sets, everyday ones first. Actions of switched-off features are left out; a card with none is not shown.
- "Bulk sale" opens Checkout with the paste-a-list box ready. Book Repair is unchanged. No migration.
- Tests: `RaOverviewStockCardsTest` (3), which also opens every link. Rollback: release the previous commit.
- App builds workflow: added an unsigned Windows till test build.

### POS layouts: Checkout button positions (22 Dec, owner's design rule)

- Same button positions as the POS a shop is used to; our own icons, colours, font and wording. Basket on the left with work tabs (Workshop), a
  payment step after the basket (Till first), the same with "Keep for later" beside it (Quick counter). Simple is unchanged.
- One Checkout form for all: tests check every layout offers the same fields, payment methods and actions; browser runs sent the same sale from all four.
- Rollback: `RA_LAYOUT_THEMES=false`.

### Damaged and expired stock (22 Dec, SPT Manchester's request)

- New feature `damaged-stock` in Plugins, off for every shop until its owner switches it on; the migration switches it on for SPT Manchester.
- Logs an item against its supplier. "Customer brought it back" leaves the sale and stock alone; "Our own stock" takes it out of sellable stock once,
  through the normal stock adjustment. Damaged or faulty items from Returns are added automatically and linked, not counted twice.
- No status returns an item to stock, and a tracked unit on the list can't be restocked from Returns.
- List per supplier with statuses and a download. Cashiers and technicians log at their own branch; costs and changes are owner/manager only.
- Staff phone app: Log damaged on a stock item, and the list. The desktop till shows the same POS page.
- Tests: `RaDamagedStockTest` (5) and one phone API test; browser runs of the POS page and app screens with sample data.
- Rollback: switch the feature off per shop (records are kept). The table is additive.

- 22 Dec: layouts renamed on the owner's yes: Till first is now Till Express, Workshop is Repair Station, Quick counter is Chequer. Names only; saved choices are unchanged. Trademark register check still to do.

## 22 Dec 2026: shop switching, Browser Assist 0.2, CRM staff app server part

- **Move to Repair Access** (`/pos/move`, `RA_SHOP_MOVE`, off; also needs `RA_SWITCH_IMPORT`): owner's written okay with ticked record types, export files through the existing import and its preview, optional shared browser with a Soft Access person, suggested layout with one-tap undo, finish or stop (closes the session, deletes files not imported). Super Admin list at `/admin/moves`. `RaShopMoveTest` (6).
- **Browser Assist 0.2**: only the chosen tab is shared (0.1 followed the customer to any tab), click-on-picture control, Allow/No for each step, separate whole-screen permission (view only). `RaBrowserAssistTest` (8); 20 checks in real Chromium with a local POS, including a page trying to press Allow by itself. Real-screen capture itself was tested with a tab source, because the test machine has no screen source.
- **Old systems' terms**: Shopify's terms forbid robots and other automated means, and so did Square's 2023 terms, so no AI drives any old POS until `ra_shop_move.ai_allowed` lists it. No official Allow connection is set up yet.
- **CRM staff app server part** (`crm/mobile-staff`): 25 CRM tests pass on a copy of the live CRM; the app signed in against that copy. Not installed on the live CRM: waits for the owner's yes.
- **Paperclip Shop Switching Agent**: playbook drafted in `docs/paperclip/shop-switching-agent.md`, not installed or tested (VPS not reachable from this session).
- Rollback: switches off; migrations `2026_12_22_160000` and `2026_12_22_170000` are additive.

## 22 Dec 2026: phone apps

| Item | State | Evidence | Undo |
|---|---|---|---|
| CRM staff app sign-in (PR 264) | **Live** on Soft Access CRM, owner's yes 22 Dec | Check then release: `CRMMOBILE=ok`; signed-out 401, wrong sign-in 422, CRM pages as before. No real staff sign-in tried yet. 1 of 20 active staff has two-step sign-in, which the app requires | dated backup made by the `crmmobile` action |
| Staff app hides Sell while phone sales are off (PR 267) | Live on POS | `RELEASE=ok`, mobile tests pass | previous release |
| Staff app Google Play pack (PRs 266, 267, 269, 271) | Ready, not uploaded. Build is unsigned until the owner adds the key | File contents read from the build: `uk.co.repairaccess.staff` 1.0.0, target 36. Suite: 2,801 tests pass. `RELEASE=ok` 2764a00 | `RA_PRIVACY_PHONE_APP` off (default), `playreviewerclose` |
| SPT trade app (PR 270) | First version, test builds only | 5 rule tests, 12 browser checks. No real phone, payment or sign-in test | not released |
| CRM staff app extra screens (PR 268) | **Live** on Soft Access CRM (server part) | 30 CRM tests on a copy of the live CRM, 28 app screen checks; `CRMMOBILE=ok`; every new address refuses signed-out phones. No real phone test yet | backup from the `crmmobile` action; undo restores routes and controllers |
| Website Management: choose a theme first | Released with this batch | `RaWebsiteSetupStepsTest` (4) | previous release |
| Move from another POS (`RA_SHOP_MOVE`) | Switched on with this batch, owner's words 22 Dec. Now in the menu, Settings, search and help answers for owners | `RaShopMoveTest` (7) | `RA_SHOP_MOVE=false` (records kept) |
| Copying from the old POS through the shared browser (`RA_SHOP_MOVE_AGENT`) | Built, **switched off** until the owner says go. Needs a second okay from the shop owner; lists become import drafts; menu and button places become a layout with undo. AI only where `ra_shop_move.ai_allowed` names the system (empty), never Shopify or Square | `RaMoveAgentTest` (7), whole suite, and a run with the real extension against a made-up old POS (allow, refuse, second page, unticked list, passcode column left out). Not tried on a real old POS or with a real agent | `RA_SHOP_MOVE_AGENT=false`; previous release; migration only adds columns |

## 22 Dec 2026: more POS layouts

- 33 more layouts beside the first four (37 to choose from), owner's words 22 Dec. They share one screen build: `config/ra_layouts.php` `places` says where the menu (side, top, bottom, start page of big buttons), basket, search, product groups, number pad, sale buttons, payment, repair list (table, cards, board), stage filters and job summary go. `config/ra_layouts_more.php` holds the new ones.
- Till Express, Repair Station and Chequer moved closer to the arrangement they were made for: product groups on top (Repair Station, Chequer), sale buttons (Till Express, Repair Station), menu along the bottom (Chequer). Simple is unchanged.
- POS layout page: a small drawing of each, search and two filters. Our own names, icons, colours and wording only. Names had one web search each at most; no trademark register check.
- Repairs: Table, Cards and Board views for every shop. The board shows open jobs only, newest 200.
- Fixed: changing layout shared its one-minute limit with till searches, so a busy shop could be refused.
- Tests: `RaShopLayoutsTest` (8, every layout for owner and cashier, other shops' repairs and other technicians' repairs hidden), full suite, and a real browser run of all 37: switch on, sell for cash, repairs, overview, phone width.
- Not done: 14 more planned layouts, because no public picture or description of those screens could be opened. Several of the 33 rest on written descriptions, or on menus and repair screens without a picture of the till. Handset Shop is our own arrangement: no public view of the screens it was meant to follow was found.
- Released 22 Dec: `REHEARSAL=PASS`, `RELEASE=ok` ebb8b6a, no migration; the live site and layout page answer as expected signed out.
- Rollback: `RA_LAYOUT_THEMES=false` puts every shop on Simple; or the previous release. No migration.

## 22 Dec 2026: Website Management opens as the theme store (`RA_WEBSITE_THEME_FIRST`, off)

- Owner's request. Until a shop has chosen a theme, Website Management shows the theme store with a short explanation. After that: the steps, a **Change theme** button,
  and a last step to pay and go live. Needs the Theme Store switches.
- Choosing is free and reserves nothing (existing draft choice). The last step uses the existing checkout, so the licence price, premium prices and holds are unchanged.
  It finishes only when the theme is installed. The older free "publish" action is refused until the shop owns its theme.
- A shop with a free website licence (Super Admin > Theme catalogue > grant) pays £0 for a standard theme. A shop that already has a website can keep it as it is.
- Not granted to anyone yet: the owner will name the shops. Real theme payments keep their own switches.
- Also fixed: five gallery pictures (Cable Co, Pocket Style, Gadget Boutique) showed a "429 Too many requests" page; the payment page no longer says "test payments" with live keys.
- Tests: 4 new in `RaThemeStoreTest`; full suite passed. Browser run with sample data: choose, steps, change, test payment, live step done, phone width.
- Not released. No migration. Rollback: set the switch to false.

## 22 Dec 2026: free website licence for shops already on the hosting

- Owner's rule: every shop on the hosting today gets the website licence free. Website licence only; premium designs are still paid.
- `ra_free_licence_domains` keeps the addresses. A shop gets the licence by itself once domain setup has proved it owns a listed address. Typing an address into the website settings is not proof. One address, one shop.
- Release actions `freelicences` (preview) and `freelicencesapply` give it to shops already on the POS. `accountcheck` is a read-only report.
- Rollback: delete the `grant` licence rows with this note, then drop the table (its migration's `down`).

## 22 Dec 2026: themes with their own layout, first 8 of 250 (`RA_THEME_LAYOUT_DESIGNS`, off)

- Owner: the gallery looks like one design in many colours. Checked: 41 of 49 themes are a colour skin of one layout; 8 have their own page.
- New `layout.js` option: a theme writes its own header, home page, product cards, lists and footer. Booking, basket, checkout and accounts are unchanged.
- Repair: Fault Finder, Corner Shop, Blueprint. Phones: Front Page, The Shelf. Accessories: Bento Pop, Loud Stuff. Trade parts: Order Pad.
- Target: 100 repair, 50 trade parts, 50 accessories, 50 phones. 242 left. A test fails when two layouts are too alike.
- Demo shop has more sample products so designs can be judged. Competitor sites were not reviewed: the network here blocks them.
- Browser run on all 8: desktop and phone width, sections, catalogue, product, search, no script errors. Full suite passed.
- Not released. No migration. Rollback: switch off.

## 22 Dec 2026: Repair Agent Pro, first version (`RA_AGENT_PRO`, off)

- Owner: build the owner's assistant app for Android and iPhone, with text and voice from the start.
- App: `mobile/agent-pro`. Server: `pos/app/Services/AgentPro`. Super Admin page `/admin/agent-pro`: tier per shop, allowances, AI companies, allowed switches, cost, requests.
- Works without any paid AI: sales, repairs and stock figures, POS pages, switches (Yes card, audit, 24-hour undo), notes, requests for our team. Voice uses the phone's own speech.
- Paid AI (`RA_AGENT_PRO_PAID_AI`) is a second lock, off. When open: first choice, fallback company, monthly cost cap per shop, emails and phone numbers removed.
- Chats, notes and cards are encrypted and private to the owner. Super Admin sees only counts, cost and requests the owner sent.
- Tests: `RaAgentProTest` (8), full suite, and a browser run of the app against a sample shop with speech faked. Not yet run on a real phone.
- Not built: photo upload, live voice from an AI company, first-year gifts, product tips and discounts, Google Ads coach, sending requests into the CRM, alerts, store listing.
- Migration `2026_12_22_210000_create_ra_agent_pro` only adds tables. Rollback: switch off.

## 22 Dec 2026: "Find a page" finds everything

- Owner, 22 Dec call: typing "Google" showed nothing because it isn't in the menu; search must show everything related, plugins included, and open it.
- Lists every sidebar page, about 100 pages under them, every feature switch and app on the Plugins page with its state (owners), help guides, and all Super Admin pages.
- Related words in `config/ra_search.php` (card machine, excel, cash up). Small spelling slips are put right. The Plugins search uses the same words, and the top stock search adds matching pages.
- The list comes from `/account/find-pages` the first time someone uses the box. A page shows only when it opens for that person.
- Menu fix found on the way: managers had four VAT pages and cashiers had hardware setup in the menu, which only gave them an error. Removed from those menus; access itself is unchanged.
- Tests: `RaFindPagesTest` opens every result for owner, manager, cashier and technician, as shops are today and with everything on. Full suite, plus a browser run (side, top and bottom menus, phone).
- No migration, no switch. Rollback: revert the commit.

## 22 Dec 2026: Apple Pay and Google Pay switches for shop websites (`RA_STRIPE_WEBSITE_WALLETS`, off)

- Owner, 22 Dec: the retail website should offer both, switched on from Website Management.
- Before: website checkout is Stripe's hosted page, so the shop's Stripe account decided. The ticks on Website settings > Payments did not reach that page.
- Now: a card at the top of that page has the two switches. Saving copies the shop's usual Stripe payment methods into a separate setting in the shop's own Stripe account, with the two wallets as chosen. The usual setting is only read. Refreshed daily by the Laravel scheduler (no cron change).
- A shop that never saves keeps today's behaviour. If the setting is missing or the Stripe account changed, the customer still pays with the usual methods. If Stripe refuses a save, nothing changes.
- No domain registration: the buttons are on Stripe's page. The SDK notes say registration is for Stripe Elements; Stripe's docs site is blocked here, so confirm on the first live shop.
- Repair and till payment links are unchanged.
- `walletcheck` release action: read-only list of what each live shop offers.
- Tests: `RaWebsiteWalletsTest` (5) with a stub Stripe, full suite, browser run of the page. No real Stripe call or charge.
- Migration `2026_12_22_220000_create_ra_website_wallets` only adds a table. Rollback: switch off.

## 23 Dec 2026: owner approved five live steps

- Yes, in writing: wallet switches live for all shops; theme-first Website Management for all shops (theme payments stay closed); Repair Agent Pro for one shop with paid AI off;
  a free website licence for the trade shop; a sample shop and sign-in for Google's app reviewer.
- New release action `ownergrants` (preview) / `ownergrantsapply`: reads shop ids from the private control file, writes the audit log, all or nothing.

## 23 Dec 2026: free mode for website licences

- Owner: new shops get the licence free while free mode is on in Super Admin; shops already saved always keep it.
- Super Admin > Theme catalogue has a **Free mode** card. While on, every shop gets the website licence free. After it is turned off, any shop that had joined by then still gets it, even if it never opened its website pages; later shops pay.
- Website licence only: premium designs, POS plans and all prices are unchanged. Every change is in the audit log.
- Tests: new case in `RaThemeStoreTest`, full suite, browser run of the card. `ownergrants` accepts `freemode=on|off`.
- Migration `2026_12_23_050000_create_ra_free_mode_periods` only adds a table. Rollback: turn free mode off, or revert.

## 23 Dec 2026: public pricing page follows free mode (`RA_SALES_SITE_PRICE`)

- Owner: show the shop website as free on the pricing page while free mode is on.
- The public sales site is plain HTML in the web folder. The POS now rewrites only the shop website price in `pricing.html` and `websites.html` (page text and search description) when free mode or the Super Admin website price changes, and hourly in case the pages are uploaded again.
- Turning free mode off puts the pages back exactly. A page whose price text it does not recognise is left alone. The POS monthly price is never touched.
- The POS's own `/pricing` page shows the same.
- Release action `salessite` runs it once and keeps a dated copy of the two pages.
- Tests: `RaSalesSiteTest` (2), full suite, round trip on copies of the live pages, browser check. No migration. Rollback: switch off and restore the dated copy.

## 23 Dec 2026: Repair Agent plans in Marketing > Plans, and one free switch

- Owner: the new plans were missing from Marketing > Plans. Added Lite £9, Standard £19, Plus £39 and Pro £99 a month above the older services, which stay. What each includes follows the owner's plan document.
- Extra videos: £1 shared, £3 only for that shop (Super Admin > Commercial settings). Plan prices and wording: Super Admin > Marketing plans.
- Choosing records a request only. Nothing is charged, and it does not switch Repair Agent Pro on by itself. The page says some parts are still being built.
- Correction: the "Free mode" card added earlier today duplicated the existing **Keep it free** switch. Removed. Keep it free now also controls the free website licence for new shops (kept for good) and the public pricing page.
- Tests: `RaMarketingPlansTest`, `RaThemeStoreTest`, `RaSalesSiteTest`, full suite, browser run (desktop, phone).
- Migration `2026_12_23_070000_add_repair_agent_plans` adds four rows; rollback removes those nobody has chosen.
- Staff app (POS admin app): Android and iPhone builds from the same code both passed (run 51260757429). iPhone install still needs Apple signing.
- Hosting file limit: the first practice run failed because the account was at its 600,000 file limit, mostly from 122 rollback copies left by releases. The older 117 are now one checked archive each in `~/backups/prerelease/` (nothing dropped); file use fell from 588,000 to about 238,000. Each release now packs its older copies (`packcopies`).

## 23 Dec 2026: Compose email in the shop's design, with a customer picker (owner's call)

- Fault: Compose turned templates into plain text and could only send plain text. Now Insert shows the shop's email design in the box, edited in place, and it is sent as HTML with a plain-text copy. "Send as plain text instead" stays.
- Send to: **Choose a customer** (name, phone or email search) or **Type an email**. A chosen customer, or a typed address that belongs to exactly one saved customer, fills the template from their repair, website booking, order or device sale. "What is this email about?" changes the record.
- Details still missing are yellow; an email with any left is not sent (checked in the page and on the server).
- Access: only people who may send from a shop mailbox; own shop; records limited to their branches, technicians to their own repairs. Repair notes are never returned.
- Sent emails show their design in a locked frame (no scripts, forms or outside images). Received emails stay plain text.
- Auto-replies are not changed: `RA_EMAIL_TEMPLATE_DESIGNS_SENDING` still decides those.
- Additive migration `2026_12_23_100000` (encrypted `body_html` on drafts). Rollback: `RA_EMAIL_DESIGNED_COMPOSE=false` brings the old box back; the column can stay.
- Tests: `RaEmailComposeDesignedTest` (7); full suite green; browser check on desktop and phone with sample data.
- Also in this release: themes can name bundled open-licence fonts (`_fonts/`); no theme uses them yet.
- Follow-up the same day (owner: every bracket should fill, from "booking, buying, selling or whatever"): till sales with items and tracking, returns, devices bought over the counter, and suppliers with purchase orders and returns (owners and managers only) now fill the other templates. The best record is chosen by the template's own kind. The shared walk-in customer is never offered. Only the supplier quote request reference (`rfq_ref`) has no source in the POS and is typed by hand. `RaEmailComposeDesignedTest` now 8 tests; no migration.

## 23 Dec 2026: theme go-live page crash

- `RaThemeGoLive::checks()` cast the `server_ips` list to a string, so "Run the checks" and "Go live" crashed. Fixed; `RaThemeStoreTest` now uses the setting in its real (list) form. No migration. Rollback: previous release.
- New read-only `themecheck` release action: chosen, installed and published theme per shop, and what its addresses show.

## 23 Dec 2026: shops choose a theme and go live themselves

- Cause of "theme changed but the website did not": themes were saved under a placeholder name instead of the connected `testweb.` address, publishing was off, and no shop's main domain was connected to the POS.
- `RaThemeStore::templateForHost` now also matches any preview address connected to the shop.
- New `RaWebsiteLive` (switch `RA_THEME_SELF_GOLIVE`, off by default): one Go live page. First time: read-only checks, saves the few files it replaces, connects the main domain, checks it from outside, puts everything back on any failure. Later theme changes are one click. Owner can go back to the last design or put the old website back.
- Only a domain whose `testweb.` address Repair Access connected to that shop, in the same hosting account. No DNS, mail or certificate change. Owner role only; the theme must belong to the shop.
- Migration `2026_12_23_130000_create_ra_website_lives` (additive). Rollback: switch off; previous release.
- Tests: `RaWebsiteLiveTest` (6), full suite, generated `.htaccess` tried on a real Apache, browser check on desktop and phone. Release actions `themecheck` (read-only) and `goliveprobe` (own account only).

## 23 Dec 2026: staff hours and pay (gap list, area 1)

- Owner: "Start building" (missing features and screens from the POS comparison). New Manage features switch **Staff hours and pay** (`staff-hours`), off by default, in a new Staff group.
- `/pos/hours`: clock in, breaks, clock out; someone else on the same till with their own six-digit PIN (the existing till PIN; now also for technicians; five wrong tries lock that person for 15 minutes). One open shift per person, enforced by the database.
- Timesheets by week with spreadsheet download, corrections with a reason and full history. Managers: staff of their branches only, never themselves, other managers or the owner.
- Productivity (hours, sales less refunds, repairs booked and finished) and an activity log built from the existing audit log.
- Pay (owner only): hourly rates with start dates, pay runs from hours plus commission, bonus or deduction, mark as paid. **Record only: no money is sent, no tax or National Insurance is worked out.** Days in a pay run are locked until it is cancelled.
- Support sign-ins cannot open these pages. Days follow UK time.
- Migration `2026_12_23_140000_create_ra_staff_hours` (additive). Rollback: switch off; previous release.
- Tests: `RaStaffHoursTest` (9), full suite, browser check on desktop and phone.

## 23 Dec 2026: Expenses and detailed reports (feature gap area 2)

- Switches `expenses` and `shop-reports`, both off by default, both turned on per shop in Plugins. Records only: nothing is paid from here.
- Pages: `/pos/reports/all` (14 reports, personal stars), `/pos/reports/view/{key}` (quick dates, branch filter, chart, print view, Excel, CSV), `/pos/expenses` (add, remove, categories, turn a till cash out into an expense).
- Access: owners and managers. Managers see their own branches only. Profit and loss is owner only. Support sign-ins are refused.
- `ra_sale_line_costs` keeps the cost of each sold line (hourly `ra:sale-costs`), so changing a cost price later does not change past profit. Older lines use today's cost and the report says so.
- Tests: `RaShopReportsTest` (7), run on SQLite and on MariaDB 10.11, which caught a GROUP BY fault SQLite allowed. Browser check on desktop and phone sizes.
- Migration `2026_12_23_150000_create_ra_expenses_and_report_tables` is additive. Rollback: switch off both plugins; `down()` drops the four tables.

## 23 Dec 2026: Ticket tools and repair price calculator (feature gap area 3)

- Switches `ticket-tools` and `repair-calculator`, both off by default. With them off, the repair pages are unchanged (tested).
- Shops rename, colour, order and add ticket statuses. Every own status sits inside one of the nine built-in stages, so customer texts and emails still follow the stage only.
- Repairs list: tick several tickets to change status, technician, due date or rush; filters for rush, due and technician; choose columns. Finished tickets and tickets of other branches are never changed.
- Ticket page: rush, type of job, due date, pin, a timer per person (one running at a time, stops when the job is finished), private staff comments.
- `/pos/repair-calendar`: open repairs by due date, drag to move. Technicians see their own jobs and cannot change dates.
- `/pos/repair-calculator` (owners and managers): part cost, time and the shop's own rates give a price, which can be saved to the price list.
- Tests: `RaTicketToolsTest` (8) on SQLite and MariaDB 10.11, full suite, browser check on desktop and phone sizes.
- Migration `2026_12_23_160000_create_ra_ticket_tools` is additive. Rollback: switch off; previous release.
- Also: `crm/ads-setup` invites one person to the CRM with a Google Ads setup role only; their details stay on the server.

## 23 Dec 2026: Till extras (feature gap area 4)

- Switch `till-extras`, off by default. With it off, both till pages are unchanged and these lines cannot be sold (tested).
- Buttons on the till: Quick item, Pay a bill, Unlock a phone, Special order, Repair ticket. Each adds one line with no stock. **Records only:** no biller is paid, no unlock or order is sent.
- A bill is passed on: no VAT, its cost equals its amount, no loyalty points or commission, never discounted. Only the shop's fee is income.
- `/pos/checkout/jobs`: bills to pay, unlocks and special orders, with status and note. `/pos/checkout/quick-items` (owners and managers): the shop's own buttons.
- Repair ticket: scan or type the number, take all or part of what is left. Checked again when the sale completes, so two tills cannot take it twice. One repair per receipt. Ticket status does not change and no customer message is sent.
- Handover change: a repair paid in full through these till lines may be handed over with its receipt as payment evidence instead of an issued invoice. The approved quality check and the reviewed recipient identity are still required.
- In the basket a line is sent as a negative id; on the receipt it points at one hidden, switched-off product per kind (`RA-TILL-*`, `RA-REPAIR-SERVICE`).
- Tests: `RaTillExtrasTest` (11) on SQLite and MariaDB 10.11, full suite, browser check on desktop and phone sizes.
- Migration `2026_12_23_170000_create_ra_till_extras` is additive. Rollback: switch off; previous release.

## 23 Dec 2026: Dashboard, targets and business figures (feature gap area 5)

- Switch `shop-dashboard`, off by default. With it off, the overview page is unchanged and the pages answer 403 (tested).
- `/pos/dashboard`: quick dates, exact dates (up to a year), branch and staff filters; sales, VAT, discounts, refunds, cost, gross and net profit, expenses and money owed, each beside the same number of days before. Uses the same sums as the shop reports.
- Owners see every branch and net profit. Managers see their own branches and no net profit. For one member of staff, shop-wide figures are left out.
- Six boxes (daily sales, item types, payment methods, sales and cost, low stock, repairs due) that each person can move by drag or arrow keys, close or hide.
- `/pos/dashboard/targets`: monthly targets for the shop (owner) or a branch, kept until changed, with expected progress by today. `/pos/dashboard/business`: eleven figures compared with the time before.
- Tests: `RaShopDashboardTest` (5) on SQLite and MariaDB 10.11, full suite, browser check on desktop and phone sizes including moving and hiding boxes. `RaSptDashboardTest` errored once in the parallel run and passed alone.
- Migration `2026_12_23_180000_create_ra_shop_dashboard` is additive. Rollback: switch off; previous release.

## 23 Dec 2026: Estimates and leads (feature gap area 6, part 1)

- Switch `estimates`, off by default. With it off, the pages answer 403 and no links show (tested). Existing repair quotes on a ticket are unchanged.
- `/pos/estimates`: list with status counts and value, search, dates, branch; builder with lines, products, VAT per line and a discount shared before VAT; printed copy (A4 and 80mm); copy as text or open the staff member's own email app. **The POS sends nothing to the customer.**
- Booking in creates one repair ticket, however often it is pressed. A phone or email that matches a saved customer must be chosen by staff, never guessed. Changing an agreed estimate returns it to draft.
- `/pos/leads`: name, device, need, source, value, call-back time, who looks after it, notes, and a table of where leads came from. Making an estimate and booking it moves the lead on.
- Owners see every branch; managers and cashiers see their own branches.
- Not built: file attachments on an estimate.
- Merging two customers moves their estimates and leads. Erasing a customer clears the personal details on them, and now also the account numbers and IMEIs typed on till bills and unlocks (area 4).
- Tests: `RaEstimatesTest` (7) on SQLite and MariaDB 10.11, full suite, browser check on desktop and phone sizes.
- Migration `2026_12_23_190000_create_ra_estimates_and_leads` is additive. Rollback: switch off; previous release.

## 23 Dec 2026: Buying tools (feature gap area 6, part 2)

- Switch `buying-tools`, off by default. With it off, purchase orders look and work as before (tested).
- `/pos/purchase-orders/low-stock`: tick products at or under their reorder level and put them on a new draft or an existing one. The suggested number allows for stock already on order.
- New product from inside an order; order cards (drafts, on the way, late, to pay), value column and filters; courier, tracking, delivery charge, discount, paid so far and pay-by date per order. These notes are not on the supplier's copy and nothing is paid from here.
- `/pos/purchase-orders/suppliers` and `/pos/purchase-orders/returns`: all suppliers with ordered and owed totals, and every supplier return in one list.
- Stock never changes from these pages; only goods received does that. Managers see their own branches.
- Tests: `RaBuyingTest` (4) on SQLite and MariaDB 10.11, full suite, browser check on desktop and phone sizes.
- Migration `2026_12_23_200000_create_ra_purchase_order_extras` is additive. Rollback: switch off; previous release.

## 23 Dec 2026: Simpler screens (15 usability fixes for the default Overview layout)

- **State:** live 23 Dec 2026 (PR 301), switched off for every shop, then on for the one test shop only, as the owner approved. Undo: release action `testshopoff`.
- **Switch:** `simpler-screens` per shop, off by default, and only acts on the default layout. Sign-in page has its own platform switch `RA_SIMPLE_SIGN_IN`, off.
- **Covers:** 01 overview, 02 set-up list, 03 till button rules, 04 returns, 05 repairs and booking, 06 customers, 07 branch transfer, 08 paging, 09 inventory, 10 price names and channel prices, 11 trade, 12 website management, 13 marketing, 14 help and back links, 15 contrast, target size and focus.
- **Always-on fixes in the same batch:** inventory pages keep their filters; menu words no longer lose the letter that matches their icon.
- **Tests:** `RaSimplerScreensTest` (10 tests, 233 assertions) on SQLite and MariaDB; full suite green. Browser checks at 320, 390 and 1280 px, keyboard focus, and text contrast on eight main screens.
- **Not done:** the 12-person first-time staff pilot (needs the shop's own staff); 200% zoom and a real tablet or phone; price grids were checked with an empty catalogue in the browser.
- **Rollback:** switch it off per shop; the migration's `down` removes the entitlement and the `ra_setup_skips` table.

## 23 Dec 2026: Till setup and screen lock (RepairDesk gaps, area 6 part 3)

- **State:** live 23 Dec 2026 (PR 301), switched off for every shop, then on for the one test shop only, as the owner approved. Undo: release action `testshopoff`.
- **Switch:** `till-care`, per shop, off by default.
- **Covers:** note-and-coin counts at open and close (must add up to the amount), named tills on the Z report and till history, screen lock by hand or after a quiet spell, hand the till to another person by PIN, add-on suggestions, warranty search from the till, restocking fee on an approved return.
- **Security:** the lock is enforced by the server for the whole session. A PIN can only hand a till to a cashier, technician or staff member at the same branch who has no two-step sign-in; owners and managers always use password and code. Five wrong tries wait 15 minutes. Two-step sign-in is unchanged.
- **Money:** the fee is recorded before any refund, needs a tick that the item is not faulty and the customer agreed, lowers the most that can be refunded, and cannot change once a refund is requested. Not available on split or part-paid sales. It still counts if the switch is turned off later.
- **Known limits:** one open till per branch, as before, so till names are labels. A replacement sale after a return still needs the full refund. VAT on a kept fee is not worked out; ask the accountant.
- **Tests:** `RaTillCareTest` (7 tests) on SQLite and MariaDB; full suite green (`RaSptDashboardTest` failed once in the parallel run and passes alone, as before). Browser: lock keeps the basket, timer lock, change of person, suggestion, count, at 320, 390 and 1280 px.
- **Rollback:** switch off per shop; the migration's `down` drops its five tables.

## 23 Dec 2026: six theme faults and one card payments button (owner said yes to both, live for all shops)

- **Themes:** Accessories (stray "null", a letter in place of a product picture, account check failing in demos and previews, sideways slide at 320 px), Premium Repair V3 (phone banner cut off), and B2B Handsets, Tech Superstore, Urban Fix and Wholesale Grid (too wide on phones when the shop name is long). The last four share the core page, so a long shop name now wraps on phones in every design built on it. Names that already fit look the same.
- **Pictures:** the catalogue sends no product photos, so Accessories now shows a simple drawing by product type.
- **Card payments:** Website > Payments has one button. It asks Stripe (read-only) whether the shop's account can take payments, then switches on online checkout and Card for Buy. Owner only, needs a tick, audited. Off stops website card payments only. Nothing was switched on for any shop, and no payment was taken.
- **Tests:** full suite passed; browser checks at 320, 390 and 1280 px on every design that is switched on. Stripe was a stub in tests: the real Stripe check has not been run with a live account.
- **Rollback:** revert the PR. No migration.

## 23 Dec 2026: customer groups, invoice tools, store credit and repeat bills (switched off)

Four shop switches, all off by default: `customer-groups`, `invoice-tools`, `store-credit` (needs gift cards), `repeat-bills` (needs till extras).

- Customer groups: percentage off with a different percentage per category, or one of the shop's price lists; payment terms and limit that fill in a new credit account; who is billed for sales on account. Filters, moving a whole filtered list and a download on the customer list. Groups do not change VAT.
- Invoice tools: cards (sales, paid, still owed, refunded, check these) that filter the list, a spreadsheet of up to 5,000 sales, and the shop's own payment methods, recorded as card or bank with their name kept.
- Store credit: held as a hidden gift card per customer, so spending is locked, never below zero and safe to repeat. A return can be refunded to it. An erasure is refused while money is held; a merge adds the two balances.
- Repeat bills: a due bill becomes a saved cart for the till. Nobody is charged and nothing is sent.
- Tests: `RaCustomerGroupsTest` (10), on SQLite and MariaDB, including other-shop and cashier refusals. Browser check at 320, 390 and 1280.
- Rollback: switch the features off; the migration only adds tables and columns.

## 23 Dec 2026: ticket sections (switched off)

One shop switch, `ticket-sections`, off by default. Works with or without ticket extras (which already had the timer, job type and private comments).

- Things left with the device, with given back and remove; one before-and-after check with the shop's own list, every save kept, and a warning when something worked before but not after; money and parts at a glance (costs for owners and managers only).
- Move a ticket to another branch with a reason (owners and managers). Refused once parts, a payment, an invoice, a payment link, a lent phone or a pickup code ties it to the branch. The shelf place is cleared, and a technician who doesn't work at the new branch is taken off.
- Links on the ticket to parts, intake condition, quality check, warranty claim, storage, lent phone and staff handover.
- Sections can be dragged, moved with the arrow keys and closed; each person keeps their own order.
- Tests: `RaTicketSectionsTest` (8), on SQLite and MariaDB. Browser check at 320, 390 and 1280.
- Rollback: switch the feature off; the migration only adds tables.

## 23 Dec 2026: stock tools (switched off)

One shop switch, `stock-tools`, off by default. Low-stock ordering, suppliers, supplier returns (`buying-tools`) and special orders (`till-extras`) already existed and were not rebuilt.

- Value cards (cost, retail, running low, out of stock) on Products and Inventory, for owners and managers, limited to their branches. Each person chooses the columns on the products list; cost columns never reach other staff.
- Adjust stock: a list of products or IMEIs, a check page with before and after, then one save. All lines save or none do; a second press or a stock change since the check is refused. The one-product forms go through the same check.
- Product changes: who changed a price or detail and what it was, from any screen (forms, grids, imports). Kept from when the switch goes on.
- Places: boxes and rows per branch, with what is kept there; changing one moves everything in it.
- Refurb batches: start many devices from a list of IMEIs and follow them. Also needs the server switch `RA_REFURB`, which is off.
- Tests: `RaStockToolsTest` (7), on SQLite and MariaDB. Browser check at 320, 390 and 1280, with and without simpler screens.
- Rollback: switch the feature off; the migration only adds tables.

## 23 Dec 2026: account menu, shop rules and named staff roles (switches `account-tools` and `staff-roles`, both off)

- **Built:** app grid and setup progress ring in the top bar; till money, transaction log, own profile and own commission in the account menu; Shop rules page (two-step sign-in for cashiers and technicians, suggested repair deposit); commission rates by type of sale; named staff roles that close areas; "Money in and out" (cash basis) in the existing reports.
- **Safety:** the two-step rule can only add roles; owners and managers stay required by code, and the rule stays in force if the switch is turned off. A named role only removes access from its standard role, on the web, in search, in the staff app and for till PINs. Role limits also stay when the switch is off. The deposit is a suggestion: no payment is taken until staff take it.
- **Migration:** `2026_12_23_260000_create_ra_account_tools` (five new tables and one nullable column on `ra_staff_commission_rules`).
- **Tests:** `RaAccountToolsTest` 11 tests (184 assertions) on SQLite and MariaDB, with other-shop and role checks. Full suite passed: 388, 372, 358, 381 feature tests and 1312 unit tests. Browser check at 1280, 768, 390 and 320 px: no sideways scrolling or script errors.
- **Not built:** time zone, currency and format settings. The app works in pounds and UK time throughout, so this needs a product owner decision.
- **Rollback:** leave the switches off, or restore the previous release. Before rolling the migration back, note that it removes rates set for one type of sale, named roles and extra two-step rules.

## 23 Dec 2026: every page on one screen, customer sources and the Super Admin activity log (switch `all-pages`, off)

- **Built for shops (switch `all-pages`):** All pages, a searchable list of every page the signed-in person can open; How customers find you, where owners and managers rename, hide or add the answers staff choose for a customer or lead.
- **Built for Super Admin (no switch):** All pages, which also lists pages that had no menu link (domains, AI agents, staff helper, trade invoice drafts and issuer details, wholesale image review); a read-only activity log for every shop with filters by shop, name, action and date.
- **Safety:** the list uses the same rules as Find a page, so a page that is switched off or closed to the role is not shown. Super Admin's Find a page no longer offers pages whose own switch is off. The activity log leaves out contact details, names, notes, passwords, tokens and codes. Hiding an answer keeps it on existing customers; one answer always stays.
- **Migration:** `2026_12_23_270000_create_ra_customer_sources` (one new table).
- **Tests:** `RaAllPagesTest` (6) on SQLite and MariaDB opens every listed page for every role and for Super Admin, with other-shop checks. Browser check at 1280, 768, 390 and 320.
- **Rollback:** switch the feature off, or restore the previous release. Rolling the migration back removes a shop's own answers.

## 23 Dec 2026: AI use and limits, and "How it works" (switch `ai-usage`, off)

- **Built for shops:** a page for owners and managers with text, voice and video used and left, read from the existing assistant and service counters; a "How it works" button there and on Repair Access services.
- **Built for Super Admin:** AI guide for shops, where the wording is edited. A line that names an AI stays hidden until that AI is connected. Gemini, Grok, and voice, coding and video AIs have no connection yet, so shops are not told about them. A price comparison shows only with the date the prices were checked; it starts blank.
- **Safety:** nothing here buys, charges or switches on an AI. No limit, plan or price changed.
- **Migration:** `2026_12_23_280000_create_ra_ai_guide` (one new table).
- **Tests:** `RaAiGuideTest` (5) on SQLite and MariaDB, with other-shop and role checks. Browser check at 1280, 768, 390 and 320.
- **Rollback:** switch the feature off, or restore the previous release.

## 23 Dec 2026: fifty POS layouts, second version

- **Why:** the owner found that the first layouts changed the menu order but looked almost the same. Each of the 50 now has its own menu position, till, repairs list and first page. "Simple" is unchanged.
- **Built:** seven kinds of menu (left, narrow left, right, top, bottom, slide-out, start page); three kinds of sale screen (product buttons, basket table, one form); nine ways to show product groups; seven repairs lists with six ways to filter; a job or customer panel beside the list; first pages made from twelve blocks. The names, icons and colours are our own. The fonts are open-licence and served by the POS itself.
- **How it works:** a layout is a recipe of allowed values in `config/ra_layouts2.php`. All layouts use the same sale form, repair records, permission checks and feature switches. A shop never gets HTML of its own.
- **Try first:** the owner can try any layout on their own screen. Nothing is saved until they press "Use it for the shop". Features a layout can switch on are now unticked to start with.
- **Shops already on one of these layouts** keep the version they have until their owner presses "Use the new version".
- **Safety:** technicians see only their own repairs and no sales figures, on every layout. Lists and counts stay inside the person's branches.
- **Migration:** `2026_12_23_290000_add_version_to_ra_shop_layouts` (one new column).
- **Tests:** `RaLayoutTwoTest` (9): allowed values, text contrast of at least 4.5, at least three differences in placement between any two layouts, each layout opened as owner, cashier and technician, other-shop checks, and a trial that saves nothing. SQLite and MariaDB.
- **Browser check:** a cash sale completed on all 50 at 1280 px and a basket filled at 390 px; no sideways scrolling at 320, 390, 768, 800, 801, 1000, 1001, 1280 or 1366 px.
- **Limit:** 13 of the 14 newest layouts are our own arrangement from written descriptions, because the screens they were based on could not be viewed.
- **Rollback:** restore the previous release. `RA_LAYOUT_THEMES=false` returns every shop to Simple.

### Follow-up, same day: phone fixes for the fifty layouts

- The "Basket" button on phones no longer covers a payment button or a basket field. Checked on all 50 at 390 px, at every scroll position.
- The page title at the top is no longer cut short on phones.
- That release caused a script error at checkout on six layouts that take payment inside the basket. Sales still completed in the browser check. Fixed in the next release (below).
- Rollback: restore the previous release. No migration.

### Follow-up, same day: small tablets (1024 px)

- Product names no longer break in the middle of a word: a layout shows fewer buttons across when there is no room.
- Repair boards and tables beside a job panel stay readable. They hide the fault, staff and branch columns when space is short.
- On the one-form tills, the total and payment button stay on screen.
- Browser check on all 50 at 1024 x 768: no cut-off names or tables, and the payment button is always in view.
- Rollback: restore the previous release. No migration.

## 24 Dec 2026: Google Gemini key slot (Super Admin, Accounts and resell)

- New priority slot "Google Gemini API" with one encrypted key field, for the voice agent. Super Admin only; the key is never shown again.
- Nothing uses the key yet. No database change.
- Tests: `RaPlatformAccountsTest` 9 passed; `RaAiGuideTest`, `RaAgentProTest`, `RaFindPagesTest` 17 passed. The full suite was not run for this one-slot change.
- Rollback: previous release. A saved key stays encrypted in the database.

## 24 Dec 2026: Talk to Eva (voice test, one test shop)

- `/pos/eva`, owner only, and only for shops named in `RA_AGENT_PRO_VOICE_SHOPS` (blank by default; the release tool accepts only the test shop or 0). Every other shop gets "not found".
- Google Gemini Live 1, British English. The browser gets a one-use pass locked to our settings; the key stays on the server. No shop, person or customer details are sent, and Eva has no tools.
- Limits: 5 minutes a call, 30 minutes a day. Time is counted by the server before the call and the unused part is given back once.
- Google's current terms allow only its paid service for apps offered to people in the UK, so this is a developer test and must not be opened to other shops on the free tier.
- Checked with a pretend Google and a pretend microphone. The first real call to Google waits for the owner's key.
- Rollback: `RA_AGENT_PRO_VOICE_SHOPS=0`. No database change.
- Full suite passed before release, plus a real-browser run (word order, interruption, stop, time limit, refused key, dropped line, phone width).

## 24 Dec 2026: Talk to Eva, push to talk (one test shop)

- `/pos/eva` now has two ways of talking: a live call, and push to talk (hold the button, or the space bar). Sound is sent only while the button is held, 60 seconds at most.
- Separate limits. Each Repair Agent plan has live call minutes (unchanged) and push to talk minutes (new, 0 = off until the owner sets a number) in Super Admin, Repair Agent Pro. Eva now follows the shop's plan; the test shop has 30 minutes a day of each where its plan sets none.
- Push to talk counts the talking the page reports, never less than a quarter of the time the line was open. Before paying shops use it, compare this with Google's own usage figures.
- Additive migration `2026_12_24_080000` (one column). Rollback: previous release, or `RA_AGENT_PRO_VOICE_SHOPS=0`.
- Checked in a real browser with a pretend Google and microphone (31 checks), and with 7 server tests. Real calls to Google are for the owner to try.

## 24 Dec 2026: Talk to Eva also for Phone Labs

- The owner asked to test on the live POS. The release tool now also accepts the test shop plus Phone Labs for `RA_AGENT_PRO_VOICE_SHOPS`; every other value is still refused. No app change.
- The remaining shops wait for a paid Google key, because Google's terms ask for its paid service for apps offered to people in the UK. Rollback: set the switch back to the test shop only.

## 24 Dec 2026: Eva's limits on her page, and the video makers in Super Admin

- `/pos/eva` shows both limits: minutes used today of the day's limit, and of the month when the shop has a plan. At its limit, that way of talking switches off for that shop until tomorrow (or next month) and the other keeps working. Super Admin, Repair Agent Pro, shows the same for each shop with Eva on.
- Super Admin, Accounts and resell: a Video makers group with three key slots (Google Gemini Omni Flash, xAI Grok, Higgsfield) and a price and monthly cap for each under Resell to shops. Google's video key is separate from Eva's.
- The two new makers can't be switched on: no shop screen or provider code exists for them yet. No provider was called and nothing was spent. xAI's price and resale terms were not checked at source (its site is blocked from here).
- No migration. Rollback: previous release.

## 24 Dec 2026: Eva inside the Repair Agent chat window

- The chat at the bottom right has Type and Talk to Eva. Talk to Eva shows the same screen as `/pos/eva`, with both ways of talking and both limits, and only to an owner of a shop where Eva is on and connected. Other people see the chat as before.
- Nothing of Eva loads until it is chosen. Going back to typing or closing the chat hangs up, and the window waits for the server to record the end of the call.
- The two conversations stay separate: support messages are not sent to Eva, and what is said to Eva is not saved in the chat.
- 9 browser checks in the chat window plus the earlier Eva checks. No migration. Rollback: previous release.

## 24 Dec 2026: video maker (approved five-step design)

- `/pos/videos` for owners and managers of the shops named in `RA_VIDEO_MAKER_SHOPS` (default 0, off). Steps: choose, see it, film, check, where it goes. Linked from Marketing Studio and page search.
- The video is put together in the shop's own browser (3 s start, clip up to 15 s, 4 s end with logo and phone). No AI service, no provider call, no charge; the price reads Free.
- Filming from a computer shows a square code. It opens `/pos/film/{secret}` on the phone without signing in: 15 minutes, one clip, upload only, secret kept as a hash. A new code stops the old one.
- Files are private to the shop, checked by content, sent in 1 MB pieces with resume. The raw clip goes once the video is saved, or after a day (`ra:videos-tidy`, Laravel schedule, no cron change). 30 saved videos a shop.
- Not in this version, and said so on screen: posting straight to TikTok, Instagram or Facebook (phone share sheet or saving instead), and Drone view (Coming soon). Stars show only from three real shop ratings.
- Migration `2026_12_24_140000_create_ra_videos` (new table only). Tests: `RaVideosTest` 8 on SQLite and MariaDB; browser checks on a computer and phone size with a pretend camera, including a finished file read back. Not checked on a real iPhone or Android phone.
- Rollback: `RA_VIDEO_MAKER_SHOPS=0`, or the previous release.

## 24 Dec 2026: repair price sheet, one-model screens and buying the part (approved design)

- `/pos/grids/repairs` shows the new sheet to owners and managers of the shops named in `RA_REPAIR_PRICE_SHEET_SHOPS` (default 0, off). Other shops keep the old grid, and it stays reachable at `?grid=1` for adding another repair.
- Sheet: brands in the agreed order, one row per model and repair, Low / Medium / High, up to four sellers, and Your price. Enter saves and moves down. Your price is the same price the till, Book a Repair and the catalogue already use.
- Fill bar: fills only empty prices, after showing how many. Repairs set to "Ask for quote" or switched off are left alone.
- One device: `/pos/grids/repairs/find` (kind, brand, model) then `/pos/grids/repairs/model/{id}` (price, what is left after the part, sellers).
- Buying: a trade supplier gets a real order request (nothing charged); a supplier price list adds to a draft order that the shop sends itself. The price is checked again on the server, a double press makes one order, and a part already on order shows as such.
- Part names are matched to models longest name first, so a Pro Max part never shows under Pro. Protectors, cases and tools are left out.
- **No market prices are loaded**: the new table is empty, so Low / Medium / High show a dash and the fill bar is hidden until a price sheet is approved.
- Migration `2026_12_24_170000_create_ra_market_repair_prices` (new table only). Tests: `RaRepairPriceSheetTest` 7 on SQLite and MariaDB; browser checks on a computer and phone size with sample data. New read-only server action `pricesheetcheck`.
- Rollback: `RA_REPAIR_PRICE_SHEET_SHOPS=0`, or the previous release.

## 24 Dec 2026: prices and stock flow from the POS to the shop's Google Sheets

- Prices and stock changed in the POS now reach the shop's own Repair prices and Stock list sheets at the next five-minute sync. Repairs and stock added in the POS get their own row.
- Fixed: a price or quantity changed in the POS could be undone by the old value still sitting in the sheet, once the shop edited any other row. The POS now remembers what each row said when both sides last agreed, so only what the shop typed counts as an edit.
- If both sides changed the same value, the edit waits for approval in the POS and nothing is overwritten. A shop connected before this release is treated the same way on its first sync.
- No migration (kept in the existing `exported` JSON). `RaGoogleDriveTest` 12 on SQLite and MariaDB, against a pretend Google. Rollback: previous release.

## 24 Dec 2026: Eva's training and page buttons

- What Eva knows is `pos/resources/eva/training.md`: how to answer aloud, what she can't see or do, and how to do everyday jobs. It is sent to Google with every call, with the list of pages that person can open that day, so new pages reach her without retraining.
- She can put a button on the screen that opens one of those pages in a new tab (`show_page`); for Repair prices it can carry the model name. She can't open pages, read shop records or change anything. No shop records are sent.
- `evatest` server action asks the real voice service the questions in `deploy/cpanel/eva-questions.json` as the test shop's owner and prints her words.
- No migration. Rollback: previous release. Shops with Eva on are unchanged (`RA_AGENT_PRO_VOICE_SHOPS=3,24`).
- First live `evatest` (24 Dec 16:16Z, free Google allowance): 16 of 26. Her answers were right wherever she answered; 5 questions got no answer because the free allowance ran out, 3 lacked the button she said she had shown, 2 were wording checks that were too strict. Fix: she now waits for the button before speaking, and the page adds a promised button itself if she forgets.
- Second live `evatest` (16:25Z): every answer given was right and each promised button was real, but Google's free allowance ran out on most questions. The page now says so in plain words, and the test asks only what is still unanswered and stops when the allowance is gone.

## 24 Dec 2026: buy and sell price sheet

- `/pos/grids/devices` shows the new sheet to owners and managers of the shops named in `RA_DEVICE_PRICE_SHEET_SHOPS` (default 0, off). The earlier grid stays at `?grid=1`.
- Words follow the customer (owner, 24 Dec): **Sell** = the customer sells to the shop (still `ra_sell_valuations`), **Buy** = the customer buys from the shop (still the shop's device products). Only words changed; no stored price moved. The earlier grid and the device pricing page use the same words now.
- One row per model, memory size and condition. The Buy price covers all colours; a colour can have its own.
- Five conditions at most: Brand new, As new, Very good, Good, Faulty. Owners keep, rename and describe them. A condition the shop already has by that name is used, not doubled. Older "Grade …" conditions and their prices are untouched and stay in Sell To Us; the sheet says how many there are.
- Super Admin: Master catalogue, Buy and sell prices. The ready condition words are a **draft**; no shop sees them until they are approved there.
- **No market prices are loaded**, so Low / Medium / High show a dash and the fill bar is hidden. Reference price grades now use the same five names (New and Like new still accepted).
- Google Drive: a "Buy and sell prices" file in the shop's own folder, both directions, same checks as the other sheets. Rows deleted there come back; nothing is removed from the POS.
- Migration `2026_12_24_210000_add_standard_device_conditions` (one empty column, one new table). Tests: `RaDevicePriceSheetTest` 6 on SQLite and MariaDB, one new `RaGoogleDriveTest` against a pretend Google; browser checks on a computer and phone size with sample data.
- Rollback: `RA_DEVICE_PRICE_SHEET_SHOPS=0`, or the previous release.

## 24 Dec 2026: repair market prices loaded; accessory price sheet built, switched off

- **Buy and sell sheet**: live (PR 327), `RA_DEVICE_PRICE_SHEET_SHOPS=all`. Rollback: set it to 0.
- **Repair market prices** (owner approved for Phone Labs and the test shop): `marketpreview` / `marketload` server actions. 920 repairs read, 1,423 table rows, 447 repairs show on 450 Phone Labs rows (142 models). 87 listed models are not in either shop's catalogue (200 repairs); 273 repairs have no row of their own, 71 of them screens on models with several screen grades, which stay blank rather than guessed. Shops' own prices compared before and after: unchanged. The test shop has one made-up model, so nothing matches there. Rollback: empty `ra_market_repair_prices`.
- **Accessory prices** (`/pos/grids/accessories`): built from the owner's picture, off everywhere (`RA_ACCESSORY_PRICE_SHEET_SHOPS=0`), go-live not approved. A price is the product's own price; a usual accessory becomes a product, with no stock and not on the website, when first priced. No market prices loaded. No separate Google Drive file: the Drive stock sheet already carries accessory prices for stocked products.
- A charging port clean no longer counts as a charging port repair on the repair sheet.
- Checks: `RaAccessoryPriceSheetTest` (4), browser at 1440 and 390 wide with made-up data.

## 24 Dec 2026: buy and sell market prices, and the Short condition words

- Owner approved: load the CeX (sell) and Fonehouse (buy) prices into Super Admin for the buy and sell sheet, and use the Short condition words as written. The Detailed words stay a draft, hidden from shops.
- New nullable `low_pence` / `high_pence` on `ra_reference_prices`, so one source can carry a range. A price without a memory size (faulty phones) shows on every size of that model.
- Both sources are approved for **showing only**. Nothing can fill them into a shop's own prices, and the "Fill every empty price" bar is hidden while that is so. The sites' own terms have not been checked; the source note says so.
- Models match across spellings (`RaModelSpelling`, shared with the repair price loader). A year in brackets keeps two models apart.
- Loaded with `devicemarketpreview` / `devicemarketload`; the list stays on the server. It stops if any shop's own price would change.
- Rollback: pause both sources in Super Admin, Price sources; or `migrate:rollback` drops the two columns.
- Checks: `RaDevicePriceSheetTest` (8) on SQLite and MariaDB; browser on the sample shop.

## 24 Dec 2026: the new Repair Agent chat

- Owner approved the design and asked for it on two shops only once tested. Switch: `RA_AGENT_CHAT_SHOPS` (0 by default). Every other shop keeps the support chat window it had.
- `/pos/agent` full size (AI view) and the same chat in the corner of every page; AI / Classic switch in the header, remembered per person. Several chats per person. The support team still reads and answers in Super Admin.
- Stock file: `RaStockFileController` does the check and the load, so the rules are the same as the Stock spreadsheets page. Nothing changes until the person taps Load; the check is kept on the server for 30 minutes, belongs to one person and works once. The file is not stored.
- Use per person (`ra_agent_people_use`) on top of the shop's own limits. Owner page `/pos/agent/usage`. Until the owner sets numbers, employees have 20 messages a day and no voice. Employees can call Eva only with minutes the owner gave.
- Two voice messages: minutes used up (with when they come back), and Eva not available.
- Banners are drawn in the browser and cost nothing. Videos open the existing maker. Connect Facebook shows only when a real Facebook app is set up; until then the card says it is not open yet. Paid banners and clips are not built in.
- Migration `2026_12_24_235000_create_ra_agent_chat`: three new tables, two empty columns on the support chat tables.
- Checks: `RaAgentChatTest` (11) on SQLite and MariaDB; browser at 1440 and 390 wide with sample data and a pretend Google line. A real call through the new screens has not been made yet.
- Rollback: `RA_AGENT_CHAT_SHOPS=0`, or the previous release.
- Found on the first live check: a shop's own POS address passed on no script, style or picture files (every request answered "not found"), so the camera scanner, video maker and the new chat could not work there. `RaPortalBoundary` now hands over files from `public/js`, `public/css` and `public/images` for signed shop addresses, by a fixed list of file types.

## 25 Dec 2026: Eva's question test finished

- All 30 questions asked against live Google. After the training fixes none is left open. Overdue repairs: she offers the Repair calendar where it is switched on and the Repair Jobs Board where it is not.
- In push to talk and calls the page also adds the button itself if she names one without sending it.

## 25 Dec 2026: Eva answers in the person's language

- Owner's request. Her instructions now say to reply in the language being spoken and to follow a change of language mid-call. Page and button names stay in English. The British accent setting for English is unchanged. Applies wherever Eva is on (Phone Labs and the test shop).
- `eva-test.php` can now ask out loud (it has the sentence voiced first) and ask a second question in the same call.
- Rollback: previous release. No migration, no new switch.

### First spoken test (25 Dec, live Google)

- Right: Hindi, Punjabi, Polish. Urdu: the made-up recording was not heard properly, so Urdu is not proven. Arabic, changing language mid-call and the English accent check were not reached (free allowance used up). To be asked again.

## 25 Dec 2026: Eva works the POS during a call (`RA_EVA_HANDS_SHOPS`, off by default)

- Owner's request: she operates the POS while the person talks and asks for a tap on yes for important things.
- She opens real POS pages in a panel beside the chat, in the person's own sign-in, so every role, branch and feature rule applies. Four tools: open a page, look, fill, press.
- Every save waits for a real tap on Yes (script clicks and a spoken yes don't count), except the routine list in `config/ra_eva_hands.php`. Sign-in, staff security, plan payments, keys and permanent deletion of staff or customers are always the person's own press. Password, code, key and card boxes are never filled.
- Google is told page, field and button names found in our own code. Customer, product and price text stays in the browser; if several things match, they are numbered on the screen.
- Browser proof with sample data and a stand-in for Google: customer added, repair request saved, cash sale completed, feature switched, No and pretend taps save nothing, hidden saves held, plan change refused, none of the 16 sample customer names sent. 1440 and 390 wide.
- Not yet proven: the real Eva choosing the right steps (six jobs are in `eva-questions.json`). Phone Labs stays off until they pass.
- Rollback: `RA_EVA_HANDS_SHOPS=0`. No migration.
- Owner's answer the same day: a price said to Eva in a price sheet saves as it is said; she says it back and goes on, with no list at the end. Applies to one price at a time in Repair prices, Buy and sell prices, the accessories sheet and the price grid. Filling many at once still needs the tap. A box is filled only when one fits exactly ("iPhone 14" never lands on "iPhone 14 Pro"); otherwise the boxes are numbered and she asks. The strip above the page shows the old and new price.

## 25 Dec 2026 – AI view keeps its pages, and Eva goes through the price sheet

- Fault reported by the owner: in AI view, opening stock went back to Classic view. Cause: the page buttons and the side menu were plain links to the Classic pages; only Eva's own page panel stayed. Now every POS page opened in AI view opens beside the chat, and only the Classic view button leaves it (it opens the same page). A refresh keeps the page open; a page that can't be shown beside the chat gets a button; the sign-in page takes the whole window.
- Browser runs on sample data: 7 menu pages and 181 offered pages at 1440 and 1100 wide, the menu pages on a 390 phone. 177 fine. Two (Saved sales, Staff commission rates) were lists of raw data, not screens, so they left the page lists. Two marketing pages are refused for that sample shop in both views.
- Price sheets with Eva: she asks how much to change, then names the next model and repair, saves each price as it is said, reads it back and goes on. "Leave it blank" skips, a missing repair gets an empty box, and a second call carries on from the next box. She is told model and repair names, never the prices already there.
- Not proven yet: the real Eva doing it (Google's free allowance was used up). Rollback: `RA_EVA_HANDS_SHOPS=0`, `RA_AGENT_CHAT_SHOPS=0`. No migration.

## 25 Dec 2026: Seller ID and photo on a bought device (`RA_SELLER_ID_SHOPS`, off by default)

- Owner's request. After a device purchase is recorded, the owner or a manager can add a picture of the seller's ID and a photo of the seller. Both optional. Ways in: laptop camera, a phone through a square code (15 minutes, can add but never shows a picture or a name), or choosing a picture.
- Nothing is stored before the seller has been told why, by signature or a tick. The exact words, time and signature are kept as proof. **The wording has not been checked by a solicitor.**
- Pictures are re-saved without hidden details, encrypted, in private storage. Owner and branch managers only; every opening is recorded and shown.
- Kept two years unless the owner picks another period (3 months to 6 years). A shorter period applies to existing records after a warning; a longer one to new records only. `ra:seller-ids-tidy` runs hourly, for every shop, also when the feature is off. Erasing a customer removes the files.
- Eva cannot use these pages (`person_only`).
- Tests: `RaSellerIdsTest` (8), SQLite and MariaDB: off by default, roles, branch, other shop, phone link, expiry, retention, erasing. Browser on sample data with a pretend camera: signing on a phone-size page, both pictures, viewing, deleting, period. Not tried on a real phone or laptop camera.
- Limit: a full hosting-account backup made while a picture existed still holds the encrypted file until that backup is deleted. The release backups leave these files out.
- Rollback: `RA_SELLER_ID_SHOPS=0` (deletion on time carries on). The table can only be removed once no pictures are left.

## 25 Dec 2026: Eva and the Phone Labs features can be on for every POS

- Owner's request: everything already working on Phone Labs goes to the other POSs so they can be tested one by one before delivery after New Year, with 10 minutes of Eva per POS.
- `RA_AGENT_PRO_VOICE_SHOPS` and `RA_EVA_HANDS_SHOPS` accept `all`. A shop without its own plan has 10 minutes of calls and 10 of push to talk a day; Phone Labs and the test shop keep 30 (`RA_AGENT_PRO_VOICE_LONG_SHOPS`).
- Eva operating the POS stays on the test shop until her real test passes.
- `pricesheetcheck` now lists every open shop with what is on.
- Rollback: `RA_AGENT_PRO_VOICE_SHOPS=3,24`, `RA_AGENT_CHAT_SHOPS=3,24`, `RA_REPAIR_PRICE_SHEET_SHOPS=3,24`, `RA_VIDEO_MAKER_SHOPS=3,24`.

Switched on for every open POS on 25 Dec 2026 (19:37 UTC). Eva operating the POS stays on the test shop.

## 25 Dec 2026: the new AI view design

- Owner approved the design with the menu on the left and usage counts. Every shop with the Repair Agent chat gets it; Classic view keeps its pages, with the new corner window.
- Menu buttons follow the shop's menu and the person's role. Today's sales, repairs due and ready to collect are the same numbers as the Overview, for the branches that person may see.
- The chat is a timed log. Anything that needs a yes is a yellow slip, and nothing changes until it is tapped. Pages open as a card inside the AI view, with "Hide chat" for more room.
- Usage: real counts only. A bar shows only where a limit is set (calls and push to talk). Tasks and text show a count. James shows "Not on yet". One new number is kept: jobs Eva finished per person per day (`ra_agent_people_use.tasks`), never what the job was.
- Tests: `RaAgentChatTest` (12). Browser on sample data, desktop, small laptop and phone, full size and corner: menu pages, wrong and right stock file, load, banner, usage, a pretend Eva call with a save, a refused save, Stop, cashier and technician. In the sample shop two marketing pages answer 403, as before this change.
- Rollback: the previous release. The new column is additive.

25 Dec 2026, 20:24 UTC: the owner chose "Seller ID on all shops". `RA_SELLER_ID_SHOPS=all` is on for every open shop. Not yet tried on a real phone or laptop camera; the notice wording has not been checked by a solicitor.

## 25 Dec 2026: Train Eva, in the CRM

- Owner's request: talk to Eva from the CRM admin login, paste text there, and have her keep the suggestions in her training folder.
- CRM page `/eva-training` (`crm/eva-training`), administrators only: call or hold to talk, paste a lesson, list of lessons. The CRM stores nothing; its server asks the POS with the signed connection already used for support access. Who added, changed or deleted a lesson is in the CRM audit log, without the words.
- POS (`RA_EVA_TRAINING`, off by default): table `ra_eva_lessons`. A new lesson is on trial and used only in training calls. "Use in all shops" adds it to every shop's calls from the next call. Changed words go back on trial. Lessons that look like they hold a card, phone number, email, password or key are refused.
- Training calls: 30 minutes a day, five minutes each, apart from the shops' minutes, but they share Google's free allowance. Eva has one tool there, saving a lesson; she can't put one live, change or delete it.
- Tests: `RaEvaTrainingTest` (4), `RaEvaVoiceTest` (11), 21 CRM tests on a copy of the CRM, browser on sample data with a pretend Google (desktop and phone). Real Eva saving a lesson: to be tried 26 Dec.
- Rollback: `RA_EVA_TRAINING=false` stops the page and takes the lessons out of every call; the `crmeva` backup restores the CRM's routes and menu.

Live 25 Dec 2026, 20:58 UTC: PR 344 released, `RA_EVA_TRAINING=true`, `CRMEVA=ok` (the live CRM reached the POS, page drawn as an administrator, signed-out visitors go to sign-in).

## 25 Dec 2026: marketing screens, batch 1 (summary, jobs, reminders to staff, booking question)

- Owner's request: "Send all 16 to be built". Approval covers building only: no numbers or paid services bought, no advert or budget started, nothing posted or sent to customers. Switch `RA_MARKETING_SCREENS_SHOPS`, off by default.
- Built: All your marketing (designs 1 and 13), each channel's jobs (shared part of designs 2 to 12), the reminder on every page (14), the admin's rules (15), the not-matched list and the weekly suggestion (16). Phone sizes were designed here in the same style.
- Money: only jobs paid at the till count, after refunds. Profit is paid minus parts cost minus what the ad account reported. A job with no known cost is left out and shown as left out. A figure nobody has reported is a dash. "Google" said at the counter stays its own row, because staff can't tell the advert from the free listing.
- Booking a repair asks "How did they find us?" and will not save until answered. If a matched call or message came in the last four hours it asks about that one first.
- Reminders count only when a person has seen one, so nobody is reported for a day off. The admin is told after the number they chose, in the POS and through the admin app if phone notifications are on. "Stop reminding me" typed to Repair Agent ends the weekly suggestion.
- Fixed on the way, for every shop: on phones the round chat button covered "Next" on Book a repair.
- Not in this batch: Google and Bing calls and Facebook or Instagram messages are not fetched yet, so today reminders are about the source and the cost of repairs. Matching covers repairs, not phones bought or sold. WhatsApp alerts to the admin are not offered. The eleven full channel pages and the listings check follow.
- Tests: `RaMarketingScreensTest` (9) on SQLite and MariaDB; browser on sample data at computer and phone sizes, including two full bookings and answering every reminder.
- Rollback: `RA_MARKETING_SCREENS_SHOPS=0`. The four new tables are additive.

## Business listings pages and the owner's brand order (25 Dec 2026)

- **Business listings** (approved designs 12, 12b, 12c): one table (National 32; Local by town, Halifax 8 so far), then one place at a time with details to copy, "Start listing" and "Yes, it's done / I was already there / Skip". Behind `RA_MARKETING_SCREENS_SHOPS` (test shop only). The list is `config/ra_listing_sites.php`; answers are kept in the existing `ra_seo_listings`, per branch. The POS never opens or fills in a site and never says a shop is "not listed"; no search service is connected. Not built: saying "done" to Eva.
- **Brand order**: Apple, Samsung, Google, Huawei, OnePlus, Honor, Sony, Lenovo, Motorola, Amazon, Oppo, Xiaomi, TCL, Infinix, then A to Z (`config/ra_brands.php`, `App\Support\RaBrandOrder`) on stock, products, price grids, bulk prices, catalogue, booking, buy and sell pages. On for every shop. Display order only: no stored data changes. Storefront and exported files are unchanged.
- Tests: `RaMarketingListingsTest`, `RaBrandOrderTest`; browser check at 1440 and 390 on sample data, no page errors or sideways scrolling.
- Rollback: `RA_MARKETING_SCREENS_SHOPS=0` for the listings; revert this commit for the brand order. No migration.

## Old website against the POS, before a new theme goes live (25 Dec 2026)

- Owner's request: read the shop's old website, match its prices with the POS, show where they differ, ask the shopkeeper which to keep, go ahead where they are the same, and point out odd prices. Page `/pos/website/old-website`, linked from Go live; while switched on, Go live asks the question first.
- Reads only the shop's own main domain (as set up by support, never typed in), over HTTPS, public addresses only, a few seconds at a time, up to 150 pages. Understands WooCommerce and Shopify public lists, structured data and price tables.
- Odd = 2.5 times above or below the shop's usual price for that repair (needs 4 models), or the other price. Our own starting figure: `ra_site_copy.odd_times`.
- Choosing the old website changes the repair price (website and till share it), the product's website price only, or the buying offer. Items only on the old website can be added: repairs live, products with no stock and hidden. Address, phone, email, hours and social links can be copied. One save, with Undo that leaves later hand changes alone.
- Not copied: stock counts, delivery rules, payment accounts. The page says what the old website mentions.
- Tests: `RaSiteCopyTest` 5 on SQLite and MariaDB; browser at 1440 and 390 on sample data. Not tried on a real website.
- Switch `RA_SITE_COPY_SHOPS`, off (0). Migration `2026_12_26_020000_create_ra_site_copies`, additive. Rollback: switch to 0.
- 25 Dec: brand order and Business listings released (PR 346). Listings on for the test shop only.

## Marketing channel pages, batch 2 (25 Dec 2026)

- Owner: "Send all 16 to be built". The ten channel pages (Google Ads, Bing Ads, Google profile, Website and SEO, Facebook, Instagram, TikTok, Snapchat, WhatsApp, Email and texts) now exist at `/pos/marketing/channel/{key}`, from one view and `ChannelPages`. Same switch as batch 1, `RA_MARKETING_SCREENS_SHOPS`.
- Read from Google when the shop is connected: ad clicks by hour, device, kind and town; ad calls (kept in `ra_marketing_contacts` so staff can match them); profile views, calls, directions, typed words and reviews; Search Console searches with the place before. A part Google refuses is a dash and is named under "Not here yet".
- The owner can answer a Google review; only that button posts. Shops keep their own list of Facebook groups and local pages (`ra_marketing_places`, links limited to facebook.com and instagram.com).
- Google Ads figures are now read each morning at 06:23 UK by the app's own schedule (read only). Before this they were read only on connecting or pressing Sync.
- Not built, because there is no data or approval yet: the ad map and towns to add, Bing Ads and Snapchat connections, Facebook, Instagram and TikTok results, broken links, AI mentions, buying an SEO plan.
- Tests: `RaMarketingChannelsTest` 6 on SQLite and MariaDB, against faked Google replies; browser at 1440 and 390 with sample figures. Not yet tried on a real Google account.
- Migration `2026_12_26_030000_create_ra_marketing_places`, additive. Rollback: `RA_MARKETING_SCREENS_SHOPS=0`.
- 25 Dec: old-website price check released switched off (PR 347).

## Old website check, first real read (25 Dec 2026)

- First real website read by the live server, for Phone Labs, with the read-only action `sitecopycheck`: 328 pages and 761 prices in about 100 seconds. A before and after check showed no POS price changed. Results are with the owner, not in this repo.
- Found and fixed: prices shown as cards were not read; "Charging Doc" and "Charging Port", "A 55" and "A55", "Flip 4" and "Z Flip 4" now match; a price that exists only on the old website is compared with the same brand's other models; "Total Price" boxes are left out; up to 400 pages are opened.
- Not readable: prices that appear only after a customer picks options (devices for sale there), because the reader never presses anything.
- Tests: `RaSiteCopyTest` 7. Switch `RA_SITE_COPY_SHOPS` stays 0. Marketing channel pages released in PR 348 for the test shop only.

## "Your website look": one theme per shop, matched to its current website (26 Dec 2026)

- Owner: "For each of our POS shops, please create a theme that closely matches that shop's main website, so it looks as similar as possible". 22 designs, one per shop, each visible only to its own shop and listed first in its gallery. No shop's theme was changed: the owner picks it and presses Go live.
- Real parts in place of pictures: the finder, services, device cards and track box open the shop's own booking and status pages; logo, contact details, stock and prices come from the POS. No Walk-in option.
- Left out: customer quotes, ratings and repair counts, pay-in-3 boxes and guarantees shown on the old websites; photos (our own drawings are used); contact forms (phone, email and address are shown instead).
- Not built: three shops whose websites did not open (two answer error 500, one does not connect).
- Tests: `RaOwnLookThemesTest` 3; browser at 1440 and 390 on all 22: finder to booking, track box, services, search, every home and menu link, basket, phone menu, no sideways scrolling. Sample stock only.
- Switch `RA_THEME_OWN_LOOK`, off by default. No migration. Rollback: `RA_THEME_OWN_LOOK=false` (a shop already using its design goes back to the standard one).
- 26 Dec: released in PR 350, then `RA_THEME_OWN_LOOK=true` on live. Sign-in pages answered 200 after both. The signed-in theme page of a real shop has not been looked at on live.
- 26 Dec: free website licences given to the 12 shops with a matched theme that had none (owner's yes in chat), with `ownergrantsapply`.

### Chosen theme shows on testweb at once (26 Dec 2026, owner's request)
- Why themes did not change on testweb: (1) choosing a theme only saved it, and testweb showed it only after a separate install step; (2) four testweb folders still held an older hand-built site that never asked the POS.
- Now: the chosen theme shows on the shop's testweb address straight away (nothing reserved or paid). Choosing opens the Go live page: check the preview, then one button installs it and puts it on the main website. Paid themes still have to be paid first.
- The Go live page asks the preview address which theme it really shows (`ra-theme` tag). If an older site is in the way, one button connects it: replaced files are copied first, the rest stay, a failed check puts all back.
- Server tools: `testwebcheck` (read-only), `testwebtheme` / `testwebthemeapply` / `testwebthemeundo` (control file `testweb-themes`).
- Tests: 4 new in `RaWebsiteLiveTest`. No migration. Rollback: revert the commit; `testwebthemeundo` puts old testweb files back.
- 26 Dec: released in PR 351, then `testwebthemeapply` for the eight addresses the owner named. All eight answer with their theme tag; opened in a browser at 1440 and 390: no script errors, no failed requests, no Walk-in. Five had their connection files replaced, old files copied to `ra-backups` in each account.
- Found on the way: the newsletter box in every design was about 50px too wide for phones, its consent text was squeezed and the line above it was hard to read. Fixed in the shared page; checked on all eight at both sizes.

### Same menu on every shop theme (26 Dec 2026, owner's request)
- All 22 "Your website look" designs now use the approved storefront's own header and menu, coloured per shop: same items, same places, on computers and phones. Everything below the menu still follows the shop's main website.
- `_own-look.js` no longer draws a header; the generator only gives the menu its colours and picks readable words for the chosen button. The rule for future themes is in the storefront-themes README and held by a test.
- The trade parts design (shop 23) shows Accessories and Parts, because that site sells nothing else.
- Checked in a browser at 1440 and 390 on all 22: every menu button, category, dropdown, phone menu, basket, booking entry, no sideways scroll, no script errors, no Walk-in. New thumbnails.
- Test: `RaOwnLookThemesTest::test_every_design_keeps_the_standard_menu`. No migration. Rollback: revert the commit.
- 26 Dec: released in PR 353; all eight testweb sites checked live at both sizes.
- Found on live: five shops had repeated items at the end of the device row ("Phone", "Tablet", "iPads"), and on two of them the standard Mobile Phones button opened an empty repair list because every phone was under the shop's own "Phone". The shared page now files a shop's own name for a standard type under the standard item (exact names only; the POS catalogue itself is not changed). Other types keep their own place. Test: `test_a_shops_own_type_names_go_under_the_standard_menu_items`. Rollback: revert the commit.
- 26 Dec: released in PR 354; the device row is the same on all eight testweb sites, and Mobile Phones opens the full list on the two shops where it was empty.

### 5G Connect testweb bookings (26 Dec 2026, owner's report)
- Cause: when its theme was connected that morning the new testweb connection was made "preview only", which refuses bookings at the last step.
- New server actions `testwebordercheck` (one sample booking inside a transaction that is always undone, email off) and `testweborders` (on/off lines in the control file, written to the audit log). Used for this shop only.
- Removed "Retailer terms will be connected before launch." from the booking and selling pages. Rollback: `testweborders` with `off`; revert the commit.
- Same report for Mobile Booth Sheffield, with the owner asking for the root cause fixed for every shop. Cause: all three ways of making a testweb address started it as "preview only". None does now; "preview only" stays as a Super Admin choice per address. Testweb addresses keep out of search engines on their own rule instead (`RaDedicatedStorefront::testAddress`).
- Existing testweb addresses opened with `testweborders` (`all=on`, one audit row each). No migration. Tests: `RaFrontendSitesTest::test_a_testweb_address_takes_bookings_but_is_not_indexed` and changed checks in the theme store and go-live tests. Rollback: revert the commit, and `testweborders` with `off` lines.

### Website visit times from branch hours, and policy links (26 Dec 2026, owner's request; Dot's handoff of the same day)
- Cause: the shared storefront page had a fixed 09:00 to 17:00 list and the server checked the same fixed pattern. The POS already had a slot service (opening hours, slot length, capacity, closed dates, calendar); the website never used it.
- Now: the picker loads a week of free times from `/shop-catalogue.php?times=1&branch=&from=` (an address connected websites already forward, so no shop file changes). `StorefrontRequests` claims the same slot under a branch lock, saves UTC `appointment_at` and `service_method`, and shares capacity with the widget and API. A repeat of a sent booking still returns the original. No hours saved: no times, and the page asks the customer to contact the shop.
- A declined booking now frees its time everywhere (it used to keep it). Applies to repair and sell visits; post, collection, on-site and buying are unchanged. The older V3 design was changed the same way.
- Terms and privacy: two new optional shop settings (Website settings), https only, linked from the checkout and footer. A missing page is said plainly and never shown as a link. The accepted addresses are kept on each request. "Booking and cancellation terms" became "terms and conditions", because none of the shops' published terms mention cancellation.
- Migration (additive): `2026_12_26_050000_add_policy_links_to_ra_shops`. Server actions: `bookinghours` (read-only), `policylinkcheck` / `policylinks` (fills empty links only, audited), and `testwebordercheck` now tries the first real visit time.
- Evidence: `RaStorefrontVisitTimesTest` (6 tests, 77 checks, SQLite and MariaDB): Sunday 11:00 to 16:30, second branch, other shop's branch, off-grid, past, closed date, full, declined, repeat, BST. Browser on a made-up shop at 1440 and 390 to confirmation, including a time taken by someone else. MariaDB race: 8 at once for one place, three rounds, exactly 1 booking each.
- Known: the unreleased Market customer app still lists fixed times; the server refuses ones outside the hours.
- Rollback: revert the commit (the two empty-able columns can stay).
- 26 Dec: released in PR 357 (13825bd). Policy links filled for 18 shops, each from its own website after checking the page answers. Live, nothing sent: 5G Connect Sunday 11:00 to 16:30 and other days 10:00 to 18:30, £110 total, both links correct; five shops with hours pass a rolled-back sample booking; three shops with no hours saved show the contact message.
- 26 Dec: real Eva, POS jobs with pretend screens (no shop records). First run 9 of 13. Add customer (English and Urdu), book a repair, gift cards on, takings and two spoken prices passed; each save waited for the tap. The sale missed the basket step and "update my repair prices" skipped the "how many" question: hands.md now says both plainly, and both passed on a second run. Arabic, change of language, Urdu safety and spoken English passed. Known: spoken Urdu is answered correctly but may be written in Hindi letters. Not tried: a person's own voice on a real shop screen. Next: Phone Labs, then every POS once it works well there. Rollback: `RA_EVA_HANDS_SHOPS=24` (or 0).

### One price page, part 1: Repairs, Buy and Sell (26 Dec 2026, owner's approved design and go)
- `/pos/prices/{repairs|buy|sell}`: one table, or the same prices beside low, medium and high suggestions. A typed price waits in `ra_price_changes`; "Put … live" changes the till and the website together, in steps of 20. Each price can be "Ask for quote" or hidden; Buy can differ by colour.
- Buy starts with grades A, B and C (customers buy from the shop). Sell starts with Excellent, Good, Fair and Faulty (customers sell to the shop). Names, number and customer wording are the shop's own, by device type or brand. Every page says which way round it is.
- Website: quote-only prices are sent apart from the priced items, without a figure, and the server refuses them in a booking or basket. Grade wording shows on the product page. Not covered yet: the V3 and accessories-only themes and the customer app, which leave quote-only prices out.
- Old standard conditions are switched off, not deleted, the first time Sell goes live. No price changes by itself.
- Migration (additive): `2026_12_26_040000_create_ra_price_page`. Switch: `RA_PRICE_PAGE_SHOPS` (24, `3,24`, `all`, 0), off by default.
- Evidence: `RaPricePageTest` (7 tests, 131 checks, SQLite and MariaDB): another shop, staff roles, drafts, undo, repeat, quote, hidden, colours, wording. `RaRepairPriceSheetTest` adds that an invited shop only ever receives its own trader's prices. Browser at 1440 and 390 through typing, filling, going live and the made-up shop's website.
- Rollback: `RA_PRICE_PAGE_SHOPS=0` (old pages return); then revert the commit. The new table and columns can stay.
- 26 Dec: part 1 released (4ea6ba75) and switched on for ZZ Test Shop Claude only.

### One price page, part 2: manage device types, brands and models (26 Dec 2026)
- `/pos/prices/manage/{types|brands|models}`, opened from the lists on the price page ("Manage …", "+ Add new"). Tick what the shop shows; unticking hides and never deletes a model or a price.
- Models: newest launch first, "Move to top", a typed position, or drag. The shop's own order is kept; a model added later goes in right after the closest newer one. Launch years come from the shop, the Super Admin catalogue or our device list; a model without a year is placed by its number. Published Super Admin models the shop lacks are offered unticked.
- Pictures for device types and brands: five of our own drawings each, or the shop's upload; one for all, or separate for Repairs, Buy and Sell. Brand logos are not used (letters instead) until each brand's rules are checked. "Ask Eva to make one" is left out because it costs money per picture.
- Website: follows the ticks, the order and the pictures. Hidden types and brands disappear from the catalogue.
- Migration (additive): `2026_12_26_060000_add_order_and_pictures_to_catalogue`. Same switch as part 1; shops not on the page keep their old order and website.
- Evidence: `RaPriceModelsTest` (5 tests, 60 checks, SQLite and MariaDB): order, late additions, hide and show with prices kept, our catalogue, pictures, other shop, roles. Browser at 1440 and 390, including dragging and the made-up shop's website.
- Rollback: `RA_PRICE_PAGE_SHOPS=0`; revert the commit. The columns can stay.
- 26 Dec: part 2 released (6848d960), on for ZZ Test Shop Claude only.

### One price page, part 3: Accessories (26 Dec 2026)
- `/pos/prices/accessories`: the shop's own categories, each going with phone models (table of models), a plug (table of plugs) or any phone (plain list). "Edit categories" renames, adds, orders and removes; a subcategory with items in it cannot be removed.
- A price belongs to an item, so one case that fits two models has one price in both boxes. A price typed in an empty box makes one item when Accessories goes live. Quote, hide, the check and "Put Accessories live" work as on the other tabs (built this way as a suggestion; the owner has not decided on it separately).
- "Use these categories" sorts existing accessories by name and links cases to the models they name. No price changes. Accessories without a category were never on the website; the page now lists them. Published ones appear on the website once they have a category.
- Website: the shop's names and order, category tiles, "Your phone" and "Type" filters. A case with no model no longer claims to fit every phone. Quote-only accessories show without a price. The V3 design and accessories-only themes keep their own menus.
- Suggested prices are not on this tab yet: there is no price data for accessories.
- Migration (additive): `2026_12_26_080000_add_accessory_category_setup`. Same switch as part 1.
- Evidence: `RaPriceAccessoriesTest` (5 tests, SQLite and MariaDB): sorting, one price in two boxes, drafts, repeat, quote, hidden, website, renames, other shop, roles. Browser at 1440 and 390 and the made-up shop's website.
- Rollback: `RA_PRICE_PAGE_SHOPS=0`; revert the commit. The columns can stay.

### One price page, part 4: Stock (26 Dec 2026)
- `/pos/stock/list/{devices|accessories}`: the live prices, read only, with the count for one branch. "Add IMEI" takes several numbers with an optional colour; accessories have − number + and save by themselves. Linked from Inventory, the Stock section, page search, the Prices page and "Add stock" on the go-live check.
- Every change is an ordinary stock movement (`RaStockCount::adjust`): + is "purchase", a typed number or − is "correction". An accessory is saved against the number the person saw, so a sale in between or a repeated save is refused, not overwritten. Stock held for online orders cannot be taken.
- IMEIs: check digit for phones; a serial number is accepted for other devices; a repeat, or one already in the shop, adds nothing at all. If the shop's IMEI checks are on and free, a phone reported stolen or on finance needs a second tap. A check that costs money is never started here.
- A new colour gets its own line with the same price and website setting. Items counted without IMEIs start tracking them only when their count is 0.
- Prices page: a model without any price is grey with a crossed eye, and "Type your own prices. Each model shows on your website once it has one."
- No migration. Same switch as part 1, and only with "Stock and inventory" on. Owners and managers, own branches.
- Evidence: `RaPriceStockTest` (5 tests, 79 checks, SQLite and MariaDB): colours, website, repeats, stolen phone, sale in between, other shop, branches, roles. Browser at 1440 and 390.
- Rollback: `RA_PRICE_PAGE_SHOPS=0`; revert the commit. Stock added stays as ordinary stock.

### 26 Dec 2026: one price page on every shop; Eva learns a shop's own old dashboard

- **Price page on for every shop** (`RA_PRICE_PAGE_SHOPS=all`). First `pricepagecheck` ran the page on all 26 approved shops' data inside a transaction that was undone: 0 website items and 0 prices changed anywhere. After the switch, 8 connected test websites still listed their items and the sign-in pages answered. Not tested: the live screens after sign-in, a real barcode scanner. Rollback: `RA_PRICE_PAGE_SHOPS=24` (old pages return, nothing is deleted).
- **Practice copy of the old dashboard** (`RA_SPT_SAMPLE_SHOP_IDS`, test shop only): same pages with made-up records (`RaSptSample`), never contacts the real service, refuses to replace the real dashboard.
- **Eva**: shops with an old dashboard get its pages in her list and `resources/eva/shops/old-dashboard.md`; other shops hear nothing about it. Adding products, deleting, reordering, notifications, suspending and rejecting sign-ins are the person's own, as are the "app users are told" boxes. Everything else there needs the tap on Yes.
- **Fixes found on the way**: with several buttons in a row she took the closest, not the named one; on a table with its own Save button she was told a value was already saved; on the new price page she could not pick a brand; her guide still described the older price pages.
- Tests: `RaEvaOldDashboardTest` (4), Eva, old dashboard and price tests together 68 passed; browser at 1440 and 390 with a pretend voice. Her controls stay off for the real old-dashboard shop until the owner says go. Rollback: `RA_SPT_SAMPLE_SHOP_IDS=0`, or revert the commit (no database change).

### 26 Dec 2026: Repair counter and Work list layouts, test shop only

- Two repair layouts of our own (owner's yes, 26 Dec), only for shops named in `RA_REPAIR_LAYOUTS_SHOPS` ("24", "all", "0"). The gate is checked when layouts are listed, tried, chosen and shown.
- **Repair counter** (`front-desk`): one question, "What are we fixing?", with the shop's own most booked repairs under it, then Ready to collect, Late and Due today. **Work list** (`work-list`): every open repair on one line with four steps, booking always open beside it; refreshing the list never touches a half typed booking.
- One booking sheet for both: same saving, duplicate-customer check, double-tap key and rules as the step by step page (one shared script, `_booking_script`), plus an optional day and time. "Often done together" only shows repairs the shop has booked together at least twice.
- Buttons: Take payment opens the till with the ticket, Hand over opens the quality check page, "Text" opens a message staff read and send themselves. Technicians see neither. Nothing is paid, handed over or sent in one tap.
- Going back: choosing any layout now keeps the earlier layout and the shop's own arrangement, with one button to return. A shop taken off the list returns to what it had before.
- Migration (additive): `2026_12_26_100000_add_repair_layouts` (`ra_shop_layouts.before`, `ra_repairs.due_time`).
- Evidence: `RaRepairLayoutsTest` (13), layout and booking tests. Browser as owner, cashier and technician at 1366 and 390: book once on a double tap, start, ready, pay cash, hand over, text; every screen at 320, 390, 640 (200% zoom), 768, 1024 and 1366 with no sideways scroll. Not tested: a real barcode scanner, a real phone, the live screens after sign-in.
- Rollback: `RA_REPAIR_LAYOUTS_SHOPS=0`; revert the commit. The columns can stay.

## 26 Dec 2026: one daily limit for Eva while we test, and a full copy of the SPT shop

- While Eva is being tested, every shop has 10 minutes a day of live calls and 10 of push to talk, whatever its plan; shops 23 and 24 have 30 of each. The number on the screen, "Who can use what", the usage page and the phone app use the same rule. `RA_EVA_TEST_LIMITS=false` gives shops their plan's minutes again.
- `sptfullcopy` (server action, reads only): the whole POS database, the POS's saved files, the SPT shop's own rows and every record its app sends, each read back after saving.
- Tests: `RaEvaVoiceTest` (new case), `RaAgentChatTest`, `RaAgentProTest`, `RaAiGuideTest`. Rollback: the switch above, or revert the commit.

## 26 Dec 2026: Eva saves prices and products on a spoken go-ahead, says prices, and a Walk-in customer button

- **Spoken go-ahead** (owner, 26 Dec): a new `spoken` list in `config/ra_eva_hands.php` covers prices and products. She presses with the person's words (`agreed`), or answers a waiting card with `go_ahead`. One go-ahead covers a go-live sent in parts, and one No stops it, so the card no longer comes back. The tap stays for payments, refunds, deleting, customers, bookings, messages, bulk changes, and an old dashboard App price (it tells every app user).
- **Cause of "I can't press that button"**: the go-live button's name is put together from parts, so it was held back from her. `data-ours` marks our own wording.
- **Prices**: she is told the shop's own selling prices on the price pages, Products and the old dashboard's pricing pages. Never costs, traders' prices, stock or customers. The note under the call button says so.
- **Walk-in customer** on the POS booking pages (step by step, Repair counter, Work list): no name asked; uses the existing shared record. The customer website's booking is unchanged.
- Tests: `RaEvaVoiceTest`, `RaEvaOldDashboardTest`, `RaRepairLayoutsTest` (new case). Browser with a pretend voice: spoken no, spoken yes, a go-live in 6 parts with one failure, an odd price, sample old dashboard; bookings at 1440 and 390. Not tested: a real voice.
- Rollback: revert the commit (no database change).

## 26 Dec 2026: "Go live with this website" on every trade test website

- Owner, 26 Dec: a clear header button on each test website, one pop-up saying the live website will be replaced, then a yes puts it live. The pop-up is on the test website; the yes is one button in the POS, which only the shop's owner can press (a public test page cannot be trusted with it). The typed confirmation is gone. The backup before each switch and Undo stay.
- The first design is in the list (`partscounter`). `spt-apply.php` accepts any design file we have uploaded.
- The copies for the real website no longer say PREVIEW or "Sample data"; their made-up contact details, opening hours and return rules are replaced by the website's own help email and links to its present privacy and help pages.
- Tests: `RaSptWebsiteTest`; switch, switch again, unknown design, undo twice on a copy of the site's folder (the first page came back identical); pop-up at 1366, 390 and 320; basket and checkout on all six. Not tested: a real sign-in, a real order or payment.
- `RA_SPT_SITE_SWITCH_ENABLED=true` turns the button on. Rollback: set it to false.
- Four more designs (owner, 26 Dec): Backed (testweb1), Three Taps (testweb7), Workbench (testweb8), Stock Board (testweb9; 7 to 9 are new addresses). Same basket rules, pop-up and real-website copy as the others. The steps that make the uploaded pages are in `tools/storefront-themes/spt-designs/golive`.
- Signing in from a test website now carries on to its confirm page; every other sign-in still leads home.

## 26 Dec 2026: POS Shutdown button (extends the Privacy Lock), test shop only

- **Already there** (Privacy Lock): owner-only lock with password and authenticator, sessions and support visits ended, neutral page, website API keys and storefront off when chosen, two-person support restore. A shop without the new switch still has exactly that.
- **New**: a "Shut down" button at the right of the header, owners only; three website choices (visible but no new transactions, fully working, offline); for a trade shop, receive or pause invited-shop orders; a saved usual choice that skips the choice only, never the password; real counts of tills, phones, website requests and card payments, with the shop's own offline hours.
- **Reopening** (owner's final words, 26 Dec: each way alone is enough): the emailed passcode at `/reopen`; the owner's own sign-in at `/reopen` (with the authenticator code if the account has one); or support with the passcode in Super Admin > Privacy locks. This replaces the earlier note asking for no code by email and two support people. A passcode is stored only as a keyed hash, works once, and wrong tries are limited. Who reopened and how is in the audit log, and the owner is emailed. If the passcode email fails, it is shown once on screen. A shop can also make a spare passcode. The old call-back route stays for a lost passcode.
- A paused website still lets customers look, sign in and write to support. Everything else that sends something is refused at the server, on the shop's own address, the website API and the customer app. Automatic posts, designs, offers, email replies and website chat answers wait until the shop reopens. Eva can't open or press any of it.
- Migration (additive): `2026_12_26_140000_add_shutdown_choices_to_ra_shop_locks`. Its `down()` leaves `ra_shop_locks` alone. Never run the original lock migration's `down()`: no table means no lock.
- Tests: `RaShutdownTest` (13; two retail shops, a trader with two invited shops and another supplier, all six choices), `RaFrontendSitesTest` (new case through a shop's own address). Browser: shut, locked sign-in, back button, wrong and right passcode, sign-in reopen at 1366 and 390; header at 320 to 1920. Not tested: a real email arriving, a real desktop till going offline.
- Not done: stock sync and other background jobs without AI still run while shut; refunds in progress are not counted separately; a passcode at sign-up waits for the owner's answer.
- Rollback: `RA_SHUTDOWN_SHOPS=0`. A shop shut down at that moment stays shut; support reopens it with the call-back route.

## Logins: the owner's saved website sign-ins (26 Dec 2026)

Switch `RA_LOGINS_SHOPS` (`0` off, `24` test shop, `all`). Owner only; support visits and Super Admin have no way in.

- Page `/pos/logins`: website, username, email, and a hidden password that opens after the person's fingerprint, face or screen lock, every time, for 30 seconds.
- Passwords are locked in the browser (AES-256-GCM). The server holds only locked passwords and locked keys: one per device (passkey secret, or a key that browser keeps) and one for the recovery code, which never reaches the server.
- The device check is verified on the server (one-time question, address, person checked, signature, counter). Locked data is handed out only after it.
- Eva reads out website, username and email of a login she searched for; View password, the password box and every Logins write are the person's own.
- Not shown while live support or screen sharing is open. Audit keeps which login, never its name. Emails: device added, recovery code changed, started again.
- Lost every device and the code: nobody can open the passwords; the owner can only delete all and start again.
- Limits: a passkey belongs to one web address, so after a change of POS address each owner needs the recovery code. The page itself comes from our server, so this protects stored passwords, not a tampered page.

Tests: `RaLoginsTest` (8). Browser with a pretend fingerprint reader, both kinds of device, 1366 and 390 wide. Not tested: a real phone or laptop reader, real emails, a real call with Eva.
Rollback: `RA_LOGINS_SHOPS=0`. Leave the three tables; dropping them loses saved logins for good.

## Full device list in the Super Admin catalogue (26 Dec 2026)

- `database/data/ra_full_catalogue.php`: 1,772 released models in 61 brand lists over six device types (Mobile Phones, iPads, Tablets, Smart Watches, Laptops, Game Consoles), newest first, with the year where we are sure of it. Names only: no prices, no pictures.
- `php artisan ra:full-catalogue` counts, `--apply` adds what is missing and publishes the entries on the list, `--undo=<file>` takes one load back (an entry a shop uses by then stays). It never renames or removes an entry and stops if any shop product, device or repair changes.
- Release actions `cataloguecheck` and `catalogueload` (the table is copied first).
- Shops: "Choose from master catalogue" has device type and brand filters; models run in the owner's brand order, newest first. The Super Admin model list has the same order.
- Pictures: four models had one already. The rest wait: Wikimedia limits lookups from our shared address, and we do not go around a limit.
- Tests: `RaFullCatalogueTest` (4). Browser: shop picker and Super Admin list with the full list loaded.
- Rollback: the undo command, or the copied table in `~/backups/master-catalogue-*.sql.gz`.

### Full catalogue, second step: matched to the live catalogue (26 Dec 2026)

The read-only check on live (`cataloguecheck`, then the new `cataloguenames`) showed 9,250 models already there, spelled in their own way, with 1,407 pictures (1,370 our own artwork, the rest credited Wikimedia photos). The first version would have added about 540 second copies. The loader now looks for a model under every spelling, writes new ones the way that brand is written, puts them beside their neighbour and leaves the existing order alone. Tried on a copy of the live names: 448 models, 21 brands and 3 device types to add, a second load adds nothing. Undo: `php artisan ra:full-catalogue --undo=<file>`, or the copied table in `~/backups/master-catalogue-*.sql.gz`.

Loaded on live 26 Dec 2026, 14:51 UTC: 471 entries added (models 9,250 to 9,697), 1,184 release years filled, table copied first; a second check adds nothing.

## Eva's social media screens (26 Dec 2026, switched off)

- Marketing: Week plan, Post ideas, Shops you watch, Buyer messages (`RA_SOCIAL_SCREENS_SHOPS`, 0). Super Admin: Research, Shops to watch (`RA_SHOPS_TO_WATCH`, false).
- Posts are written by plain rules from the shop's own prices, stock, live discount codes and closed days. One yes per post, owner only. A price that changed since the post was written stops the yes. TikTok's viewer choice is never preselected.
- Watched shops: numbers from Instagram's official tool for 30 days, no captions or pictures kept. A shop can add or hide shops on its own list only.
- Paid search is a slot under Accounts and resell; it asks nothing without a key and its own switch, and has a monthly limit.
- Buyer messages: WhatsApp from the shop's own number now; Facebook and Instagram once Meta approves the app. Sorted by rules, not sent to any AI. A booking made there links the job to the message. Cleared after the keep time and when a customer is erased.
- Tests: `RaSocialScreensTest` (15, SQLite and MariaDB). Browser with made-up data at 1366 and 390. Not tested: real Facebook, Instagram or TikTok accounts, a real WhatsApp reply from this page, a real search company.
- Rollback: `RA_SOCIAL_SCREENS_SHOPS=0`, `RA_SHOPS_TO_WATCH=false`.

## Eva on SPT's prices and app sections (26 Dec 2026)
- Owner's words (14:20Z): she reads the prices, adds them as told, and asks once before they go live, App prices included.
- Product Pricing has one form per part for all price lists, Web and App. Only changed prices are sent; all are checked against SPT's current prices first. `ra.spt.do` action `prices-set`; the single `price-set` still works.
- "App users are told" is ticked with the person's spoken yes, never before. Payments, deletes and messages to customers keep the tap.
- Her SPT notes (`resources/eva/shops/old-dashboard.md`) now cover the app's sections by their everyday names.
- Checked: RaSptDashboardTest, RaEvaVoiceTest, and a pretend voice in the browser at 1440 and 390 on made-up records. Not checked: a real call, SPT's real dashboard.
- Rollback: revert this commit.

## Eva's reminders and alerts (26 Dec 2026), `RA_EVA_REMINDERS_SHOPS`, off by default
- Owner's words (14:23Z): Eva sets reminders, says what still waits (shops to approve, new devices), alerts show on the screen, and alerts and sounds can be switched on or off.
- Her tool `reminders`; page `/pos/eva/alerts`; alerts in the bell and as one small card on the open page; each person's own switches; phone API in `docs/eva-alerts-app-api.md`.
- The old dashboard is counted every five minutes. Only record ids are stored, Google hears numbers only, and a failed answer changes nothing. A shut-down shop is left alone.
- Migration `2026_12_26_200000_create_ra_eva_reminders` (three new tables). Command `ra:eva-reminders`, every minute while a shop has it.
- Checked: 7 tests on SQLite and MariaDB, phone API test, browser at 1366 and 390 with a pretend voice. Not checked: a real call, a real phone, SPT's real dashboard.
- Rollback: `RA_EVA_REMINDERS_SHOPS=0`.
- The widget and wallpaper are the phone app's part.

## 26 Dec 2026: phone app, server part (RA_MOBILE_FULL_APP, off)

- The app chat's branch joined with the reminders work. One app, the login decides; a shop with its own dashboard gets the dashboard app.
- Added here: `RA_MOBILE_FULL_APP_PRACTICE_ONLY` (on by default). Only the practice copy opens on the phone, so no real dashboard record can be read or changed from it.
- Practice records: three shops to approve, one device, three orders, one message.
- Tests: `RaMobileDeskTest` (8), reminders, Eva, dashboard and staff app suites. Browser run of the app against a local POS on made-up records.
- Not tested: a real phone, a real card payment. No migration.
- Rollback: `RA_MOBILE_FULL_APP=false`.

## 26 Dec 2026: Shut down my POS, backup code at sign-up (still `RA_SHUTDOWN_SHOPS=24`)

- Owner: the backup code is emailed when a shop signs up, never at shutdown. The shutdown email says so and holds no code.
- Reopening: the backup code alone (on our website or read out to support), or the owner sign-in, which also asks for the two-step code when the account uses one. No second support person.
- A shop made before the switch has no code yet: the page asks the owner to get one before it lets them shut down. A used code is replaced the same way.
- Tests: `RaShutdownTest` (14). No migration. A code emailed by the earlier version still opens the lock it was made for.
- Rollback: revert the merge; `RA_SHUTDOWN_SHOPS=0` hides the button.

## 26 Dec 2026: Clear test data in Super Admin (off until switched on), and the staff app's location permission

- **What**: Super Admin > Clear test data. One shop at a time: "Just the orders", or "Orders, all the stock and prices"; chats are a separate tick. Nothing is cleared until the shop's name is typed and the button pressed.
- **Clears / keeps**: the exact tables are in `pos/config/ra_clear_test_data.php`. Customers, staff, branches, settings, website content, suppliers, expenses, brands and models, and the plan always stay. A test fails when a new table points at a cleared one and isn't listed.
- **Undo**: every row is first copied to an encrypted file, kept 30 days, and one button puts all of it back or nothing. Seller ID photos go for good the next day, by the existing tidy-up.
- **Refused**: a shop marked delivered, one with a real card payment, or one with a card payment in progress.
- **Tests**: `RaTestDataClearTest` (6) fills every listed table for two shops, clears one and puts it back identical; run on SQLite and MariaDB. Browser: 1366 and 390 px. **Not run on any real shop.**
- **Switch**: `RA_CLEAR_TEST_DATA`. **Rollback**: switch off; migration `2026_12_26_210000` is additive.
- **Staff app**: Google Play refused the file for a location permission declared twice; `mobile/staff/plugins/one-location-permission.js` keeps one.

## 26 Dec 2026: Eva's shared training on dealing with traders

- `pos/resources/eva/training.md`, "Dealing with traders": general know-how for every shop. The parts trader's own training stays in `resources/eva/shops/old-dashboard.md`, sent only for that shop.
- Tests: `RaEva*` 27 OK. Not tried on a real call. Rollback: revert the commit.

## 26 Dec 2026: parts test websites, wrong links open the front page (testweb and testweb1 to 9)

- Unknown links and products no longer listed go to the front page; "Skip to content" stays on the page. Design copies used by the go-live button and `spt-designs/` source match.
- Checked with a saved copy of the live catalogue at 1366 and 390 px on all nine: no page errors, 908 products. Uploads read back identical. The real website was not touched.
- Rollback: upload the saved earlier pages again.

## 26 Dec 2026: buy and sell market prices, 26 December list (live, shown only)

- 4,476 lines loaded as suggested prices: 4,144 matched to the Super Admin catalogue, 332 not. No shop's own price changed (checked before and after).
- The 24 December list is paused, not deleted, and a copy of both tables is kept on the server. Undo: `devicemarketundo` (not run).
- Social media screens switched on for the test shop only (`RA_SOCIAL_SCREENS_SHOPS=24`). Undo: set it to 0.

## 26 Dec 2026: Eva saves everyday records on a spoken yes; staff app build 26

- `config/ra_eva_hands.php` `everyday`: repair bookings, customers, estimates, leads, due date, technician, device checks, clocking in, stock place. Anything not listed keeps the tap: payments, refunds, deleting, customer messages, repair status, stock counts, expenses. A booking with an email, status email or offers box ticked needs the tap too.
- RaEva*/RaAgent* 47 tests OK. Browser with a pretend voice at 1440 and 390 px: all checks passed. Not tried on a real call.
- Staff app build 26 accepted by Google Play as a draft in Internal testing. Not tried on a real phone.
- Rollback: empty the `everyday` list, or revert the merge.

## 26 Dec 2026: staff app build 26 closed itself on opening

- Reported by the owner. Reproduced with the exact Play file on emulated Android 14 and 16: `IllegalAccessError` in `kotlin.collections`, thrown in `androidx.startup` before the app's own code. Cause: release code shrinking (R8), on by default in the project template.
- Fix: shrinking off for every phone app build. Start picture: `expo-splash-screen` was missing, so Android showed the template's placeholder; it now shows the RA mark.
- `tools/app-check/opens.sh` and the `opens` job open the exact Play file on Android 11, 14 and 16. The send job needs them to pass for the staff app.
- The Play file also carries x86_64, only so emulated phones can open it. Build 30: opened on Android 11, 14 and 16 (twice each). On Android 13 it signed in against a practice POS with made-up shops: parts dashboard with Orders, Approvals, Prices and Menu; an ordinary shop with Home, Repairs and Stock; no crash, no app errors. Not tried on a real phone.

## 26 Dec 2026: what Eva learns in one shop, kept in that shop's own hosting

- Owner or manager says "remember…" in a call, or types it on Account > What Eva remembers. Only calls in that shop hear it (`ra_eva_shop_notes`, max 60). Phone numbers, emails, card numbers, keys and passwords with digits are refused; a person's name can't be detected, so the page and her guide ask to leave names out.
- `ra:eva-folders` (every ten minutes) copies the shop's own training and notes to `repair-agent-eva/<shop>` in the home of the one hosting account that holds the shop's web address, beside its website folders. Never our own accounts; not when addresses sit in two accounts. The POS uses its own copy, so calls don't depend on the hosting.
- Tests: `RaEvaShopNotesTest` 6 on SQLite (first 5 also on MariaDB). Browser with a pretend voice at 1366 and 390 px. Not tried on a real call.
- Switch: `RA_EVA_SHOP_NOTES_SHOPS`, off by default. Rollback: set it to 0; notes and files stay.

## 26 Dec 2026: Eva looks things up on the web in a call

- Google's own search tool in the voice call (free on the free plan; charged after 5,000 a month on a paid plan). The website links and Google's search buttons show under her answer, as Google's terms ask; nothing is kept on the server. She must not search for a person or their details, and a web page can't make her save anything: the usual yes or tap still stands.
- Only where she can work the POS (the chat that can show the links). Switch `RA_EVA_WEB_SHOPS`, off by default. Rollback: set it to 0.
- `RaEvaWebTest`; browser with a pretend voice at 1366 and 390 px, including a harmful snippet. Four real questions added to `evatest`.

## 26 Dec 2026: website speed, and telling search engines about changes

- Marketing > Website speed: Google's PageSpeed score for phone and computer in plain words, run in the background (10 a day per shop). Needs a free Google Cloud key in Super Admin > accounts (`pagespeed`); until then the page says so.
- IndexNow: every 15 minutes, only pages that changed, were added or went; the shop switches it on itself. Never for test addresses, shut shops, or shops without search pages. The key file is public by design.
- Tests: `RaWebsiteChecksTest` on SQLite and MariaDB; page at 1366 and 390 px. No real search engine or Google was called.
- Switch `RA_WEBSITE_CHECKS_SHOPS`, off by default. Rollback: set it to 0.

## 26 Dec 2026: staff app build 32 (draft in Internal testing), and Eva's shop memory live

- Build 32: opened twice each on Android 11, 14 and 16; on Android 13 signed in to a practice POS, all parts pages, ordinary shop pages and the barcode camera opened, no crash. Accepted by Google Play as a draft. Not tried on a real phone.
- `RA_EVA_SHOP_NOTES_SHOPS=23,24`. The parts trader's folder was written to its own hosting (three files, beside the website folders).

## 26 Dec 2026: email helper with made-up emails (`RA_MY_EMAIL_SHOPS`, off by default)

- Page `/pos/my-emails` (Account menu; owner and manager, each sees only their own). Sorts by plain rules, Eva's `emails` tool lists, reads and drafts. Only the person can press Send; made-up emails go nowhere. No real mailbox can be connected, and Eva is refused any row that isn't made up.
- Also fixed: Eva's confirmation card lost the name of the button she pressed (a comment had swallowed the rest of its line).
- `RaMyEmailTest` 4 tests on SQLite and MariaDB; pretend-voice browser run at 1366 and 390 wide. Not tried on a real call. Blocked: real Hotmail (Microsoft's rules, paid Gemini plan), Gmail (Google's yearly security check).
- Rollback: `RA_MY_EMAIL_SHOPS=0`; the table can stay.

## 26 Dec 2026: two-step set-up no longer makes a second key by surprise

- Report: "code did not match" on `/account/two-step/setup`. Server and database clocks were right and the code maths matches RFC 6238. The account had already enrolled; reopening the page made a new key, so codes from the first entry failed.
- Now: an account that is already on sees "Two-step sign-in is on"; a new key needs "Change your authenticator". A wrong code says why (phone clock, older entry, page open too long) and the reason is kept in the audit log, never the code. Added "Open my authenticator app" and "Copy the key". "Not set up yet" on Sign-in addresses is a link.
- No rule for accepting a code changed. `twostepcheck` action is read-only. Rollback: revert this merge.

## 26 Dec 2026: the parts trader's own dashboard in the phone app, to look at only (`RA_MOBILE_READ_ONLY_SHOPS`)

- A shop listed there opens its real dashboard on the phone. The server refuses every change from a phone signed in to it (default deny: only signing out, choosing a branch and signing a phone out pass), whatever `RA_SPT_WRITES_ENABLED` says. The web POS is unchanged.
- The steps stay on the screen so the owner can click through them; the last tap says "Look only: nothing was changed." and the shop name shows "(look only)". Works with build 32, so no new build. Sale, card and page-request pages are hidden too.
- `RaMobileDeskTest` walks every phone address that isn't a plain read. `phoneviewcheck` repeats the check on the server inside a rolled-back transaction.
- Rollback: `RA_MOBILE_READ_ONLY_SHOPS=0` (that login gets the usual app again).

## 26 Dec 2026: Sell on Facebook, test shop first (`RA_FACEBOOK_SELL_SHOPS`, off by default)

- Marketing > Sell on Facebook lists phones in stock with a price. Eva (or the Write it button) writes a Marketplace listing from the stock item: name, storage, colour, condition and selling price. What the POS doesn't know (battery health, unlocked, warranty) is asked for, never made up. IMEI and serial numbers are taken out of names. Each listing holds up to 10 of the shop's own photos.
- The person posts it on Facebook themselves with copy buttons. Nothing signs in to, reads or posts to Facebook; there is no Facebook automation.
- Writing it also puts it on a pretend Page kept in our own table. A real Page needs a Facebook app, Meta's review and the owner's yes.
- Later price changes and sold phones are shown on the listing. Google hears only the phone's name and selling price.
- Tests: `RaFacebookSellTest` (SQLite and MariaDB), browser at 1366 and 390 with the pretend voice. Not tried on a real call.
- New table `ra_facebook_listings`, additive. Rollback: `RA_FACEBOOK_SELL_SHOPS=0`.

## 26 Dec 2026: Eva, the AI view and the approved everyday view in the phone app (`RA_MOBILE_APP_PAGES_SHOPS`, off by default)

- One app. A login of the parts trader opens its own dashboard, look only. Every other shop's owner and managers get the approved everyday view on their real records. Counter staff and technicians keep the app they had.
- Home (figures, Buy and Sell, buttons, open repairs), repairs, stock and account are the app's own screens. The bottom buttons follow the shop's layout. Every other page is the POS's own page, opened inside the app; the POS decides which ones a person has.
- Classic view / AI view switch at the top and an Eva button on every screen. AI view is the POS's `/pos/agent`: call Eva, hold to talk or type. Leaving it hangs up.
- How a page opens: the phone's sign-in is swapped for a pass that works once, for a minute, sent in a header. The web session belongs to that phone sign-in and ends with it. Sensitive pages still ask for a fresh code.
- Look only: `RaAppWebSession` refuses every save from these pages, with a short list of exceptions (talking to Eva, the view switch, the lock, signing out). Eva is told, and has no reminder, note, email or listing tool there. The web POS on a computer is unchanged.
- Tests: `RaAppWebTest` tries every POS address that isn't a plain read from a look-only phone. App checked in a browser at 390 wide. The build check opens a POS page, Eva and the microphone question on an emulated phone.
- Not in the app: connecting a Google account (Google refuses sign-in inside apps) and printing from a POS page.
- No new table. Rollback: `RA_MOBILE_APP_PAGES_SHOPS=0` (everyone gets the earlier app, build 32's screens).

- Follow-up: "Report something Eva said" under the chat (AI view and the corner chat) sends a report to our support inbox. Google Play asks for this where people chat with an AI. Rollback: revert its merge.
- Before a public release: Google's Gemini terms allow only the paid plan for apps offered to people in the UK. Eva is on the free plan, for testing.
- Phone app: the first call no longer ends by itself when the phone asks about the microphone (Android puts the app in the background for a moment). The build check now looks for this.

## 27 Dec 2026: repair market prices for every shop (suggestions only)

- The 26 December list (3,492 repairs, 958 models) replaced the earlier 920 as suggested prices, on the owner's answer to load all of them, the odd ones included. The list stays on the server.
- 1,311 repairs show, in 11 of 27 shops. 1,585 are for models no shop has; 596 are repairs no shop has as its own row. 15 shops have no models yet.
- `marketpreview` is rolled back. `marketload` keeps a copy of the earlier suggestions first and stops if a shop's own price would change (none did). A second load changes nothing.
- A Redmi never takes the Xiaomi of the same number. 5G names match only where the phone was sold only as 5G or the name says both.
- Where a shop has several rows for one repair (three kinds of screen), only an exact name gets a suggestion, as before.
- Rollback: `marketundo`.

## 27 Dec 2026: Close or reopen my POS, from our website

- `/close-or-reopen` on the POS address offers both. Close leads to the normal owner sign-in, then the existing Shut down page with every check unchanged. Reopen is unchanged.
- Someone who may not close gets a plain reason (still a 403), not a bare error.
- The link at the foot of the public sales pages and on the sign-in page appears only when `RA_SHUTDOWN_SHOPS=all`; the hourly `ra:sales-site` adds or removes it. The switch stays on the test shop only.
- Rollback: revert the merge; `ra:sales-site` before reverting if the links are showing.

## 27 Dec 2026: a shop's chats with Eva kept in its own hosting

- For shops in `RA_EVA_KEEP_CHATS_SHOPS` (off by default), calls as text and typed chats go to `repair-agent-eva/<shop>/chats/<month>/`, every ten minutes, outside every website folder. The folder is set so only the hosting account can open it.
- Words of a call wait in `ra_eva_words` only until the file is written and read back; they stay if the hosting fails. Typed chats also stay in the POS, where people read them.
- Card numbers, passwords and codes are left out. Answers Eva looked up on the web are replaced by a short note, because Google's terms limit keeping them.
- The chat and "What Eva remembers" say what is kept. A person can only add words to their own call. No automatic deletion yet: the owner chooses how long.
- Tested on SQLite and MariaDB, and with a pretend call in the browser at phone and computer size, including a failed first try.
- Rollback: `RA_EVA_KEEP_CHATS_SHOPS=0`; files stay.
- Live 27 Dec 2026, 04:57 UTC: `RA_EVA_KEEP_CHATS_SHOPS=23`; earlier typed chats were copied and read back. Not yet tried with a real call.

## 27 Dec 2026: Shut down button on for every shop

- Owner's yes. `RA_SHUTDOWN_SHOPS=all`: 27 shops, 26 with an owner who can use it. No shop is shut and none has a backup code yet; the owner makes one on the Shut down page first. Nothing was emailed.
- The close or reopen link shows on the public sales pages. Rollback: `RA_SHUTDOWN_SHOPS=24`, then `ra:sales-site`.
- Release script now stops if the server did not take the new code; before, it could read an older result.
- Owner, 27 Dec 05:09 UTC: SPT's Eva chats are kept for good. No automatic deleting is to be built.

## 27 Dec 2026: Eva voice test for the three jobs that failed on 26 Dec (test tool only)

- `eva-questions.json`: say a price, book for a walk-in, and put one price live, all spoken, on a pretend POS whose screens were recorded from the real pages with sample data. Questions 3 and 38 now expect the price.
- `eva-test.php`: at most 10 real calls in a run, web look-ups last, the recorded jobs without the web search (as every shop but the test shop has it). Checked with a scripted voice: right behaviour passes 3 of 3, the 26 Dec mistakes fail 3 of 3.
- Found while recording: Book Repair tells Eva its boxes and buttons but not the repair's price. Real run planned for 27 Dec 08:20 UTC.

## 27 Dec 2026: Stripe paid-order return page on shop sites (left over from PR 241): nothing to change

- `bridgecheck` read all 47 registered shop site addresses: none has the old `ra-bridge.php` line. They use the newer package, whose `.htaccess` passes every path except its own assets, certificate checks and `cgi-bin` to the POS.
- On 8 connected test websites `/shop-paid.php` reached the POS return page (GET allowed) and a made-up path gave 404. Three more could not be opened from here; the rest are not connected. No real payment was made and the "paid" wording was not seen live.
- No file was changed. `bridgepaid` stays for an old-style site only.

## 27 Dec 2026: Windows app download on Desktop tills, every shop (owner's yes, 27 Dec 05:00 UTC)

- `config/ra_desktop_till.php` names the one checked installer (version, size, SHA-256). The file is not in git; it sits in `storage/app/private/desktop` and is offered only while it is there at that size, and only with `RA_DESKTOP_DEVICES_ENABLED` on.
- Owners and managers only. The button records the download and gives a signed link that lasts ten minutes on the main POS address, because a shop's own address passes pages on and holds the whole file in memory.
- The page says early version, no certificate, the Windows warning, that some Windows 11 PCs block it completely, and not to switch Windows security off. It shows the main POS address to type: shop addresses do not carry the till connection.
- Installer built from `desktop/` here; its code compared equal with the repository. App builds now also installs, opens and removes the app on a Windows computer: passed on Windows Server 2025 (run 52061679151, GitHub's own build of the same code).
- Tests: `RaWindowsTillTest`. Browser: page, copy button and whole download checked by SHA-256 at 390 and 1280 px.
- First live file (05:29 UTC) downloaded, installed and opened on a Windows computer, but its uninstaller failed (code 2), so it was taken off within minutes; nobody had downloaded it. Cause: packing without Windows skips NSIS's icon patch, so with two different default icons the uninstaller fails its own integrity check. Now one icon for both (`desktop/icons/till.ico`), and the check is computed before upload.
- App builds input `check_windows_link` downloads the exact live file on a Windows computer, installs, opens and uninstalls it, and asks the POS as the app does.
- Not tried: Windows 10 or 11 home computers, the warning screens themselves, or a full till approval by a real shop.
- Rollback: action `windowsappoff`, or revert the merge.
- Live 27 Dec 2026, 05:43 UTC, all 27 shops (one POS). The exact live file was downloaded, installed, opened and uninstalled on Windows Server 2025, and the POS answered the app (run 52064427060). No till was approved on live.

## 27 Dec 2026: help on Website settings, and 35 days for price rises in the POS terms (owner's yes, 27 Dec 05:03 UTC)

- Site settings and Branches: a red star on the one compulsory field (business name, branch name), blue ? help on 13 to 16 fields (hover, tap or keyboard; the favicon one has a small browser tab picture), booking copy emails as chips, and the WhatsApp link made from a number. A special link without a number (wa.me/message/...) stays unless ticked away.
- The help says "where the design has a place for it": today's website designs do not show social links, WhatsApp or "About this branch". Not changed here.
- These pages no longer run off the side of a phone.
- POS terms: at least 35 days' notice of a price rise, covering subscription, marketing and commission prices. A shop's own notice to cancel stays 30 days. Super Admin does not hold a rise back for 35 days: rates can start straight away. Not changed, reported.
- Top Mobile Repair's empty website (look only, action `siteemptycheck`): the POS itself holds no models, repairs, products or branch phone; the connection works. Nothing changed.
- Tests: `RaWebsiteSettingsHelpTest`; browser at 390 and 1280 px. Rollback: revert the merge; no migration.

## 27 Dec 2026: five set jobs in the Repair Agent plans (switched off)

- Owner: "Add the jobs". Switch `RA_SHOP_JOBS_SHOPS`, default 0. Nothing live until the owner says so.
- Jobs: collection reminders (day 1, 7, 30), low stock alerts, daily summary, late repair messages, review requests.
- Shop page `/pos/shop-jobs` (owners and managers), late messages `/pos/shop-jobs/late`, Super Admin `/admin/shop-jobs` for which plan includes which job.
- Figures come from the POS. AI only suggests wording, with placeholders; no customer details are sent. A late message needs a person's tap. Low stock never orders.
- Text messages are not offered while Keep it free is on or no provider is set.
- Migration `2026_12_27_070000_create_ra_shop_jobs` adds three tables only.
- Tests: `RaShopJobsTest` (8, SQLite and MariaDB). Browser at 390 and 1280 px with made-up data.
- Not done: no real email sent, no real AI wording call.
- Rollback: `RA_SHOP_JOBS_SHOPS=0`; the tables can stay.
- Also: the opening hours table on the New branch page now fits a phone.

## 27 Dec 2026: privacy page wording (built, not live)

- Privacy page: new phone app and Eva wording, Google named in who we share with, how long chats, seller pictures and security records are kept.
- Empty ICO and phone rows are left out on Terms and Privacy. Company details are filled by the `companydetails` action from a private server file.
- Waits for the owner's yes. Then: release, `companydetails`, `RA_PRIVACY_PHONE_APP=true`, check both pages signed out.
- Tests: `RaLegalPagesTest`, `RaPlayReviewerTest` (9). Rollback: revert the merge, `RA_PRIVACY_PHONE_APP=false`, old details in `~/backups/company-details-before-*.json`.

## 27 Dec 2026: app reviewer login and billing pages out of the phone app

- Reviewer login (owner's yes, 27 Dec): the sample shop's one login now has one 10-digit code that keeps working (the app's code box is a number pad). Only that login: address, role, shop and our own record must all agree. Everyone else's codes still work once.
- 10 wrong codes in an hour and it waits. It cannot change its own sign-in, invite, connect a mailbox or send an email. Actions: `playreviewerrenew` (new password and code, old phones signed out), `playreviewerclose`.
- Plan and billing, bills, how you pay, subscriptions, paid services, online platforms, marketing plans and website themes do not open inside the phone app, are not in its menu or Eva's page list, and links to them are hidden. The POS website keeps them all. Works with the app build already made.
- Tests: `RaPlayReviewerTest`, `RaAppWebTest`; browser at 390 px, 82 and 135 pages opened from the app, no link or price found.
- Rollback: `playreviewerclose`, revert the merge.

## 27 Dec 2026: three Eva fixes from the voice test

- Book Repair: she is told each repair found with its device and price, and what is on the booking with the total. The search waits for its results.
- Repair prices: she is told which repairs are on the sheet. A repair said slightly differently (display for screen, model in the name) finds the box that is there. `add_repair` never adds a second one, asks when the name is only part of one, and uses the shop's own spelling when the repair exists on other models.
- Web: clearer rule that opening pages, bookings, own prices and how the POS works never need a search.
- Tests: `RaPricePageTest`, browser run with made-up data at 390 and 1440 px, real voice test on the pretend screens.
- Rollback: revert the merge.

## 27 Dec 2026: five set jobs on for the test shop only

- Owner's yes: the five set jobs on for ZZ Test Shop Claude only, with no message to any customer.
- `ra_shop_jobs.own_address_shops` (default the test shop): collection reminders, late repair messages and review requests go to the shop's own address with "Test:" in the subject, never to a customer. No text messages. With no valid address nothing is sent. Both pages say so.
- Server actions `shopjobscheck` (read only), `shopjobson`, `shopjobsoff`. The script names the one shop by number and name.
- Tests: RaShopJobsTest and the aftercare tests, 19 OK.
- Rollback: `shopjobsoff`, then `RA_SHOP_JOBS_SHOPS=0`.

## 27 Dec 2026: one empty POS filled from the shop's own old website

- Owner's yes for one shop: its models, repairs, prices, phone and email. Main website, settings, hours, other shops and stock not touched.
- `deploy/cpanel/old-site-load.php` with `oldsitepreview`, `oldsiteload`, `oldsiteundo`. The list is private, on the server. It names the shop, adds only, links models to the Super Admin catalogue, and saves repairs the same way as Go live on the Prices page.
- Tested on a throwaway database: preview saves nothing, a second load adds nothing, undo takes out only what was added.

## 27 Dec 2026: Prices page, the 13 pictures of 27 December

- Owner's yes to build, test and put live on every POS. Not covered: loading accessory or any other prices, changing a shop's own prices, pressing Go live for a shop, Eva's timed price checks for real shops.
- Repairs: each screen type has its own line with only its own suggested, trade and shop price. A type with no price says "No suggested price yet".
- Accessories: suggested and trade prices, filling empty boxes, Find accessories (tick what the shop sells; unticking hides at Go live and deletes nothing), common accessories first (list in Super Admin), only the plug that fits the chosen phone.
- My own price search: built, off for every shop (`RA_OWN_PRICE_SEARCH_SHOPS=0`). It reads only websites whose rules allow it, and new prices wait for Go live.
- Trade prices (`/pos/price-lists/trade`): a trader sees their levels side by side and picks a level for each connected shop, also when inviting. No level keeps today's price. Prices here save straight away. A shop sees only its own level's prices.
- Trade prices stay in the POS: never on a website, in the customer app, in emails or on receipts.
- Three additive migrations: `2026_12_27_120000`, `130000`, `140000`.
- Tests: `RaAccessorySuggestTest`, `RaTradePricesTest` and the price, trade, catalogue and Eva groups on SQLite; the price and trade groups on MariaDB; browser at 1440 and 390 px against the pictures with made-up data; Eva's pricing run on the changed page. A test helper that cut the last zero off a shop number was corrected.
- Rollback: revert the merge. The new columns and tables can stay.

## 27 Dec 2026: six ideas from the owner's call

- Owner's yes: build, test and put live. Staying off: anything that charges shops or spends money (selling the SEO plans, video charges, buying domains), live Google profile figures until Google approves, and any message or email to shops or customers.
- Each has its own switch in `config/ra_grow.php`, 0 by default, test shop first: `RA_DOMAIN_ASK_SHOPS`, `RA_TRADE_JOIN_SHOPS`, `RA_TIPS_SHOPS`, `RA_ACADEMY_SHOPS`, `RA_SEO_WORK_SHOPS`, `RA_VIDEO_STORE_SHOPS`.
- Own domain: a reminder at sign-in for an owner whose shop has no address of its own, with Not now. The choice is saved for Super Admin to answer. Nothing is bought.
- Trade: a "Trade customers" link on the shop's website, off until the shop ticks it, to a sign-up and requirements form or to the shop's separate trade website. Sign-ups go to that shop's POS with a bell notice; nothing is sent to the person.
- Tips: our own tip each day, one day a week about our services (published prices and discounts set in Super Admin only), and a monthly Google profile summary for each branch.
- Academy: one central training (changed in Super Admin) plus each shop's own lessons, seen only by that shop. Eva is told the lesson titles.
- SEO work: each night for shops given a level in Super Admin, free. Shortens titles and descriptions that are too long, never the shop's own words, with Undo; checks the website opens; lists what needs the person. Plus also drafts one Google post a week, which waits for approval.
- Video store: a shop can offer a clip without its name or logo after confirming everyone in it agreed; Super Admin checks it; other shops use it with their own logo. No charge exists in the code path.
- First-year gifts: weeks on the next plan or with double usage, worked out from a launch date in Super Admin. No launch date, no gifts.
- One additive migration: `2026_12_27_160000_create_ra_grow`.
- Tests: `RaGrowTest`, `RaGrowWebsiteTest` on SQLite and MariaDB (tenant, role, off by default, nothing sent); browser at 1440 and 390 px, including a clip shared by one shop and used by another.
- Rollback: set the six switches to 0, or revert the merge. The new tables can stay.

### Old website load, result (28 Dec 2026)

- 232 models (215 linked to the catalogue), 834 repairs, each with one price, phone and email. No price left out: none had two prices, and booking totals for five brands and types matched the listed price with no VAT added. 51 models have no repairs on the old website and were added without any.
- `siteemptycheck` after the load: the test website is given the repairs. Other shops unchanged. Undo: `oldsiteundo`.

## 27 Dec 2026: POS AI chat shows plain how-to answers (released 28 Dec 2026)

- Branch `claude/pos-ai-chat-answers`, on its own released on the owner's go of 28 Dec (PR 408, merge f19463f). Live check: `chatanswercheck`.
- The worker may return `intent: answer` with up to 2,000 letters of plain text and no features. No database or `.env` change. The chat worker is not started. Switching features on or off is unchanged.
- Tests: `RaAiFeatureChatAnswerTest` (4). Page checked in a browser at 390 and 1280 px: HTML shows as words, line breaks kept, no Apply button on an answer.
- Release the POS before the new worker: the POS that is live now refuses `answer`. Rollback: stop the new worker, then revert the merge.

## Phones by IMEI and bulk sale, part 1 (28 Dec 2026)

- Switch `RA_PHONE_TRADE_SHOPS` (test shop 24 only). Owners and managers. New menu items under Stock: Phones by IMEI, Bulk sale.
- Stock in by scan or Excel (up to 500, every row checked first, all or none), supplier, invoice number, cost, own sale price, extra info; extra costs on 1 to 200 phones; stock list with search under each column, 25 to 1,000 rows, Excel and print; IMEI history; IMEI labels with or without price.
- Bulk sale: up to 500 lines, a typed price per model or per phone, cost shown, sale type, note on the receipt, discount in pounds or %, one extra charge, cash, card, bank, on account or split. Recorded through the same `recordSale` as the till.
- VAT per line only for VAT registered shops: Standard, Margin (only with a confirmed margin record; the owner can confirm a whole delivery), Reverse charge (customer VAT number and £5,000 before VAT). HMRC's own page could not be opened from here, so the reverse charge wording and limit need the accountant's check before a real shop uses it.
- A phone's own sale price is used on the bulk sale. The ordinary till still charges the product price.
- Tests: `RaPhoneTradeTest`. Rollback: switch to 0; the migration only adds tables.

## Accounts and invoices, part 2 (28 Dec 2026)

- Same switch, `RA_PHONE_TRADE_SHOPS` (test shop 24 only). New: Accounts, Sales list, Import, Trial balance (owner), Invoice wording.
- One list for customers, suppliers, banks, staff and expenses with a running balance. Customer balances are read from the till's own payment records; supplier balances from phone deliveries and bills. Nothing is recorded twice.
- Money in goes on the oldest open sales first and the rest is kept as paid in advance; money out to suppliers; a chosen bank account for each. Cash is counted in the till once. A payment already on an invoice can't be taken off.
- Opening balances and journals, merging and importing are owner only. The trial balance always comes to equal totals (checked after every step in the tests). It leaves out repairs, phones bought from the public and stock value, and says so.
- Invoices: PDF (own small writer, no new package), Excel with IMEIs, email with either attached, and WhatsApp with a signed link that works for 60 days. Every send is logged. Bulk sale invoices keep the balance before and after as it was that day.
- Not included yet: repair terms, statements by email.
- Tests: `RaPhoneAccountsTest`. Rollback: switch to 0; the migration adds tables and two empty columns.

## Places, returns and buying, part 3 (28 Dec 2026)

- Same switch, `RA_PHONE_TRADE_SHOPS` (test shop 24 only). New: Move and Move log, Returns (from customers and to suppliers, many at once), Stock list, Reorder, Activity report; deliveries can stay open, change supplier or date, and share one cost.
- Places: Stock, QC, Technician, Unprocessed, On hold. Only Stock counts in the till's own stock number, so a phone in any other place can't be sold anywhere. One scan can also change grade or colour, add a cost and note a test result.
- Customer returns use the normal returns and refunds code, one return for each sale. Money kept on the account is recorded as a refund and a payment in advance of the same amount, so the till and the bank don't move.
- A supplier return lowers what the shop owes. A delivery with confirmed margin VAT records keeps its supplier and date.
- Excel for buyers holds only phones ready to sell and the chosen price, never a cost.
- Quick links (New sale, Take returns, Buy a phone, New repair, Take payment) show on every page for owners and managers of a shop with the switch on.
- Not included: holding a whole model with one tick (select its phones instead).
- Tests: `RaPhonePlacesTest`. Rollback: switch to 0 after moving phones back to Stock; the migration only adds tables and columns.

## Everyday extras, part 4 (28 Dec 2026)

- Same switch, `RA_PHONE_TRADE_SHOPS` (test shop 24 only). New pages: Trade-in, Draft sales, Ask, Stock checks, Phone settings (owner), Monthly costs, Customers to visit, Invoices sent.
- Draft sales: a bulk sale is kept on the server as it is typed, checked again when opened, printed as a draft PDF, and removed when the sale is made or after 90 days unopened. A draft holds no stock back.
- Correct a sale: finished invoices are never rewritten. The phones come back through the normal return, and a draft opens with the same phones, prices and customer. Accessories and extra charges stay on the first sale.
- A sale can be dated up to a year back for card, bank or on account; never for cash or split. It is written in the audit log.
- Trade-in: up to 50 devices from one customer in one go. What is owed comes off the next sale; a payment out and the same payment in settle it, so no till or bank total moves.
- An unknown IMEI can be added to stock from the sale page. Laptops keep processor, memory, screen and year. Orders to a supplier can come from an Excel file and go out as a PDF.
- Ask reads a question with word rules inside the POS. No AI and no outside service.
- Stock checks only ever change the count of IMEI phones, after showing it, and refuse if the list changed since.
- Owner ticks for each manager are enforced by route name in one place (`PhoneRules::gate`). The owner can always do everything.
- Receipt printers: a print job can name one of the branch's print agents (any shop with the print agent on).
- WhatsApp has no way to fill in a group message, so the POS copies the message and opens the group.
- Tests: `RaPhoneExtrasTest` (8), on SQLite and MariaDB; browser at 1440 and 390 px. Rollback: switch to 0; the migration only adds tables and empty columns.

## Phone trader menu and screens, part 5 (28 Dec 2026)

- Same switch, `RA_PHONE_TRADE_SHOPS` (test shop 24 only). Owners and managers get a phone trader menu; the shop's usual menu is folded under it as "All other pages". The owner can put the usual menu back in Phone settings.
- One kind of list on every phone and accounts page: rows, Export, Print, Reset, Reload; a search box at the foot of each column; totals; pages. Row buttons are pictures with words for a mouse and a screen reader. Export gives what is being shown.
- New pages: Dashboard, Phone prices (one price for every phone of a kind in stock), Makes, Models and Grades, and one page to receive, pay or journal.
- Bulk sale: date, customer and new account on the first row; grand total in the last row; bank details and terms at the foot. A bank payment can name the bank account it goes into, and shows on that account and the trial balance.
- Move, extra costs and returns scan into a list with Remove and Clear list. Without scripts the plain box still works.
- A finished sale has no delete button: invoices can't be changed. "Correct" and "Take it back" do that job.
- Phone prices only change phones in stock now, never the website or phones added later.
- Migration (additive): `2026_12_30_010000_add_bank_to_ra_sale_extras`.
- Tests: `RaPhoneLayoutTest` (6), with the four earlier phone tests; SQLite and MariaDB. Browser at 1440 and 390 with made-up records.
- Rollback: Phone settings > Menu > Usual menu, `RA_PHONE_TRADE_SHOPS=0`, or revert the commit. The two columns can stay.

## Phone trader customer orders and other currencies, part 6 (28 Dec 2026)

Same switch as parts 1 to 5 (`RA_PHONE_TRADE_SHOPS`, test shop only).

- **Customer orders** (`/pos/phones/orders`): lines by search, new model or Excel; discount; note; A4 print; To send and Finished lists. An order holds no stock back. "Pick the phones" opens the bulk sale with the customer, the order's prices and a count of what is left. The sale ticks the lines off in its own transaction; the order finishes by itself, or can be closed early, taken off or opened again. A line with no grade or colour takes any.
- **Currencies**: US dollars, euros, Indian rupees, UAE dirhams, with a typed rate ("How many for £1", last rate offered next time). On the bulk sale, orders, deliveries (purchase price) and payments. Every price is turned into pounds line by line before saving, so accounts, VAT and reports stay in pounds; the agreed amount and rate are kept and printed. No rates are fetched.
- Tables: `ra_phone_orders`, `ra_phone_order_lines`, `ra_phone_order_sales`, `ra_trade_rates`; currency columns on `ra_sale_extras`, `ra_phone_batches`, `ra_trade_accounts`. All additive.
- Tests: `RaPhoneOrdersTest`. Browser click-through at 1440 and 390 px.
- Limits: exchange gains and losses are not worked out; a later return does not reopen an order.
- Rollback: `RA_PHONE_TRADE_SHOPS=0`, or revert the PR (the new tables and columns can stay).

## Phone trader repairs, many at a time, part 7 (28 Dec 2026)

Test shop only, behind `RA_PHONE_TRADE_SHOPS`. Owners and managers.

- **Book in** (`/pos/phones/repairs/new`): one customer, up to 50 devices, each with its own fault, IMEI, PIN, charge, ready day and warranty. Every device is an ordinary `ra_repairs` ticket, tied together by `ra_phone_repair_bookings`. Labels carry `RA-R<number>` as a barcode. PINs are stored encrypted by the existing passcode code, only where that is switched on, and never printed.
- **Open a repair**: one scan box (label, number or IMEI).
- **Hand over**: scan many repairs of one customer, choose Repaired or Not repaired, change or drop a charge, add postage, and take one payment (cash, card, bank, split, on account). One receipt can now pay for several repairs: the unique key on `ra_repair_sale_links.ra_sale_id` became a plain index. The till itself still takes one repair a receipt.
- **Charge taken off after paying**: the earlier till payment is refunded in full through the returns code and the new charge goes on the new receipt. Needs `ra_financial.actions_enabled` and the refunds tick.
- Refused here: a repair with its own invoice, a failed last quality check (unless Not repaired), a shop that uses pickup codes, another customer or branch, already handed over or cancelled. Those use the ticket's own page.
- **Lists and reports**: pending, all, by customer; handed over, day by day, customers (by day booked in, repaired or handed over).
- This handover is lighter than the ticket's own Quality check and handover page: it records who collected and that staff checked them, not reviewed quality or identity evidence.
- Tests: `RaPhoneRepairsTest` (4) on SQLite and MariaDB; browser walk at 1440 and 390 px.
- Rollback: `RA_PHONE_TRADE_SHOPS=0`, or revert the PR. Tickets, receipts and links stay valid. The old one-repair-a-receipt key is not put back by `down()`.


## Phone pages and customer papers in Spanish, part 8 (28 Dec 2026)

Test shop only, behind `RA_PHONE_TRADE_SHOPS`.

- **Screens**: "Español" at the bottom of the phone menu switches the phone, account and phone-repair pages for that person only (`ra_screen_languages`). The till, inventory, repair tickets and the other older pages stay English; only the phone menu is Spanish there.
- **Customer papers**: "Paperwork in" on a customer's account (`ra_trade_accounts.language`) puts their PDF invoice, draft, order, repair booking paper, receipt, email subject and starting message, and WhatsApp line in Spanish. "Print in Spanish" prints their statement.
- **How**: one word list, `resources/words/es.txt` (`English = Español`, `#` a number, `{}` anything), used by `App\Services\Phones\Words` for papers and `public/js/ra-words.js` for screens. Text not in the list stays English. Nothing saved, and no value sent by a form, is changed.
- The VAT wording for the reverse charge and the margin scheme keeps the English next to the Spanish. The Spanish was written by Claude and needs reading by a Spanish speaker; an accountant should check the VAT wording.
- "Ask about sales" still needs its questions in English, and Excel headings stay English so that files load.
- Tests: `RaPhoneWordsTest` (3) and a browser crawl of 40 pages with Spanish on, at 1440 px, with three at 390 px.
- Rollback: `RA_PHONE_TRADE_SHOPS=0`, or revert the PR. `down()` drops the table and column.

## Desktop app, step 1: make the app ready (28 Dec 2026)

Switch `RA_COMPUTER_SHOPS` (default 0). Test shop only. Both parts, Eva working on the computer and staff seeing or controlling the screen, are off and cannot be turned on: `config/ra_computer.php` marks them as not ready.

- **Engine**: Electron 33.2.1 to 45.8.2, a supported version. Run-as-Node and debugger start options are switched off in the built app, and pages get only the permissions the POS uses.
- **This computer** (`/pos/this-computer/{id}`, from Desktop tills or the app's Till menu): Eva's switch (not ready), websites, hours, longest job, most each day, Stop, support, what she never does, and the app's version. Only the owner changes it; owner and manager read the record; anybody at the branch can press Stop.
- **Websites**: https names only. Banks, payment sites, gov.uk and the systems whose terms refuse automated tools are turned down. The page asks the owner to check a site's terms.
- **Stop**: in the app without the internet, on the POS or a phone, and one stop for every shop in Super Admin (`/admin/computers`). The Shut down button and removing the till stop it too.
- **The record**: 90 days, shown by day, saved as a file. No pictures, nothing typed.
- **Updating itself**: Windows only. See `desktop/README.md`.
- Also fixed: the Español button in the phone menu was dark on dark after part 8.
- Tests: `RaComputersTest` (7, SQLite and MariaDB), 20 app tests, the real app driven against a made-up POS on Linux, and App builds on Windows Server.
- Not covered: Windows 10 or 11 at home, a certificate, Mac updates.
- Rollback: `RA_COMPUTER_SHOPS=0` (also stops updates being offered), or revert the PR. `down()` drops three tables.
- Windows Server 2025 (App builds run 52300577795): installed, opened, fetched a later version from a pretend POS, put it in, opened again and uninstalled cleanly.
- The first file, 0.2.0, is named under `next` in `config/ra_desktop_till.php`: only the shops in `RA_COMPUTER_SHOPS` are offered it. The 0.1.0 app cannot update itself, so a computer that has it needs 0.2.0 put in by hand once. Other shops still get 0.1.0 with the old engine until the owner says yes.

## "Your website look" for shop 44 (29 Dec 2026, owner's request)

- New design `own-orange-slant`, visible to shop 44 only: slanted navy and orange capitals, soft grid banner with a phone, cards with an orange to blue edge, navy footer. Standard menu kept.
- The phone in the banner holds the shop's own section links (`side: phone` in `_own-look.js`, available to later designs). Their customer video, customer quote, customer count and enquiry form are left out, as on the other designs.
- Tests: `RaOwnLookThemesTest`, `RaThemeDesignsTest`, `RaWebsiteLiveTest` (23). Browser at 1440 and 390 with a full and an empty catalogue: links, search, basket, menu, tracking, no sideways scrolling.
- Not covered: their product photos are not copied. No migration. Rollback: revert the PR; the shop goes back to the standard design.

## Phone apps: checked copies to install (29 Dec 2026)

- Recovery codes have letters, but the code box on the phone showed numbers only, in the staff app and the Super Admin app. "Use a recovery code" now opens the full keyboard.
- Trade app: the test copy is called SPT Test, with its own id, and sits beside the app already on the phone. It covers every address the trader's website uses. It is now opened on emulated phones and walked through signed out, reading only.
- Super Admin app: the POS address is filled in. Opened on emulated phones and signed in to a practice POS; a shop owner is refused.
- No server change and no migration. Rollback: revert the merge; earlier copies keep working.

## Test copies of a shop's POS (29 Dec 2026)

Owner's words, 29 Dec: two copies on the shop's own domain, one to try user journeys on and one for the customer.

- `ra:test-copies` makes two shops from shop 19 (name, first branch, tax settings only), marked `ra_shops.test_copy`, with testpos2 and testpos3 on the shop's own domain. Logins go to a private file on the hosting, never printed.
- 29 Dec, later: a third locked copy, `pos`, on the same domain (owner). `testcopieslook` lists what each address holds first; an address with other files or another shop is left alone.
- 29 Dec: `testcopiesloadcheck` and `testcopiesload` play an old POS's records (private file on the server, never in this repository) into empty copies through the normal code, compare 20 figures with the old POS, and keep nothing if one differs. A shop that is not a test copy is refused. Tests: `RaTestCopiesTest` (9), made-up records only.
- A test copy never sends: email (signed in, and on timers), texts, WhatsApp, business email; takes no card payment; orders from no trade supplier; a signed-in person's POS reaches only Eva's answers and the postcode lookup. Every timed job that skips a shut shop skips a test copy too. WhatsApp, phone and email links are stopped on the page.
- The phone trade pages are on for a test copy without the switch, and `/pos` opens the phone dashboard. The real shop is unchanged.
- Tests: `RaTestCopiesTest` (6).
- Rollback: `testcopiesoff` closes both addresses and keeps the records; or revert the PR. The column is additive.

## Form placements in the phones module (29 Dec 2026)

- Trade-in, move, extra costs, returns, customer orders, stock in, payments, journal, new account, activity, reorder and shop repairs: fields and buttons re-placed to the agreed plan, own wording and icons. No migration.
- Trade-in: a new seller can be typed in, some devices can go straight to QC, and items sold back open as a draft on the sale page. A tick that the seller's ID was checked is now needed and is kept in the audit log. Same form sent twice saves once.
- Customer return: choosing a customer points out phones sold to somebody else.
- New page `ra.phones.day` (End of day): money taken by type, drawer count, envelope and float, who worked. It closes the till through the existing close action; money used from an account payment is counted once.
- Tests: `RaPhoneExtrasTest` (trade-in, end of day, activity), other `RaPhone*` tests unchanged and passing. Browser: 14 pages on computer and phone, trade-in to sale journey, no errors, made-up records.
- Seller's ID on a trade-in (front, back, photo): the existing private, encrypted seller record, now also for a delivery. Migration `2026_12_30_150000` adds `ra_phone_batch_id`, `back_file`, `back_at` and lets the purchase id be empty. Owners and managers only, same notice, phone square, automatic deletion and customer erasure. Checked on SQLite and MariaDB and in a browser with a made-up picture. A real phone camera is not tried.
- `ra:test-copies look` asks the domain's own name servers what they know about each address, and `addresses` no longer leaves a row for an address whose folder holds somebody else's files.
- Not included: accessories bought in on a trade-in.
- Rollback: revert the pull requests; the new columns can stay.

## New shop addresses that don't open (29 Dec 2026)

- Cause: since 28 Dec the hosting no longer passes name changes to its name servers. The hosting's own copy has every new `pos.`/`testweb.` record; ns1 to ns4 still answer from older copies, so the names don't exist for the public. Two shops and the two test copies are affected.
- Checked read-only first (`posaddresscheck`, `posaddresszone`): the only differences are additions. Saving the same record again (`posaddressfix`) did not reach the name servers, so the hosting company has to repair the link or resend the domains.
- One of the addresses had an empty folder and no record of ours: connected to its existing shop.
- Rollback: delete that one site row and its package files; the re-saved record only has another keep-time.
- One shop moved to another domain on the owner's request (`shopmoveadd`): new POS and test website addresses on the same shop, website and privacy links changed, nothing deleted. `shopmoveoff` switches the old addresses off and refuses until the new ones open. Undo: put the two links back from the audit entry `shop.address_moved` and switch the old addresses on.
- Third test copy: with the owner's yes, older pages of another program at that address were moved to a dated folder in the same hosting account after a full account backup (files and databases) was written. That program's private folder and databases were not touched. Our sign-in page opens there over https. Undo: `oldposback`.

## 29 Dec 2026: a shop's own trade website (two designs) and Go live buttons

- **What:** `/trade` on a shop's website address: phones live from the POS (`ra_trade_sites` joins a website shop to a stock shop), two designs, sign-up, approval in the POS, checkout, orders into Customer orders, buyer dashboard with invoice and IMEI file, owner settings, second confirmation before Go live. The retail test website gets a "Trade website" button and, for its signed-in owner only, a Go live bar.
- **Who sees prices:** left out of the server's answer unless the visitor is the owner or a shop approved in the POS. Checked by `RaTradeSiteTest`.
- **Off:** card payments, urgent courier, emails (`RA_TRADE_SITE_EMAILS`), and the whole module by default (`RA_TRADE_SITE`). Shows only for a shop with a row in `ra_trade_sites`.
- **Go live:** adds a `trade` folder to the main website only if it is empty or missing, checks it from outside, and takes its own files away if the check fails. Tried with stand-ins only; never pressed on a real website.
- **Tests:** `RaTradeSiteTest` (12). Browser run of the buyer and owner journeys at desktop and phone width with made-up shops.
- **Rollback:** `RA_TRADE_SITE=false` hides everything; revert the PR; the migration only adds tables.
- **29 Dec, after release:** switched on and set up on one shop's test address only (website shop 19, stock from its test copy). Seen there in a browser as a visitor: no prices in the page or the answer. Styles and scripts now travel inside the page, because a refused request could leave a design without its script.
- **Hosting file reads:** `readFile` now asks cPanel for the exact file. Without `update_html_document_encoding=0` it left the charset line out of web pages, so a "put back" was not byte for byte.

## 29 Dec 2026: one older shop website, search and sign-in tidy-up (owner's yes 29 Dec)

- 18 files changed and 5 added on a shop's own older website: page titles, descriptions, share picture, canonical links, sitemap, newer script libraries, a broken link, and sign-in rules for staff pages. Exact backup kept outside its public folder; `sitechangeundo` puts it back.
- Checked after: 16 pages answer, staff pages go to the sign-in page, front page looks the same at desktop and phone width.
- First tries stopped safely and put everything back (a missing folder, a picture sent as text, a size limit that was too strict for robots.txt). The tool now covers all three.

## 29 Dec 2026: footer on the three marketplace previews (owner's yes 29 Dec)

- `flow.js` on all three and one colour on the second. Old files copied first. Checked live at 1366 and 390 wide on four pages each: legal links beside the copyright line, page ends there, the phone buy bar does not cover them. Still hidden from search.

## 29 Dec 2026: Eva opens the page that was asked for, and knows the settings and connections

- **Was:** the typed chat matched single words against a short list, so "take me to the repair booking offers page" opened Repairs. **Now:** `RaPosGuide` finds a page by its own name in the full page list (`RaSearchIndex`), allows a small typing slip, and opens it. A page that is not open to the person is explained ("only for the shop owner", "not switched on"); nothing else is opened in its place.
- `config/ra_pos_guide.php`: one plain line for each settings and connection page. The typed chat answers from it and Eva's calls get the same lines, only for pages that person can open. No shop records, keys or prices in it. Connections that are not ready are said to be coming soon.
- Eva's voice: a name that is not in her list now gets the closest names back instead of a dead end.
- For every POS; no switch and no migration. Payments, refunds, deletes and customer messages keep their tap.
- Tests: `RaPosGuideTest` (4), chat and Eva tests. Browser: owner and cashier, desktop and phone. Not tried: a real voice call.
- Trade website: a picture the host refused once is asked for again, up to three times.
- Rollback: revert the pull request.

## 29 Dec 2026: shop websites show the repair booking ways a shop switches on

- **Was:** the server already accepted post, collect and return, and home visits, but the website's page only offered "Visit our store" and carried sample charges. **Now:** the standard page (all shop designs built on it) and the older `phonelabs-v3` design list the ways ticked in Website management > Services & charges, with the shop's own names, times and charges.
- The charge comes from the server (`repair_quote`) once the address is known; outside the shop's area the customer is told. The total sent must match or the booking is refused. Nothing is paid online.
- With nothing set, or everything off, the page is as before: store visit only. The home page "ways" and "can't get to us" parts show only what is on.
- A shop that has never saved Services & charges sees In store already ticked, so its first save keeps store visits. No shop's switches were changed. Live check (`repairwayscheck`): two shops had ever saved the page.
- Tests: `RaWebsiteHomeTest`. Browser: real bookings by post, collection and home visit on a made-up shop, desktop and phone, with a bad postcode, an outside area, one way only and all off. No customer email was sent on a real address.
- Rollback: revert the pull request.

## 29 Dec 2026: website chats in the POS chat, and Eva's replies with the owner's permission

- **Where:** website chats are listed as "Website chats" in the AI view, above the person's own chats, and open beside the chat. In the corner chat, one line says how many are waiting. Staff still see only their own branches.
- **Switch:** the same per-shop setting shows in Live Chat settings and in Website management > Site settings ("Website chat"). "Can Eva reply?": no (default), ask me first (her reply waits for a tap), or by herself for the ticked things: prices on the website, the page to book that repair, opening hours and address.
- **How:** `RaLiveChatEva` has no AI model, no cost and sends nothing outside. It reads the prices the website already shows. A model it is unsure of is asked about; a longer model name is never priced as the shorter one. Orders, refunds, warranty, selling and anything else go to the team. She stops once a person replies or is asked for. Customers are told she is automated.
- Separate from the AI Chat Builder and its worker (`ai_available`), which stays off and has first say if it is ever on.
- Booking links may carry `?service=`, which opens the booking with that repair chosen.
- **No shop's switch was changed**: every shop's Eva choice starts at "no".
- Migration `2026_12_30_170000_add_eva_to_ra_live_chat` (four added columns). Tests: `RaLiveChatTest`. Browser: customer on desktop and phone, owner's setting, AI view, corner chat.
- Rollback: revert the pull request; the columns can stay.

## 29 Dec 2026: trade website, brighter footer and sliding banners (test website only)

- Both designs: the footer uses the shop's main colour; four sliding banners replace design 1's single banner and design 2's slides (`resources/trade-site/banners.js`, `banners.css`). The words follow the stock, the delivery choices that are on and whether the visitor is new, waiting or approved. No prices in them.
- Browser, both designs, desktop and phone: dots, arrows, loop, swipe, moving by itself, pause, buttons. Fixed on the way: the tablet banner shared a class name with the dots and was squashed on phones.
- Tests: `RaTradeSiteTest`. Rollback: revert the pull request.

## 29 Dec 2026: part views on the parts trader's own website

- Dashboard page "Part views" (`/pos/app-management/spt/part-views`): how often each part was opened on the trader's website, with search, category, brand, dates, order and paging. Switch `RA_SPT_PART_VIEWS_ENABLED`, off by default. Table `ra_spt_part_views`: one number for each part and UK day.
- Counter for the website: `website/spt/part-views/ra-part-views.js`, placed inside the site's `index.html` (not a separate file, because the hosting's visitor check sometimes holds files back). A view the POS did not confirm is sent again after 5, 20, 60 and 180 seconds. It sends the SKU of a part whose details were opened. No cookie, no visitor details; robots and test browsers are left out; the same part again within 10 minutes on the same page is one view. A new build of the website must keep that script, or counting stops.
- The POS counts only calls from the trader's own website, for parts it sells. The part list is fetched every half hour (`ra:part-views-list`), because it can take longer than 8 seconds to arrive.
- The existing phone app is left out: it loads parts as a list for each phone model, and its real traffic could not be read, so no number could be shown to be right.
- Tests: `RaSptPartViewsTest` on SQLite and MariaDB; the counter tried on a saved copy of the website, desktop and phone. Rollback: switch off, take the script line out (the original `index.html` is backed up).

## 29 Dec 2026: the typed chat starts a repair booking

- The typed chat could start a repair booking for under half an hour on 29 December. The product owner had cancelled it before the release (jobs are for Eva's voice calls only; the typed chat stays for the Ollama model), and the message was read too late. All of it was reverted; do not build it again without a new yes. No booking, switch or price was changed by it.

## 29 Dec 2026: the shop's trade website says B2B; headings and policy links fixed

- Every "trade" a person reads on the trade website, its button on the retail website, its emails, settings and POS page is now "B2B" (the address stays /trade; "Trade-in" and "Trade price list" in the POS are other things and stay).
- The delivery and grades headings no longer hide under the top menu. Terms and Privacy show in the footer and beside the sign-up form: from the retail website's own links, or the addresses the owner types in Website settings, Footer.
- Tests: `RaTradeSiteTest` (13), both designs in a browser on computer and phone, signed out and as the owner. No migration or switch. Rollback: revert the pull request.
- "Can you book iPhone 17 screen repair for a walk in customer" (small typing mistakes included) opens Book Repair with the model, the repair at the shop's own price and Walk-in customer filled in (`RaAgentBooking`). The chat never saves the booking: it only builds the page's address.
- Several models or repairs fit: the person picks. No price for that repair yet: the box to add it opens with the model and repair chosen, and the person types the price. Never shown: the price of a longer model name (17 Pro for 17), or another shop's repairs.
- Tests: `RaAgentBookingTest`; browser on computer and phone. No migration, no switch. Check: `chatbookingcheck` (read-only). Rollback: revert the pull request.

## 29 Dec 2026: typed chat booking put back

- It was taken off for a short time on an earlier cancel message. The product owner's later answer was to let it finish, so it is back unchanged. The typed chat gets no other jobs: it stays for the Ollama model.

## 29 Dec 2026: postcode address list and collection time (one pilot shop, off by default)

- Shops named in `RA_POSTCODE_LOCAL_SHOPS` (with `RA_POSTCODE_LOCAL_ENABLED=true`) look postcodes up in our own service. Their website offers a list of addresses, and distance charges use the checked postcode's straight-line miles: a town or miles sent by the browser are ignored, and an unchecked postcode or an area with no price is refused.
- Collection on those shops' websites asks for a day and time from the branch's own free times, saved as asked for and not confirmed. `RaLocalBookingPage` adds this to the page; every other shop is served the same page file as before, byte for byte.
- Request limit: 8 an hour for each email across all shops stays. On a pilot shop's own website it is 8 for that shop and 16 overall.
- Server tool: `localbookinglook` (read-only), `localbookingset`, `localbookingundo` for one shop's booking ways and charges.
- Tests: `RaLocalPostcodeLookupTest`, `RaLocalBookingPageTest`, `RaLocalBookingTariffsTest` (each band edge), `RaLocalBookingReceiptLimitTest`; a browser on computer and phone, all three repair ways, with made-up addresses. No migration. Rollback: `RA_POSTCODE_LOCAL_ENABLED=false`, `localbookingundo`, or revert the pull request.
- Live (3dc19c2), on for one shop: `localbookingtry` made store, postal and collection sample bookings with real postcodes and undid them (same row counts before and after, no email); a collection with no time, a home visit and addresses past 10 miles were refused. Browser on computer and phone up to the last step. Two other shops' pages were the same before and after. Not tested: a kept booking and its emails.

## Phone app without Eva, first public version (30 Dec 2026)

Owner's decision: the first public version of the staff app has no Eva; the web POS keeps her.

- `RA_MOBILE_APP_EVA` (off). While off: the app's setup says no Eva and no AI view; her pages (`ra.eva*`, `ra.agent*`, AI use and limits, My emails, the
  social screens she fills, This computer) are refused inside the app, left out of its page list, search and links; other pages (live chat and its
  settings, Logins, Marketing, website setup, guide answers) say nothing about her. Website chat settings saved in the app keep the choice made about her on the web.
- App file: no microphone, Bluetooth, location, NFC or phone state (`plugins/not-asked-for.js`); the emulated phone check fails if one comes back.
- Tests: `RaAppWebTest` (9), which opens every listed page for an ordinary shop, a manager like the store reviewer and a look-only shop, and reads it for her name.
  Live, read only: release action `phoneevacheck`. Card readers and phone printing confirmed off on live first (`phoneswitches`).
- Undo: `RA_MOBILE_APP_EVA=true` brings her pages back, but calls need a build with the microphone. Revert the merge for the rest.
- Privacy policy link added in the app (sign-in and account screens); the emulated phone check looks for both.

## Phone trader's view in the staff app (30 Dec 2026, one test shop, off by default)

- Shops named in `RA_MOBILE_TRADE_SHOPS` (and in `RA_PHONE_TRADE_SHOPS`) get their own view in the phone app after sign-in: the web phone pages' fourteen
  menu sections in the same order, the five quick links, and screens for stock, phone history, moving, deliveries, bulk sale, drafts, bulk return, trade-in,
  repairs and handover, accounts, payments and end of day. Everybody else keeps the view they had. Owners and managers only, like the rest of the full app.
  A shop's own real dashboard comes first; a shop with only the practice dashboard can show this view.
- `App\Services\Phones\TradeApp` runs the web page's own route for each job, so prices, rights, branches and retry protection are the web's; the app gets named
  fields only. A look-only phone changes nothing. Eva sits bottom right only while `RA_MOBILE_APP_EVA` is on (off).
- Found by the emulated check and fixed: Receipt, Email and the stock Excel button opened the app's own screen again instead of the POS page. An invoice is now
  emailed from the app (PDF, Excel or both) through the web page's own route.
- Opened as POS pages inside the app, not rebuilt: receipt, A4 invoice, Excel files, price list, rates, statements, settings, a seller's ID photo.
  Labels print from the shop's computer. There is no list of past trade-ins, on the web or here.
- Tests: `RaMobileTradeTest` (12), `RaMobileDeskTest`; `mobile/staff/test/trade-connected.cjs` opens every screen and does every job in a phone-sized browser
  against a running POS; the emulated Android check signs in as a made-up trader. Not tested: a real phone's camera reading a box of phones.
- No migration. Rollback: `RA_MOBILE_TRADE_SHOPS=0`, or revert the merge.

## Phone app without the AI chat, video maker and Growth Centre; privacy page wording (30 Dec 2026)

- Inside the phone app only: the POS AI chat, the video maker (with filming) and the Business Growth Centre are refused, left out of the page list, search,
  links, Plugins cards, guide answers and marketing tips; the Marketing page no longer says "AI banners and videos". `RaAppWeb::WEB_ONLY` holds the list.
  The web POS is unchanged. Server only: the app takes its pages from the POS, so no new app file.
- Privacy page: the app uses no microphone, Bluetooth or location; Eva, the website's microphone and the video maker have their own part, shown whether or
  not `RA_PRIVACY_PHONE_APP` is on. Checked in code: the first recording goes when the finished video is saved, or by the hourly tidy after a day.
- Tests: `RaAppWebTest` (10) opens every listed page and reads it for these names, and tries every address; `RaLegalPagesTest`, `RaPlayReviewerTest`.
  Live, read only: release action `phoneaicheck`. No migration. Rollback: revert the merge.

## 30 Dec 2026: two more pages left out of the phone app, and the barcode reader on the privacy page

- The Marketing Studio chat and Marketing designs are left out of the staff app for every shop: not in the app's list, links hidden, and their addresses answer 403 there. The website is unchanged (`RaAppWeb`).
- `/privacy`, phone app list: a line on Google's barcode reader, after Camera.
- Tests: `RaAppWebTest`, `RaLegalPagesTest`. Rollback: revert the pull request; no database change.

## 30 Dec 2026: CRM sign-ins and existing customers (live CRM, owner's request)

- `crm/logins`: staff mailboxes, the owner's sign-in address, a "Clients" role that opens every client record and nothing else, and a loader for existing customers. Addresses and customers come from private files on the hosting, never from here.
- Loaded three first, checked, then the rest: 35 added, 12 linked to their POS, 2 already there and left alone. No messages, leads, services or tasks were made. A read-only check compared every row and opened every page as the employee.
- Backups: `~/backups/crm-people-*`, `~/backups/crm-clients-*` (database), kept on the hosting.
- `crm/contacts` (live): each contact has a role; owner, director or manager can be payment contact 1, 2 or 3; one person can be shared by several clients with a role at each; small details and marketing tips are chosen per contact. `check.php` tries it all in an undone transaction. Backup `~/backups/crm-contacts-*`; rollback is that folder's code, the new columns can stay.

## 30 Dec 2026: CRM staff member page and work mailboxes (built, NOT live)

- `crm/staff-page`: open a person from the staff list, choose what they can open, email a reset link, set a password, add a second sign-in address, make a work mailbox, or make mailbox and login together.
- POS: `POST /api/v1/staff-mailboxes` and `/password`, signed calls from the CRM server only, one domain, shared addresses refused, passwords never kept or logged. Off until `RA_STAFF_MAILBOXES` is on.
- Tests: `RaStaffMailboxTest` (3), `crm/staff-page/check.php` (24 checks, all undone, mail server faked). Rollback: switch off and put back the action's own backup; the new table can stay.

## 30 Dec 2026: IMEI on Book a repair, and pages that slid sideways on a phone

- Book a repair (Confirm step, every layout): optional IMEI or serial box with the camera scan button and one line on why. Booking without one shows a single reminder that staff can pass. It follows Counter settings > IMEI / serial number. The Quick notes setting still has no box on this page.
- Repair page on a phone was 341px too wide: grids used `1fr`, so the history table stretched the page. Now `minmax(0,1fr)` in the shared layout, and a card that holds a bare table slides by itself. Also fixed: newsletter, SEO, its Google and report pages, website delivery options, trade cart. 184 pages measured at 390px, before and after.
- Tests: `RaBookingImeiTest`, plus a phone-sized browser booking with and without an IMEI. No migration. Rollback: revert the merge.

## 30 Dec 2026: CRM phone screens (built, NOT live: waits for the owner's yes after seeing pictures)

- `crm/phone/`: at 640px and below the CRM shows a dark bar, a bottom menu and phone versions of Home, Tasks and one task, from the owner's approved drawings. New: Give a task (`/give-task`, needs `team.workload`) and the full Menu page. Buttons follow what each person can open; nobody's access changes.
- `WorkTaskService::give` writes the task and a `work.given` audit entry; the "Task assigned to me" sound alert now also listens for it. Migration: `work_tasks.client_id` optional, `given_by_user_id`, `seen_at`.
- Tests: `crm/phone/check.php` (28 checks, always undone), 20 phone screenshots at 390px with no sideways slide, and the computer view compared pixel by pixel before and after on 9 pages at 1280px and 800px for two people (only the "last sign-in" seconds differ).
- Go live: `crmphone` (backup, install, migrate, check, goes back by itself). Look only: `crmphonecheck`. Rollback: `code.tgz` in `backups/crm-phone-*`.

## 30 Dec 2026: show/hide eye on password boxes

- POS and Super Admin: `public/js/ra-eye.js` (loaded by the four page shells) puts an eye on every box named password, password_confirmation or new_password, and on the till unlock box. The password is hidden again before the form is sent. While shown, the box is still private to Eva and left out of live help. API keys, payment secrets, till PINs and customers' device passcodes have no eye.
- CRM: `crm/password-eye/install.php` uses the same script. Release action `crmeye` (look only: `crmeyecheck`); rollback `code.tgz` in `backups/crm-eye-*`.
- Apps (staff, trade view and practice screens, Super Admin app, trade shop app, Agent Pro, CRM staff): in the code for the next build; build 60 does not have it. The admin and CRM apps use the words Show/Hide, because they don't carry a picture library.
- Tests: `RaPasswordEyeTest`; browser check of sign-in, sign-up, staff, account, lock, shutdown and hours pages at 1280px and 390px; all five apps opened as web builds. No migration. Rollback: revert the merge.

## 30 Dec 2026: CRM contact names corrected

- `crm/contacts/names.php` (actions `crmnameslook`, `crmnames`) corrects a person's name and role from a private file; anything else on the contact changing undoes it. Backs up the contacts table first (`backups/crm-names-*.sql.gz`). The names stay out of the repo.

## 30 Dec 2026: Eva in the private iPhone test app (prepared on the branch, NOT released, NOT built)

- **Do not release without the owner's yes.** If another POS update has to ship first, leave this commit out (`git revert`) or ask.
- How the server knows the test app: an iPhone build made with `iphone_test` ticked in `app-builds.yml` carries `extra.build = iphone-test` and
  says so once, at sign-in. That sign-in is kept as `ios-test`; the app and the POS still show it as an iPhone. From Android the word is ignored, and
  the Android bundle does not contain it.
- Switch: `RA_MOBILE_IPHONE_TEST_EVA_SHOPS` (`0` = off, the default; or shop ids). On only after the owner says Google's paid plan is topped up.
  `RA_MOBILE_APP_EVA` stays off, so Android and any other iPhone build have no Eva.
- A phone that signed in before the server part was live signs out and in once.
- Checked: `RaAppWebTest` compares setup, page list, context, hidden pages and hidden links for Android before and after, with the switch on, word for
  word; Android asking to be the test app; an ordinary iPhone build; a shop not named. iPhone project has the microphone words; the Android project
  still removes the microphone. Not checked: a real iPhone, a call with Eva on it (needs the Apple key and the paid plan).
- Undo: the switch to `0`; or revert the commit. No migration.

## 30 Dec 2026: CRM phone screens LIVE; customer corrections saved

- Owner's yes typed in this chat. `crmphone` 10:38 UTC: 28 of 28 page checks on live, sign-in, stylesheet and font answer 200. Not tried on a real phone.
- `crmnames`: 21 changes, all from a private file (names, roles, three contacts, four clients, six POS links with the shop's services page shut). Read back.
- Undo: `code.tgz` and `db.sql.gz` in `backups/crm-phone-*`; contacts, clients and POS links in `backups/crm-names-20261230-054014.sql.gz`.

## 30 Dec 2026: CRM staff page LIVE

- Owner's yes typed in this chat. `RA_STAFF_MAILBOXES=true`; `crmstaffpage` 10:56 UTC, all page checks pass on live; owner's second sign-in address added.
- First check on live: the POS answered 419 (missing exemption for signed server calls). Fixed in PR 495, live. `crmstaffmailcheck` then asks the real mail server
- Undo: `RA_STAFF_MAILBOXES=false`; `code.tgz` in `backups/crm-staff-page-*`.

## 30 Dec 2026: customer test websites, checkout, payment page and receipts (on the branch, NOT released)

Branch `claude/practical-hamilton-xh61bn`. Sandbox proof only: made-up data, a pretend Stripe, no email sent. No migration, no new switch, no shop's keys read.

- **In-store repair without Stripe:** a shop with no payment settings saved got error 503 on an in-store repair (`repair_payment` was read when none was sent). Fixed in `StorefrontRequests`.
- **Changing the amount or the way to pay:** card and Klarna shared one request key, so the change was refused, and an unpaid payment that ran out left the tab in an endless "retry".
  `RaCheckoutRestart` closes the customer's own unpaid payment at Stripe first, reads Stripe's answer, and only then starts again. A paid or unclear payment is never released.
- **Klarna:** the Stripe page is now asked for in UK English with a billing address. Failures log Stripe's code and request id, never keys or customer details.
  The cause of the 404 at Klarna and of the 30 Dec error is NOT proven: no live Klarna payment was tried.
- **Page after paying:** `payment-status.blade.php` shows status, reference, branch, item, total, paid, balance, Check status and Return to homepage. It says the email was sent only when the mail server accepted it.
  `collection-paid.blade.php` is no longer used and was left in place. The main websites keep their own page.
- **Emails:** one customer email and one shop copy (first recipient of the branch, else of the shop) on every verified test website. A shop with no recipient saved in Website settings gets no copy.
  A receipt missed by a crash is recovered for all verified shops; the ones added now (all but 3 and 27) only for payments of the last 24 hours, so no old email goes out.
- **Pay at Store for postal and at-home repairs** (owner's yes, 30 Dec 2026): offered where the shop allows Pay at Store for repairs, or has saved no payment settings yet. No Stripe keys needed.
  Collect My Device is still paid online only. The booking is saved as payment due, "to be arranged with shop"; the confirmation shows the branch. A shop that switched Pay at Store off for repairs does not get it.
- #496 (own Stripe account must be confirmed before online payment) was merged into `main` with the owner's yes and is in this branch.
- Shared files, small: `phonelabs-collection.js` (title of that choice), `RaLocalBookingPage.php` (which function sends the request).
- Tests: see `RaNormalRepairPaymentTest`, `RaPaidReceiptRecoveryTest`; browser check `node tests/browser/testweb-checkout.cjs` (12 journeys, 390px and 1440px).
- Already failing on `main` before this change: `qa/collection-v2/collection-node-test.js`, `collection-browser-test.js` (at the requested time box) and `testweb-repair-activation.cjs`.
- Rollback: revert the commit and clear compiled views. Nothing in the database to undo. A Klarna payment being opened at that moment may have to be started again.

## 30 Dec 2026: the Plugins page as cards (switch `RA_PLUGIN_CARDS_SHOPS`, test shop only first)

- Every feature, app, marketing plan, AI plan, website product and pay-as-you-go service is a card: a few points, what it works with, and Free or its price. Prices come only from Super Admin; one that isn't saved says "Price to be confirmed" and can't be chosen.
- The owner switches on and buys. Managers may too if the owner allows it (off by default). Everyone else can press Ask; the owner answers at the top of the page and gets a bell notice. A yes is refused if the price changed since the owner saw it. Only the owner switches things off or connects outside accounts.
- Not in the phone app: there the page stays as it was. Other shops are unchanged.
- Tests: `RaPluginCardsTest` (7). Undo: `RA_PLUGIN_CARDS_SHOPS=0`; tables stay. Migration `2026_12_30_200000_create_ra_plugin_requests` only adds.
- 30 Dec: PR 497 live (a3d9a44), full run passed, on for the test shop only; checked on the server: 121 cards, 3 without a price.

## 30 Dec 2026 - Public website on our own domain

- Owner's request: the public sales website also lives on repairagent.uk. The domain's web folder was empty (403) and already had a valid certificate, so nothing was replaced and no DNS was changed.
- Tool: `deploy/cpanel/public-site-copy.php` (actions `publicsitelook`, read-only, and `publicsite`). It copies the live site, swaps the draft privacy and terms pages and the empty contact boxes for the live POS versions, points canonical and sitemap at the new domain, and stops if anything else is on the domain.
- Server check: 22 files read back the same; 17 addresses plus http and www answered as expected; log in, sign up and admin links redirect to the POS and Super Admin; mail record and 3 mailboxes unchanged.
- Not included: the site has no enquiry or demo form, so nothing goes from it to the CRM yet. A price or free mode change updates only the original site; run `publicsite` again to refresh the copy.
- Undo: empty the domain's web folder (keep `.well-known` and `cgi-bin`). Built copies are in `backups/public-site-*`.

## 30 Dec 2026 - Shops and branches added on the owner's request

- Tools: `new-shops-look.php` (read-only), `new-shops-set.php` (plan and apply), actions `newshopslook`, `newshopsplan`, `newshopsset`. The list is a private control file, never in the repository.
- Live: branch 58 added to shop 18, with the two web addresses of the unused shop 50 moved to it; branch 59 added to shop 41; shop 52 made with branch 60. Shop 51 already existed. Shop 50 stays, empty and without an address.
- Every address is off until its DNS record points at the server; the setup then finishes by itself. No DNS change, email or owner login hand-over was made.
- Undo: `backups/new-shops-before-20261230-071524.json` holds the earlier owner of the moved addresses; switch the new branches off in Website settings.

## 30 Dec 2026: test websites, repair methods and collection (on the branch, NOT released)

Branch `claude/hopeful-bohr-8vqpfo`. No migration. Includes `main` with #496.

- Checked and already in place from #489 to #493, so not rebuilt: four repair methods switched in the POS, contact option when charges, coverage or
  payment are missing, collection popup with exact charge and distance, address list, manual address only after "My address is not listed",
  named buildings, editable time windows, exact cut-offs at 3, 5, 7 and 10 miles.
- **Adding a test website without a release**: `RA_TESTWEB_EXTRA_SITES=testweb.<domain>=<shop>:<branch>,...`, sent alone through the `switches` action. Gives
  the site the same repair methods, collection journey, postcode lookup, time windows and owner payment confirmation. The saved site must be
  active and approved with the same shop and default branch. One typo closes the whole list. It switches on no service, charge or payment. Needs
  `RA_POSTCODE_LOCAL_SHOPS` at the full batch. Don't take a site off the list while it has a payment waiting.
- **One shop, one website per branch**: a shop may be listed once per branch. An added website measures distance, takes postal, collection and at-home
  repairs, and shows collection times for its own branch, not the shop's main one. Charges and time windows are still shared by the
  whole shop. Existing websites keep using the main branch.
- **Payment hold, shops 26 and 27** (`RaPaymentAccountHold`): their saved Stripe account was reported as another business's, so no new live payment on
  the main site, test site, till or a payment link until the saved keys are confirmed as that shop's own. Refunds, payment checks, Pay at Store
  and saving new keys still work. This touches one line each in `RaStripePaymentService` and `RaPaymentMethods`.
- `qa/quick-model-switches.sh` was already failing on `main` (it expected 11 sites, there are 14); corrected.
- For the checkout chat: commit `1c19824` also held a Klarna retry that ends the used page at Stripe and opens a new one, with tests. Taken out here
  because that chat owns those files.
- Rollback: revert the merge and set `RA_TESTWEB_EXTRA_SITES=off`. Reverting also lifts the payment hold.

## 30 Dec 2026: test website look, checkout and repair branches released together

- Branches e7e4136 (look), ad1390a7 (checkout and payments) and d71d8f2 (repair ways, collection, payment hold) with `main` 8ae6a33 (#496). No migration, no switch
  changed; `RA_QUICK_MODELS_ALL` and `RA_TESTWEB_EXTRA_SITES` stay off. The iPhone test app part is left out.
- Tests: Feature 1,517 in four parts, Unit 1,315, own list 935 (1 skipped), 276 look checks on 9 saved sites, 12 checkout journeys. No real payment tried.
- Online payment paused for the two shops without their own Stripe keys (`onlinepaypause`); Pay at Store stays. Undo: `backups/online-pay-before-*.json`.
- CRM: empty company details filled on 26 clients (`crmcompany`), backup `backups/crm-company-*.sql.gz`.
- Rollback: revert the merge and clear compiled views. Reverting also lifts the payment hold.

## 30 Dec 2026: the rest of the phone trader's old screens (on the branch, NOT released)

Same switch as parts 1 to 8, `RA_PHONE_TRADE_SHOPS`. Owners and managers of the shops named there; nobody else sees a change.

- **Bulk sale**: Take payment on the left, Pakistani rupees, a Location column, and a label for a product added there. "Sale type shown first" was
  already in Phone settings; it stays Wholesale until the owner picks another.
- **Trade-in**: Finished trade-ins list, accessories (picked or new) that go into stock and onto what the seller is owed, a technician as a place to
  send a device, and ID pictures with the signature before Confirm. Pictures taken for a trade-in nobody confirms are deleted after a day.
- **Deliveries**: how many accessories came with it (a note only, it changes no stock). Labels print by themselves after stock in, trade-in and booking in;
  Phone settings has the switch and the first label size. Not on screens under 701 px. The browser still shows its own print window.
- **Accounts**: mobile, address in lines, income, capital and liability accounts, dates on the account list (balance before, added, paid, balance),
  and Money in and out by type and month. Income and capital are never counted as "you owe".
- **End of day**: a count without a till (written down on its own, moves nothing), break times, and Send by WhatsApp, which only opens WhatsApp
  with the words ready.
- **Book in**: customer, then mobile, as two boxes. Picking either fills the other.
- **Migration (additive)**: `2026_12_31_150000_add_rest_of_phone_trader_screens`: six columns on `ra_trade_accounts`, two on `ra_phone_batches`, two on
  `ra_seller_ids`, four on `ra_phone_returns`, and tables `ra_phone_batch_items`, `ra_staff_shift_breaks`, `ra_day_counts`. Until it runs, every page works as before without the new parts (tested).
- Break times are kept from now on; earlier shifts show the total only. An expense entered with method "other" is left out of Money in and out,
  because monthly costs use it and are paid on their own account.
- Not in the staff phone app: the new boxes are on the web pages only.
- **Returns**: back to Unprocessed; money split between cash, card and bank; an amount kept back (refunded in full, then recorded as money in the same way with a
  credit line, so till, bank and balance agree; one named customer only); A4 paper, 80 mm print, email and a WhatsApp link that lasts 60 days.
- **Delete a delivery**: owner, or a manager with the delete tick. Only while every phone on it is still in stock and it isn't a trade-in. Its IMEIs become `removed` and
  can come in again. Also: Send to a technician from a delivery, and a label file (CSV).
- **Papers** (Invoice wording): logo (made into one small JPEG, kept in private storage `paper-logos`), invoice title, payment type on the A4 invoice, bank details for dollars and
  euros, order delivery address and terms, repair terms, and the shop's own words for a trade-in seller, which are kept with the signature.
- **Phone settings**: where trade-ins go, hide purchase prices while adding, exact accessory search, parts before a repaired device is handed over, customer name on
  receipts, customer shown first, country on a new account. All start as the POS worked before. They are keys in `ra_trade_settings.rules`, so no migration.
- **Reports**: Profit and loss by week, month or year (owner), dates on the trial balance, VAT on IMEIs sold, stock list by VAT type or supplier (never in the buyers' Excel), and
  every phone list sorts by its headings.
- **Fixed**: the shared profit report counted a phone on a bulk return as lost cost while it waited in QC. It now keeps the cost with the shop. Only for phone trader shops.
- Full suite with `main` f7567a63 merged in: 3,667 tests in four parts, 1 skipped. Three `RaSellerIdsTest` failures came from parts sharing one picture folder; alone it passes (8).
- Tests: `RaPhoneRestTest` (21). Browser at 1440 and 390 px with made-up records: trade-in with signature, camera and phone square, booking in, a drawer count,
  logo and wording, a split return with money kept back, its A4 and 80 mm papers.
  Real label printers, a real phone's camera and WhatsApp itself were not tried. MariaDB was not available here; only SQLite was used.
- Left out: accessories below zero (the stock count is one shared column that can't hold a minus), signing in with a username (sign-in is shared by every shop), charts.
- Rollback: revert the merge. The columns and tables can stay. `down()` refuses while pictures of an unfinished trade-in exist.

## 30 Dec 2026: accessory suggestions loaded for every shop

- 962 approved lines loaded into `ra_market_accessory_prices` (`accpricepreview`, `accpriceload`, undo `accpriceundo`). The list, its website names and links stay on the server.
- Suggestions only: shops' prices, drafts, picks and categories compared before and after, unchanged. No Go live; own price search stays off.
- 628 lines have a place on the page's usual categories, 334 do not (packs, sets, film, chargers by watt, cables by length and others), 58 are for models no shop has.
- They show once a shop starts the usual categories; today most shops have not.

## 30 Dec 2026 (afternoon): live chat on test websites, test copy changes, set jobs open to every shop

- **Live chat, PR 499, live f7567a6.** Full suite passed before release (7 feature parts + unit, 1 skipped). `RA_LIVE_CHAT_TEST_ADDRESSES_ONLY=true`, then `livechaton` for shops 3, 19, 20, 21, 22, 26, 27, 31, 39, 42, 43. Checked from the server: the button is on all 11 test websites and on none of the main ones. Eva and AI replies off. No message was sent. Undo: `livechatoff` with those ids.
- **Shop 19's test copies.** `testcopiesadd` (database backed up first) added one return and one open delivery to all three copies; a second run adds nothing. Totals match the old POS. Stock is compared at purchase price, as the old POS does. One older short delivery has been open in the copies since the first load and was left so.
- **Two shops' own websites** (`siteread`, `sitechangeapply`, each backed up in the account's `ra-backups`). One had empty files in its public folder named like five of its pages, which visitors got instead of the pages. Rest: wrong wording, links and a number. Undo: put the shop's own `site-change-undo-<site>-<time>.json` in place of `site-change-undo.json`, then `sitechangeundo`.
- **Five set jobs.** `RA_SHOP_JOBS_SHOPS=all`: the page is there for owners and managers of all 36 approved shops. No job is on except at shop 24, whose messages still go only to its own address. Undo: `RA_SHOP_JOBS_SHOPS=24`.
- **CRM customer list, second pass (30 Dec).** `crmcompanycheck` then `crmcompany` with the owner's private list (not in the repo), CRM database tables backed up first. 41 rows, 8 records changed, 1 POS link added, none overwritten; a second check finds nothing more to fill. Company number and registered director are lines in the notes: the CRM has no field for them. Undo: the affected rows from `backups/crm-company-*.sql.gz`.
- **Authenticator skips (branch claude/keen-mayer-59upyn, 1613449).** Read through and full suite re-run: 3,661 tests, no failures, 1 skipped. Not released; waits for the owner's yes. The migration name still has to go in `expected-pending-migrations.txt` at release.
- **Phone trader screens released (PR 500, live dc228ca).** 3,667 tests, no failures, 1 skipped; migration tried up, down and up on MariaDB; rehearsal passed and database backed up. Seen only by the test shop and the POS test copies. Not tried: a real printer, phone camera, email or WhatsApp. Undo: revert the merge.

## 30 Dec 2026: accessories by kind, model, length and power (switch `RA_ACCESSORY_TYPES_SHOPS`, released in PR 501, off for every shop)

Owner's pictures 34 to 38. Branch `claude/bold-keller-ix2maz`. Off for every shop until the switch is set (`0`, `24`, or `all`); with it off the Accessories tab is as before.

- **Sort them.** When one category holds two or more kinds, the tab offers to sort it. The check page (`/pos/prices/accessories/sort`) shows what was found by name and asks only about the rest; the button counts what will move. Cases and screen protectors are linked to the model in their name. The shop presses it, nothing is sorted for a shop. A list that changed meanwhile is refused. Computer categories and items already in a usual category are left alone.
- **Undo** (30 days) puts items back in their old category with their old links. One the shop moved by hand since then stays. No category is deleted; an emptied one only leaves the page.
- **Types you sell.** The + opens a tick list with the new types, off until ticked, and "Name my own". Unticking only takes the column away.
- **Chargers and cables.** Cables by length, plug chargers by power, wireless and car chargers as short lists. An older price for a plug keeps its item and is never put in a length or power; the shop is asked. A shop that has "Chargers" keeps that name.
- **Tablets** have their own types. **Adapters, memory cards, stands, watch straps, straps and grips, trackers** stand under "You can add" and are made with their first price.
- The loaded suggestions are used as they are. No new load is needed: `ra_price_page.accessory_types.suggested_as` maps our items to the list's words.
- Also fixed, for every shop and without the switch: on a computer, typing a price in the Suggested prices view of Accessories saved it but showed a red error.

Limits checked in `RaAccessoryTypesTest`: names, prices and stock are the same before and after sorting, undoing and ticking; other shops' items and models refused; cashiers get 404; no trade price on the pages or the website list.

Tests (commit `96ca2ac`): `RaAccessoryTypesTest` 16; whole suite 3,662, all passed but 1 skipped (`RaSalesSiteTest` needs `website/posweb/build.py` run first). Migration check on MySQL 8.0 and MariaDB 10.6 passed. Looked at in a browser, computer and phone width, against the pictures.

Count on a test copy with four made-up shops and the approved list (of 962):

| Made-up shop | Before | After | After its own press | More when everything is ticked |
|---|---|---|---|---|
| Usual categories, 229 models | 598 | 654 | - | 260 |
| One mixed list, 134 items, 229 models | 4 | 11 | 709 ("Sort them") | 205 |
| Computer accessories only, 38 models | 0 | 1 | - | 22 |
| No categories yet, 229 models | 0 | 0 | 654 ("Use these categories") | 260 |

48 lines show nowhere: 36 are for phones the made-up shops do not have (iPhone 18 Pro, 18 Pro Max and Duo, Galaxy S27 and S27 Ultra), 5 are for iPads with no clear model or year, 2 for Amazon Kindle, 2 for film cut to size, 2 for creator items, and 1 is a plug charger with no power given. The count for the real shops is printed by `rehearse` (on its throwaway copy, before step 3); it was not run from this branch.

Migration `2026_12_31_150000_add_accessory_types_and_sorting`: two new tables and two empty columns on `ra_catalog_product_details`; added to the expected list.
Undo: set the switch to `0` (at once, prices stay). A shop's sort: its own Undo, before the switch goes off. The migration's `down()` drops only the new tables and columns.

## 30 Dec 2026: phone trader screens, third batch after a live comparison (released in PR 501)

- Built: own places, makes, models and grades; stock against orders with a lowest number per model and a dashboard warning; a trade price per kind of phone; other items by supplier;
  a count of moves by day and model; deleting an account (only at zero; it comes back by itself if money lands on it); supplier refunds in cash, card or bank with something taken off or added;
  type, date, currency, discount, VAT and delivery note on the paper for a supplier; a seller discount and split payment on trade-in; user activity; What is new; charts; a report as a WhatsApp message;
  three roles the owner can rename and tick, and six finer ticks; two more stock checks.
- Settings, all per shop in Phone settings and all starting as before: price on a bulk sale, after saving, opening an IMEI, stock list groups, low models on the dashboard, repair without a price, chart over time, chart of shares.
  Charts and the dashboard warning start switched on. New ticks start allowed, so nobody loses a page.
- Reach: only shops in `RA_PHONE_TRADE_SHOPS` and test copies. No new `.env` switch.
- Migration `2026_12_31_160000` is additive: `ra_unit_details.spot`, two columns on `ra_phone_returns`, tables `ra_phone_kinds`, `ra_phone_order_papers`, `ra_phone_names`. Every older page works before it has run (tested); the new pages say not found until then.
- A payment on account settles repairs oldest first: already so, now with a test.
- Tests: `RaPhoneMoreTest` (15) and one in `RaPhoneRepairsTest`. Browser at 1440 and 390 px with made-up records. Full suite in four parts: 3,683 tests, 1 skipped.
  `RaSellerIdsTest` failed once from parts sharing one picture folder; alone it passes. The run also found that Clear test data did not list the new tables: added, and that part run again.
  Email, WhatsApp, printers and MariaDB were not tried.
- Left out: accessories below zero (one stock count is shared with the till and the website), signing in with a username (sign-in is shared by every shop), videos on What is new (none supplied), the internet address in user activity (personal data, not kept).
- Rollback: revert the merge. The columns and tables can stay; `down()` takes them away. Phones in an own place keep the ordinary place Stock or On hold.

## 30 Dec 2026: phone trader screens, fourth batch after a page by page review (released 30 Dec: shop 24 and the test copies)

- Built: favourites on the till; a known IMEI or barcode fills in the details on Add stock; "Existing models only"; accessories typed or from a file in a delivery; an "Each model" card with average cost;
  print, PDF, email, WhatsApp and Excel right after a sale; a receipt for a payment on an account; a Ledger page; activity on 80mm paper; labels for many ticked accessories; type and currency first on a new account; 18 help guides.
- Customer return: optional reason, a price for each phone, accessories, currency and an earlier date on the paper, and a swap that opens the next sale with the credit. Supplier return: a credit for each phone, and accessories.
- Quick add in a sale takes many IMEIs or an accessory. Bank details and terms can be changed for one sale. Renaming a make, model, grade or place. A list of orders to suppliers with every field.
- An earlier return date is on the paper only. The money, till and VAT stay on the day it was done, so a closed day or a sent VAT return never changes.
- **Fixed**: a sale and its payment saved in the same second could show the payment first on a statement, which gave the wrong balance on a receipt.
- **Changed**: deleting a delivery now takes its accessories out of stock too.
- Reach: only shops in `RA_PHONE_TRADE_SHOPS` and test copies. No new `.env` switch. Help guides need the existing `RA_HELP_GUIDES`.
- Migration `2026_12_31_170000` is additive: columns for a sale's own bank details and terms and for the new return fields, and table `ra_phone_return_items`. Older pages work before it has run (tested).
- Tests: `RaPhoneReviewTest` (17). Browser at 1440 and 390 px with made-up records: add, quick add, sale, return, swap, favourites, labels and renaming. Full suite in four parts: 3,679 tests, 1 skipped, 3 failures.
  Two were `RaSellerIdsTest`, from parts sharing one picture folder: alone it passes. One was `RaMobileTradeTest`, which still expected a return without a reason to be refused. The reason is now optional for the staff app too, so the test was changed; it passes.
  After merging `main` the full suite ran again: 3,695 tests, 1 skipped, no failures.
  Those runs lacked 21 older tests in `RaPhoneRestTest`, which this batch had written over by mistake. They are back (one needed a new label's words), and the full suite ran once more: 3,716 tests, 1 skipped, no failures.
  Email, WhatsApp, printers, a phone camera and MariaDB were not tried.
- Left out: merging two kinds of phone by renaming (refused with a message). Till prices and the price grid belong to another piece of work.
- Rollback: revert the merge. The columns and table can stay; `down()` takes them away.

## 30 Dec 2026 (evening): PR 501 released, live ab58067

- Accessories by type (switch off for every shop) and the third batch of phone trader screens (test shop and test copies only). 3,699 tests, no failures, 1 skipped. All three new migrations tried up, down and up on MariaDB. Rehearsal passed, database backed up, no errors logged since.
- Accessory count on a copy of the real data, of 962 suggestions: today 2 for shops 3, 19, 20, 21, 22; with the switch on 11; after "Sort them" 649, 649, 649, 586, 546, with 44 to 59 items to ask about. Names, prices and stock stayed the same. Shops without categories show 36 to 549 once they start the usual ones.
- `googlekeyproject` (read-only): Google does not name the project for the newer kind of key, so it can't be told from the server.
- Undo: revert either merge; columns and tables can stay.

## Eva in the Android app, version 1.2.0 (30 Dec 2026)

- Owner's words, 30 Dec: go live with Eva on Android phones. `RA_MOBILE_ANDROID_EVA_SHOPS` (`0`, `24` or `all`, off by default) shows her only in a version that says it has her
  (header `X-RA-App: eva`). Asked on every request, so updating the app needs no new sign-in, and the public 1.1.0 (build 60) gets the same answers as before, word for word.
- App: microphone back for Android, version 1.2.0. Still no Bluetooth, location, NFC or phone state. The privacy page's phone-app part follows the switch.
- Tests: `RaAppWebTest` (same sign-in from both versions, a shop not named, iPhone, look only, cashier; the privacy page). The emulated phone check calls her, answers the microphone question and looks for the report button.
- Undo: `RA_MOBILE_ANDROID_EVA_SHOPS=0` takes her out of every Android phone at once. No migration.
- Released in PR 502 (live ccb80e9), 3,701 tests, no failures, 1 skipped. `RA_MOBILE_ANDROID_EVA_SHOPS=all` on. Live, read only (`phoneevanew`): she is there for the new version in eight shops, SPT's look only, billing pages refused.

## 30 Dec 2026: three skips of the authenticator setup for shop admins

- **Switch:** `RA_MFA_SKIPS_ENABLED`, off. Off means today's rule. Switched off again later, setup is required at the next page.
- **Database:** one new table, `ra_mfa_skips` (`2026_12_31_150000`). It must be there before the switch does anything. Rollback drops it, which also forgets the counts.
- **What it does:** an owner or manager with no authenticator sees "Skip for now" and how many skips are left. One skip for each sign-in, three in all, never given back.
  At the fourth sign-in there is no button, and posting to its address does nothing. A new browser session (after two idle hours, for example) counts as a sign-in, as it does for the code.
- **Web and phone together:** the count is on the login. `POST /api/v1/staff/auth/skip` signs the phone in with the `skip_token` that `/auth/login` now sends with `mfa_setup_required`.
  A phone sign-in lasts up to 60 days, as it does with a code, and uses one skip.
- **Sensitive actions** (`RaMfaDeferral::PROTECTED_ROUTES`) need setup first, as in the seven-day window. The window, while open, is used before any skip.
- **No skips:** Super Admins, support identities, a login that has an authenticator or had one before (reset after a lost phone), one whose window a Super Admin ended early,
  and cashiers or technicians the shop's own rule asks.
- **History:** `auth.mfa_setup_later` with `skip`, `left` and `via` (web or app).
- **Setting it up on a POS page inside the app** keeps that phone signed in, so the recovery codes are seen. Other phones sign in again, with a code.
- **Phone app:** the public 1.1.0 has no skip button and keeps showing "Set up two-step sign-in on the POS website first". 1.2.0 has the button (owner, 30 Dec); it works with the switch on or off.
- **Tests:** `RaMfaSkipsTest`. Full suite, 3,661 tests in four parts: 3,656 passed, 1 skipped (a browser test), 4 did not pass at first. One was `RaMobileDeskTest`'s list of
  addresses a look-only phone may use, which now includes `/auth/skip`. Three were `RaSalesSiteTest`, which fails the same on `main` until `python3 website/posweb/build.py` is run. All four passed on a re-run.
  The migration passed the MySQL migrations check on GitHub. A practice POS and a web build of the patched app: web, app, web, then refused on both.
- **Rollback:** `RA_MFA_SKIPS_ENABLED=false`, or revert the merge.
- **Released** on the owner's yes, 30 Dec 2026, together with the app part in version 1.2.0. The emulated phone check skips three times and is refused at the fourth. The app build now fetches Android's native tools again when a download is cut short.
- **Live, PR 503, 612651d.** 3,716 tests, no failures, 1 skipped. Rehearsal passed, database backed up, `RA_MFA_SKIPS_ENABLED=true` set 17:12 UTC. `skipscheck` on the live POS: a made-up owner and manager get 2, 1, 0, then refused (pressing twice in one sign-in uses one); a cashier gets none; nothing left behind. Undo: `RA_MFA_SKIPS_ENABLED=false`.


## 30 Dec 2026: the price grid and the phones, page signs, and Eva on the phone trader menu (released 30 Dec, on for shop 24 only)

Branch `claude/happy-lamport-jph0qx`, with `main` up to PR 503. No migration. Four switches in `config/ra_phone_layout.php`, all `0`; each takes shop numbers or `all`, and only
reaches a shop with the phone trader menu. A test copy is not switched on by itself. `ra-release.sh` has to be told about them before it can set them.

- `RA_PHONE_GRID_SHOPS`. A phone's own price (beside its IMEI) and the product's price were not joined, and the till charged the product's.
  - The till, its search, pasted lists, amount due, Stripe amount and the sale itself now charge the phone's own price, as a bulk sale does. Multibuy and discounts count from it.
    The phone app refuses a phone whose own price differs, before any payment, and says to use the till. The offline desktop till still records what the customer paid.
  - A grid price that goes live asks about phones in stock with their own price: update the ticked ones or keep them. Nothing changes until somebody chooses, and an answer to an old question saves nothing.
    The page Phones and the price grid shows them at any time, with phones the grid has no place for.
  - A new price on the phones reaches the product's price when every phone of that product, at every branch, has that one price. One phone priced by itself changes only itself.
  - A bulk sale uses the trade price instead when the shop chose that in Phone settings. That is the shop's own setting and stays.
- `RA_PHONE_SIGNS_SHOPS`: one line on the stock and price pages, with a link to the other kind. No page removed.
- `RA_EVA_PHONE_LAYOUT_SHOPS`: Eva's guide to this menu (`resources/eva/shops/phone-trader*.md`), page names that say which is which, and searches on those pages.
  With no models on the price grid she is told Phone prices is the one place.
- `RA_EVA_PHONE_CHANGES_SHOPS`: her saves of stock and prices on this menu. **While it is `0` they are blocked in every shop on the phone trader menu, also with the other switches off.**
  This is the one change that shows as soon as the branch is released. With it on, the earlier tap rules apply; new addresses need the tap.
- Eva fixes for every shop: a price box that was held back or waits for a Yes is no longer told as "it already had that price"; a save the POS refused after a Yes is told as refused.
- Her test: 45 requests in `resources/eva/exams/phone-trader.json`. `php artisan ra:eva-exam {user}` asks the real voice model (typed words, no saves, switches untouched); add `--changes` to mark her as if she may save.
  **Not run on the real model yet: no Gemini key in the sandbox.** An AI stand-in with her exact instructions got 44 of 45, and the one miss was the marker not knowing the words "did a customer pay you, or did you pay a supplier";
  the marker was widened. That shows the guide is clear, not that she passes.
- Browser, made-up phones: the question (also at 390 px), the page, the till with a phone's own price, the signs, and Eva's hands with the changes switch off and on.
- Tests: `RaPhoneGridTest` (13), `RaEvaPhoneTraderTest` (6). Full suite with `main` at PR 503, in eight parts: 3,735 tests, no failures, 1 skipped.
  `RaSalesSiteTest` needs `website/posweb/build.py` run first. Parts run side by side need their own `TEST_TOKEN`, or they share one fake picture folder.
- Pages that do a job twice, for the owner to decide (none hidden): Inventory and Products beside Phones by IMEI; Other prices, Products and Price Lists beside Phone prices; Sell To Us beside Trade-in;
  Repairs beside Shop repairs; Customers beside Accounts; the general low stock page beside the one for phones. Parts and accessories still need Inventory, Products and Other prices.
- Not done: the new words are in English only on the Spanish phone pages. MariaDB, a real card payment and the real voice were not tried.
- Undo: set the switches to `0`; revert the merge to give Eva her earlier saves back. Prices already changed stay, with who and when in the phone's history and the audit list.

## 30 Dec 2026: the typed Repair Agent chat does jobs, shop 44 only (PR 504, live f1d4610)

- Owner's yes for shop 44 only; it replaces the 29 Dec decision (typed chat stays as it was) there and nowhere else. `RA_AGENT_TYPED_SHOPS=44`, set 17:50Z.
- No database change. Full suite, no failures, 1 skipped. Rehearsal PASS, backup ok.
- Live, as the test shop's owner and all taken back (`typedcheck`): four typed messages answered by Google in about 2 seconds each, bad spelling included; nothing saved.
- Live, read only (`typedaddress`): typed jobs on for shop 44, off for shops 3, 19, 23, 24. The page and Inventory beside it answer 200.
- Browser, sample shop with made-up Google answers, laptop and phone width: four jobs in a row, the chat stays in AI view with the page beside it; the price and stock card saves on a tap; no page errors.
- Not tried: a real sign-in at shop 44, and Google's own answers in shop 44.
- Undo: `RA_AGENT_TYPED_SHOPS=0`, or revert the merge.

## 30 Dec 2026: phone trader prices and Eva (PR 505, live 2025204), shop 24 only

- `RA_PHONE_GRID_SHOPS`, `RA_PHONE_SIGNS_SHOPS`, `RA_EVA_PHONE_LAYOUT_SHOPS` = 24; `RA_EVA_PHONE_CHANGES_SHOPS` = 0. Full suite, no failures, 1 skipped. Rehearsal PASS, backup ok.
- **Eva's test on the real voice model: NOT passed.** Guiding only: 32 of 44 (five more were right but she said the price in words and the marker looks for digits). Making changes: 30 of 44.
- Must be fixed first: (1, 2) with changes on she presses Set at once instead of asking "grid or phones in stock?"; (18) she says stock is updated while it still waits; (33) she says the shop doesn't buy used phones; (17, 25) she asks a question without opening the page; (14) two pages differ only by a capital letter, "Price lists" and "Price Lists".
- The marker should accept prices said in words, and "receiving or paying it out" (38).
- Undo: each switch to `0`, or revert the merge.

## 30 Dec 2026: one shop's own minutes with Eva, shop 44 at 200 a day

- Owner, 18:41Z: 200 minutes for shop 44, browser and app together. `RA_EVA_SHOP_MINUTES=44:200`. Live calls and push to talk are counted apart, as in every shop, so each has 200. Every other shop keeps 10 (shops 23 and 24: 30).
- The browser and the Android app use the same start address and the same count. No database change. One call still ends after 5 minutes; a new one can start at once.
- Check: `evaminutes`. Undo: `RA_EVA_SHOP_MINUTES=none`.

## 30 Dec 2026: fourth batch of phone trader screens released

- Owner's yes: the test shop and the three test copies only, not shop 19. Reviewed: every new page, button and guide hangs on `RA_PHONE_TRADE_SHOPS` or a test copy; the return reason is optional in the staff app only there; deleting a delivery exists only there.
- Migration `2026_12_31_170000` tried up, down and up on MariaDB. `RA_HELP_GUIDES` was not touched. Live check: `phonepages`.
- Undo: revert the merge. The columns and table can stay.

## 30 Dec 2026: typed chat, second part: tried on the test shop first, HELD

- Owner's yes was test shop first, then shop 44, and to leave shop 44 alone if anything fails. Suite passed. Tried before release with Google's real answers.
- Pass: the two-model price message with stock, as the test shop's owner on a private copy of the code (`typednext`, taken back). The test shop has no cable, so selling was tried in a browser on a sample shop (`typedrelay`).
- Selling: finds the cable, fills the basket, waits for the tap. **Fail:** with "they gave a tenner" next, it started over, never pressed Complete sale again, and wrote "I've completed the sale with £10 cash." No sale was recorded.
- Cause: `RaAgentTyped::honest()` looks only at the newest answer from the page. A `look` after a press that saved nothing carries no `nothing_saved`, so the claim goes through. Live has the same gap. Also: an amount typed while the sale card waits should fill Cash tendered and press Complete sale once, not build the basket again.
- To release after a fix: revert 47f5baf on this branch first, or git will leave the held changes out.

## 30 Dec 2026: typed Repair Agent chat, second part (branch `claude/friendly-lovelace-9delul`)

- Fixes on top of PR 504. The 50 requests: `docs/qa/2026-12-30-typed-agent-50.md`.
- Fixed: two repairs in one message go on one booking; a cashier may add a missing price for a booking; the customer already picked is no longer lost when the booking page is opened again, or typed in twice; one yes books it without asking about the IMEI again; the till is searched with the shop's exact product name (`check_products`); the search result and the tile of one product no longer count as two; it can't say saved, booked or sold while a card still waits; a new product gets a stock code.
- Shared file: `public/js/ra-eva-hands.js`, one line in `press` (the till shows a product twice). Eva on a call gains the same.
- Switch: `RA_AGENT_TYPED_SHOPS`, as before. No new switch. No database change.
- Needs Google on paid use for real shops: a free key stops at 15 requests a minute and 500 a day, and a booking takes about 8 to 16.
- Not tried: the POS's own Google address with a real key from this branch, and all 50 in one run on the final code.
- Full suite on this code: 3,751 passed, 1 skipped, 0 failed.
- Undo: revert the merge, or `RA_AGENT_TYPED_SHOPS=0`.

## 30 Dec 2026: typed chat, false "I've completed the sale" fixed (branch `claude/friendly-lovelace-9delul`)

- Found by the Main chat before release: with "they gave a tenner" typed while the sale's card waited, the chat started over and wrote that the sale was completed. Nothing was recorded. Live at shop 44 has the same gap.
- Now it says saved, sold, booked, paid or done only when the POS has said so in that job. The record is kept on the server, so a look or a new page in between changes nothing. Any other such sentence is taken out and the person is told that it isn't saved.
- Something typed while a card waits: the old card is put away unsaved, the box is filled, and the same button brings a new card. The tap on Yes is still theirs.
- The till is not opened again with things in the basket, and the chat is told what is in it.
- After a tap, an error on the page now counts as not saved. This one is in the shared `ra-eva-hands.js`, so Eva on a call gets it too.
- Checked in a browser with scripted answers (Google's free key was used up): the wrong steps of that day no longer claim a sale; the right ones sell on the tap, stock 40 to 39. Not yet tried with Google's real answers.
- Full suite in four parts: 3,770 passed, 1 skipped, 0 failed. No database change, no new switch.

### 30 Dec 2026: typed Repair Agent chat, second part, released (PR 508, live 1b3fefe)

- The held fault is fixed: the chat says a thing is saved, sold, booked or paid only when the POS has said so.
- Tests: full suite clean (1 skipped), 134 extra tests OK.
- Google's real answers, sample shop, real browser: "sell a usb c cable cash", "they gave a tenner", tap Yes: one sale recorded, stock 40 to 39. The same without the tap, then "is it done?", "ok thanks" and "yes": it says each time that the card waits, and nothing is sold.
- Test shop: the new code tried from a private copy before release (prices and stock saved, taken back). It has no cable product, so no sale was tried there. After release: four typed messages answered.
- Switch: `RA_AGENT_TYPED_SHOPS=24,44`. All other shops unchanged. Not tried: a real sale at shop 44.
- Roll back: `RA_AGENT_TYPED_SHOPS=0`, or revert the merge of PR 508.
## 30 Dec 2026: limited trial of the typed chat for the other shops (branch `claude/friendly-lovelace-9delul`, after 97f3812f)

- Owner: "For all other chats, make the type chat limited for trial", "and they can switch to upgrade anytime". The 10 a day and 14 days were passed on by another chat and are settings until the owner confirms them.
- Off. `RA_AGENT_TYPED_TRIAL_SHOPS` (blank: nobody; "24" or "all"), `RA_AGENT_TYPED_TRIAL_MESSAGES` (10 a day for the whole shop), `RA_AGENT_TYPED_TRIAL_DAYS` (14, from the shop's first typed message or call, counted by the same day as the other limits).
- Not on the trial: shops in `RA_AGENT_TYPED_SHOPS` (full use, as shop 44 has) and shops with a Repair Agent plan (their plan's own messages).
- It needs the chat itself (`RA_AGENT_CHAT_SHOPS`), `RA_AGENT_PRO` and the Google key. It does not need `RA_EVA_HANDS_SHOPS`, so Eva still can't work the POS on a call there.
- `RA_AGENT_TYPED_TRIAL_EVA_MINUTES` (10): calls and push to talk together, for the whole shop, over the whole trial. In trial shops it replaces the 10 minutes a day each. Shops with their own minutes (`RA_EVA_SHOP_MINUTES`) or the longer ones (`RA_AGENT_PRO_VOICE_LONG_SHOPS`) keep those. The owner's words: "we are giving them 10 minutes free".
- Open: while `RA_EVA_TEST_LIMITS` is on, a shop that takes a plan gets the 10 test minutes a day, not its plan's minutes.
- Used up or ended: it says so, opens the closest page beside the chat and does the simple jobs. Support still reads every message. A message Google did not answer is not charged.
- "Upgrade" under the chat asks our team in that same chat. Nothing is bought or changed by it.
- Migration `2026_12_31_180000_add_typed_chat_trial`: three columns on `ra_agent_shops`. Up, down and up tried on SQLite only. Add it to `expected-pending-migrations.txt` and the switches to `SWITCH_ALLOW` at release.
- Full suite in four parts, with main as of 30 Dec 21:30 UTC merged: 3,772 passed, 1 skipped, 0 failed. Looked at on phone and computer width.
- Owner's answers, 30 Dec: the days start with the shop's first typed message or call; shops on a plan skip the trial; Google paid use is on (not checked from this branch). The trial is approved for ZZ Test Shop Claude only.
- Undo: `RA_AGENT_TYPED_TRIAL_SHOPS=` blank, or revert. The columns can stay.

### 30 Dec 2026: typed chat trial for other shops, released OFF (PR 509, live 1301d7f)

- Tests: full suite clean (1 skipped), 136 extra OK. Migration 2026_12_31_180000 up, down and up on MariaDB, then run live.
- `RA_AGENT_TYPED_TRIAL_SHOPS` is not set, so no shop has the trial; the switch tool accepts only `0` and `24`. Turning it on needs the owner's yes.
- Checked live: typed jobs still at shops 24 and 44 only; every shop's minutes with Eva unchanged.
- Note: `RA_EVA_TEST_LIMITS` is on by default. While it is on, a shop with a paid plan gets the daily test minutes, not its plan's minutes.

- Trial switched on for the test shop only (24), 30 Dec 21:48 UTC, on the owner's yes: `RA_AGENT_TYPED_TRIAL_SHOPS=24`, `RA_AGENT_TYPED_SHOPS=44`, `RA_AGENT_PRO_VOICE_LONG_SHOPS=23`. Undo: `0`, `24,44`, `23,24`.
- Rehearsed on the live system, all taken back (`typedtrialcheck`): 10 a day shared by two people, the used-up answers, one pot of 10 minutes for calls and push to talk, day 14 and day 15, no change at three other shops. Not tried: a real voice call, and running out inside a real sale.
- Other shops wait: the POS still uses the Google key saved on 24 Dec, so paid use can't be confirmed.
- Server tools added 30 Dec, each used once on the owner's yes: second owner login for a shop (`ownerloginadd`), one approved email from the support mailbox (`supportmailsend`), one shop's online payment paused and put back from a saved copy (`labspaypause`, `labspayback`; paused 22:14 to 22:16 UTC, now as before).
## 31 Dec 2026: bank transfer for Eva top-ups and Repair Agent plans (branch `claude/beautiful-newton-md4bbb`, after 1301d7f with `claude/friendly-lovelace-9delul` merged)

- Owner: "give them option to send the top up amount or the payment subscription amount into the bank transfer. And can you generate the reference number for me, please?"
- **Off for every shop.** `RA_BANK_TRANSFER_SHOPS` (blank or `0`: nobody; `24`; `all`). `RA_BANK_TRANSFER_STAFF_USER_IDS` (blank): platform staff who are not Super Admins but may press Received. Someone from a shop never can.
- Also hidden until the owner types our bank details, while **Keep it free** is on, on test copies and in the phone app. Top-ups also need Eva on in that shop and at least one top-up added. Super Admin's Bank payments page lists what is still missing.
- **Shop owner:** Billing > Top-ups and plans by bank transfer, and Pay by bank transfer on the four Repair Agent plans. Shows amount, reference and bank details with copy buttons; "Waiting for your payment", then "Paid". "Upgrade" in the typed chat trial opens the plans instead of only asking our team.
- **Super Admin > Bank payments:** shop, amount, reference, date, Received, Not received, who pressed what and when. A late payment can still be marked Received. Received can't be undone there.
- **Bank details and top-ups** (Super Admins only): the details need the password again, are encrypted in the database, and are not in the code or the logs. No top-up price or minutes come with the code: **the owner sets them.**
- **References:** EVA, shop number, payment number (`EVA00080001`), one for every payment, never reused, at most 18 letters and numbers. The database refuses a second one.
- **Top-up minutes** are the owner's, for calls and push to talk together, used after the usual minutes, with no end date. A call that never tells us it ended counts in full (5 minutes, or 10 for push to talk), as the usual minutes do.
- **Plans:** Received sets the plan and its tier (Plus is the tier called Premium), replaces an older Repair Agent plan and ends the typed chat trial. While a bank payment waits, "Mark subscribed" is refused. Cancelling the plan in Marketing plans takes the tier off again.
- **Each month:** `ra:bank-renewals` (06:13 daily, only when the switch is on) makes the next payment 7 days before the month ends, at the price the shop chose. An unpaid month shows as Late. **The plan is not cut off by itself:** the owner has not said what should happen.
- VAT is added only if it is on in Commissions & billing, as on our statements.
- Card payment later: `RaBankTransfer::start()` is the one place that starts what was paid for. No card payment is built here.
- Not covered: the monthly POS statements and the single marketing services. Still open from the trial: while `RA_EVA_TEST_LIMITS` is on, a paid plan gives the 10 test minutes a day, not the plan's minutes.
- Migration `2026_12_31_190000_create_ra_bank_transfers`: five new tables, nothing existing changed. Up, down and up on SQLite and MariaDB 10.11. At release: add it to `expected-pending-migrations.txt` and the switch to `SWITCH_ALLOW`.
- MariaDB, at the same moment: six top-ups got six references; six presses of Received added the minutes once.
- Tests: `RaBankTransferTest` (10). Full suite: 3,783 tests, no failures, 1 skipped (the sales site built first with `website/posweb/build.py`). After that run only the colour of the Top up link in the chat changed; `RaBankTransferTest` and the `RaAgent` tests were run again (56 passed). `RaAgentTypedTest`'s ten-minute trial test sometimes fails by one second (359, not 360), also without this change. Looked at on phone and computer width with made-up details.
- Clearing a shop's test data leaves these payments and minutes alone (`config/ra_clear_test_data.php`). Not tried: a real bank payment, a real call on topped-up minutes, the live server.
- Undo: `RA_BANK_TRANSFER_SHOPS=0` hides it (payments already made can still be seen and answered, and topped-up minutes still work), or revert the merge. Leave the tables: they hold payment records.

## 31 Dec 2026: screen protector and phone cover in every repair booking (branch `claude/clever-newton-s44e7w`, from cb23fa4)

- Owner: screen protector £9.99, cover £9.99, both £17.99, one click each, on every phone, tablet and iPad, on the test websites, with the prices kept in the POS.
- **Off for every shop.** `RA_REPAIR_EXTRAS_SHOPS` (`0` or blank: nobody; `24`; `all`). Even when on, only test addresses show it (`RaDedicatedStorefront::testAddress()`: `testweb.`, preview-only and theme preview addresses). Main websites, the customer app and connected apps are unchanged.
- **POS > Repair booking offers:** three prices for every phone and tablet, owner only. An empty price stops offering that item. "Both" can't be more than the two added together.
- **One model:** follow the shop's prices, its own price, or not offered. A model's own price keeps the old rule (customers pay half the regular price) and then the price for both is not used.
- A model where an item has no saved price follows the shop's prices. A saved price that was switched off stays off.
- **Booking, both looks:** three boxes, nothing ticked; ticking the two one by one gives the price for both. The words say phone, tablet or iPad. Laptops, watches, consoles and the like are left out.
- The server works out the price again; a different total is refused. Both together are saved as one line, for example "Screen protector and iPad cover £17.99", in the booking, Website requests and the customer's email.
- Migration `2026_12_31_200500_create_ra_repair_booking_prices`: one new table, nothing existing changed. At release: run it **before** the switch, add it to `expected-pending-migrations.txt` and add the switch to `SWITCH_ALLOW`.
- Tests: `RaRepairExtrasTest` (7), `node tests/browser/repair-extras.cjs` (334 checks, both looks and the enrolled test-site layers, phone and computer width, made-up shop).
- Full suite in four parts: 3,790 tests, 1 skipped. Two failed while the parts ran side by side: `RaGrowTest` shared clip (its whole part passed when run again) and the `RaAgentTypedTest` ten-minute test (the known one-second fault; passed alone three times).
- `testweb-checkout.cjs` passes. `testweb-catalogue-ux.cjs` and `testweb-basket-ux.cjs` stop with the same errors on main and here, at a different place each run.
- Not tried: a live test website, a real email, MariaDB (migration up, down and up on SQLite only), online payment with an extra added. The old `testweb.phonelabsburnley.co.uk` page does not get the three choices: it is not a signed site.
- Undo: `RA_REPAIR_EXTRAS_SHOPS=0`, or revert the merge. The table can stay.

## 31 Dec 2026: one Buy and Sell checkout on every shop's test website (branch `claude/epic-faraday-3ziwis`)

- Owner, on 5G Connect's test website: the sell page "let me check out with the sell option only. So it forgot that I was trying to buy a device also."
- Cause: the exchange was locked to Phone Labs. Other test websites said "a purchase and a sale are separate requests".
- Dot's exchange opened to other shops, not rebuilt. **Off for every shop:** `RA_BUY_SELL_SHOPS=0`. Phone Labs keeps its own two switches and payments. How it works, bank details, privacy words, release and undo: `docs/phonelabs-exchange.md`.
- Phone Labs' exchange, when it is switched on, gets the new page and the agreed price at the check too.
- Migration `2026_12_31_210000_create_ra_exchange_payouts`: one new table. Up, down and up on SQLite and MariaDB 10.11, where `RaBuySellCheckoutTest` also passes.
- Shares with sample stock work: only reads products, stock and sell prices. A shop needs at least one priced sell device and one in-stock device to buy, or the offer does not show.
- Tests: `RaBuySellCheckoutTest` (10, one of them 12 journeys in real Chromium: from buy and from sell, customer owes, shop owes, even swap, back and forth, refresh, computer and phone width, no online payment). `RaPilotExchangeTest` (12) with its six browser journeys. Stripe was simulated: no real payment, payout or customer.
## Bank transfer released, on for shop 24 only (30 Dec 22:23 UTC, PR 510, live cb23fa4)

- Full suite clean (1 skipped), 94 extra tests OK; migration ran live. `RA_BANK_TRANSFER_SHOPS=24`.
- Live check (`banktransfercheck`, taken back): Super Admin pages open; practice top-up at shop 24 got a reference, added its minutes on Received, once only when pressed twice.
- Hidden from shop 24 too until the owner saves bank details and while Keep it free is on.
- Before other shops: `RA_EVA_TEST_LIMITS` still gives a paying plan 10 minutes a day instead of the plan's own (seen in the check).
- Undo: `RA_BANK_TRANSFER_SHOPS=0`, or revert the merge; keep the tables.
### Added the same day: the payment screenshot goes to Eva, and our team answers in the CRM (same branch)

- Owner, on the same call: "they will mention that reference number in the payment. And they will send the screenshot to Eva maybe, and she will forward it to the CRM for us to verify."
- **Shop owner:** in the chat with Eva, Add file, pick the picture, then press the payment it is for. Eva answers with the amount and reference. Up to 5 for each payment. It starts nothing. A payment marked Not received goes back to Waiting, so it is looked at again. No AI reads the picture. Not in the phone app; the owner only.
- **CRM > Bank payments** (`crm/bank-payments`, people with `finance.manage` or `finance.authorise`): shop, amount, reference, date, screenshot, Received, Not received, who pressed what. Received starts the top-up or plan in the POS. The payment and the picture stay in the POS; the CRM asks for them with the signed connection Train Eva uses and stores only its audit log. No CRM database change.
- Super Admin > Bank payments still works and shows the same screenshots and answers. A CRM person is shown there as "Amy (CRM)".
- Switch: `RA_BANK_TRANSFER_CRM` (off) opens the POS's signed address to the CRM page. The chat part follows `RA_BANK_TRANSFER_SHOPS`.
- Migration `2026_12_31_200000_create_ra_bank_transfer_pictures`: one new table, and a name column on our own `ra_bank_transfer_events`. Up, down and up on SQLite and MariaDB 10.11.
- Pictures are made smaller, encrypted and kept in private storage. **They are not deleted by themselves:** nobody has said how long to keep them.
- Nothing alerts the team when a screenshot arrives; they open the page.
- Tests: full suite 3,787, no failures, 1 skipped. `RaBankTransferTest` (now 14) and `BankPaymentsTest` (4) in the stand-in CRM from `claude/kind-dirac-dcyuf8`, as the CRM's own source is not here. Also run together in a browser with real signed calls: screenshot sent in the chat, seen in the CRM, Received pressed there, plan started. **Not tried on the real CRM:** `install.php <crm> --check` says whether its files are as expected; `check.php <crm>` draws the page.
- Undo: `RA_BANK_TRANSFER_CRM=false` closes it to the CRM; for the CRM page, put back its `routes/web.php` and `resources/views/layout.blade.php`. Leave the table.
## 30 Dec 2026: Eva reads any Excel file in the typed chat, and one upload template (branch `claude/amazing-volta-nzeu66`)

- Owner: "Yes, any Excel file", and "make one stock upload, repair upload, and everything upload option template".
- **Off for every shop.** `RA_AGENT_FILES_SHOPS` (blank or `0`: nobody; `24`; `all`). Questions about a file, and working out unusual headings, also need the typed chat on in that shop (`RA_AGENT_TYPED_SHOPS` or the trial); without it only plain headings are understood. While off, Add file takes only the stock template, as before.
- **Reading:** xlsx, xls and csv. Eva answers questions about the file; the POS does the searching and sums, not the AI. Nothing changes in the POS.
- **Converting:** the file becomes our template, with a card that shows what would change (old and new), what was corrected, how each column was read, and the rows only the person can answer. A missing price or quantity, a false IMEI or an unknown model is asked, never filled in. A bare "Price" is asked: selling or cost.
- **Loading** needs a tap on Load on that card. A typed "yes" does not load. If the POS changed since the card was shown, that row or card must be looked at again. Rows still waiting for an answer stay out.
- **One template:** tabs for products and stock, repair prices, trade-in prices, customers, repair jobs and past invoices. A person gets only the tabs their role may load. It is built on the stock, price, trade-in and switch import code that exists; customers, jobs and invoices go in through `RaSwitchImport`.
- **Words in a file are data.** The AI only names which column is which, from the headings and first 10 rows of each sheet with customer details hidden, and its answer is dropped if a column or field does not exist.
- **Kept:** the file's rows are held encrypted for 2 hours, then gone. The chat keeps the name and the numbers. The audit log keeps old and new prices (`agent.file_prices`). Stock changes have the usual receipt.
- **Limits:** 2 MB, 2,000 rows, 40 columns, 10 sheets. It saves about 250 rows at a time from the one tap. If the browser is closed part way, the saved part stays and the card shows the rest as still to load.
- **Speed**, 2,000 rows on SQLite in the sandbox: read 0.4 s, convert 0.3 s, each part of the load under 1 s, at most about 210 MB of memory for the whole test process.
- **AI use**, worked out from the text that is sent, not billed: Eva's model about 0.15p for a usual file it has to work out, under 3p for the widest file allowed, nothing when the headings are plain. The number of rows does not change it. A question about a file costs about 0.1p more than another message. It counts towards the shop's monthly AI limit, and in a trial shop working out a file uses one trial message.
- **Claude for the converting is built but off.** It needs `RA_AGENT_FILES_READER=claude`, `RA_AGENT_FILES_CLAUDE=true` and a key under Anthropic in Super Admin, Accounts. If it fails, Eva's model does it. The owner decides.
- **Shared with bank transfer payments:** main with PR 510 is merged here without conflicts. Payment screenshots to the CRM are not on main yet. Both touch `RaAgentChatController::file()` (one line here, only for shops named in the switch), `_chat.blade.php` and `attach()`/`send()` in `ra-agent.js`. Images still go the old way.
- No migration. At release add `[RA_AGENT_FILES_SHOPS]='0|24'` to `SWITCH_ALLOW`.
- Not tried: real answers from Google or Claude (the key in the build environment was refused, so tests use made-up answers), the live server, files on a call (not part of this).
- Tests: `RaAgentFilesTest` (18), also on MariaDB 10.11. Full suite in four parts with main at cb23fa4 merged: 3,801 tests, 0 failed, 1 skipped (the sales site built first). Looked at on computer width, phone width and in the corner chat with made-up files.
- Undo: `RA_AGENT_FILES_SHOPS=0`, or revert the merge. Prices and stock already loaded stay; the old prices are in the audit log and the counts on the stock receipt.

## Payment screenshots and Excel files released (30 Dec, PR 513 and 514, live beb892c)

- **Mistake, put right:** PR 512 (22:42 UTC) carried the iPhone test app's Eva part instead, because a merge had failed and the release went on. Its switch was off, so nobody was affected. PR 513 took it out two minutes later. The release script now stops unless the code is the tested commit.
- **On for shop 24 only:** `RA_AGENT_FILES_SHOPS=24`. **Off:** `RA_BANK_TRANSFER_CRM`, `RA_BANK_TRANSFER_WHILE_FREE`. The CRM page is not installed.
- `RA_BANK_TRANSFER_WHILE_FREE` lets bank transfer show while everything else is kept free. A shop that paid for a plan gets the plan's minutes when they are more than the test minutes.
- **Fault found on live, fixed in PR 514:** Google refused every typed question while files were on, because `upload_template` had an empty list of settings.
- Live check (`agentfilescheck`, made-up files, taken back): plain headings need no AI, odd ones are worked out by Google, totals right, a typed "yes" loads nothing, a tap on Load does.
- CRM check (`crmbankcheck`, read-only): files as expected, POS link there, two people may answer. The page's 4 tests pass in a copy of the live CRM code. Not installed.
- Full suite clean (1 skipped) before each of the two.

### When the trial ends, Eva offers the plans in the chat (same branch, main at cb23fa43 merged in)

- Owner, when asked for top-up prices: "when the EVA is EVA's trial is expired, we offer them to buy EVA Lite, EVA Premium, or whatever the plans we have ... let them choose and pick one plan, and once they choose it, we give them option to pay that plan through bank transfer. With the reference number, and that's it." So **no top-ups are sold for now**: with none added in Super Admin, nothing about them shows.
- Already there: Upgrade opened the plans page, and picking a plan gave the bank details and a reference. Missing: after the trial Eva only said "You can upgrade at any time".
- Now the shop owner gets a card with the four plans, their prices and Choose, which goes straight to that payment's page. It comes when they type after the trial has ended (once a day in each chat), when they try to call or talk with the trial minutes used up, and when they press Upgrade (which no longer opens the plans page by itself; the card links to it).
- Names and prices are read from Super Admin > Marketing plans each time. They were not changed: Lite £9, Standard £19, Plus £39, Pro £99.
- Shown only where bank transfer is open to that shop (`RA_BANK_TRANSFER_SHOPS`, bank details saved, Keep it free off, not a test copy, not the phone app). Everywhere else the old words stay. Staff are not shown it. Old cards go once the shop has a plan.
- No database change and no new switch. Undo: revert the commit, or `RA_BANK_TRANSFER_SHOPS=0`.
- Tests: full suite 3,788, no failures, 1 skipped. After it was started, only the card's styling and which form the message box uses were changed; the browser check was run again on that: call with no minutes left, type after the end, Choose, payment page with £19 and its own reference, on phone and computer width.

## Repair extras, plans in Eva's chat, Eva on cost released (30 Dec, PR 515, live 96aaafa)

- **Off:** `RA_REPAIR_EXTRAS_SHOPS`, `RA_EVA_EXPRESSIONS_SHOPS` (its branch had it on by default; now `0`), `RA_BANK_TRANSFER_CRM`, `RA_BANK_TRANSFER_WHILE_FREE`. `RA_AGENT_FILES_SHOPS` and `RA_BANK_TRANSFER_SHOPS` stay at 24.
- **On:** Eva's answer to "you're expensive". Plans in the chat show only where bank transfer is open.
- **Test list put right:** the full-suite list had missed 13 newer test files (they had been run by name in their own batches). It now picks up any new file by itself.
- Tests: full suite clean (1 skipped), the 13 files 172 tests clean, browser 334 checks, migration up/down/up on MariaDB.
- Undo: the switches to `0`, or revert the merge. Keep the table.
## 31 Dec 2026: sample stock on the test websites (branch `claude/zealous-wright-k11p86`)

- Owner: "just for the test websites … these test stocks are not going live."
- **Off for every shop.** `RA_TEST_SAMPLE_STOCK_SHOPS` (blank or `0`: nobody; `43`; the eight shops with no stock; `all`). What it does, release steps, undo and limits: `docs/test-website-samples-20261231.md`.
- Later the same night: "add 10 products to buy, sell and accessories to all test websites … And show those products onto the landing page also." Done: 10 in each section, also on the Buy, Sell and Accessories landing pages. A section with the shop's own stock still shows that only.
- Made-up devices and accessories on a signed `testweb.` address only, labelled, in a section where the shop has nothing of its own. They exist only in the code, never in stock, price or order tables.
- Pay at Store only, also with online payment live. Orders are marked TEST in POS > Website requests, move no stock, send no email and are deleted after 30 days.
- Migration `2026_12_31_210000_create_ra_sample_orders`: one new table, nothing existing changed. Up and down on SQLite only; not tried on MariaDB.
- Tests: `RaTestSamplesTest` (14): main domain, going live, a shop with real stock, payments, every other table unchanged by a sample order, branch access, retry, 30 days. Taking out any one of five safeguards makes it fail. Full suite with main at beb892c1 merged: 3,822 tests, 1 skipped, 1 failure: the `RaAgentTypedTest` ten-minute test, out by one second (359, not 360), the timing slip noted above. Run nine more times it slipped 3 times, and 1 time in 6 on cb23fa43 without this change. No other failures (run in three parts; the sales site built first with `website/posweb/build.py`).
- Browser: buy, accessories and sell to the receipt at 1280 and 390 px, on the standard page against a local server and on saved copies of eight shops' test pages (Phone Labs included), replayed offline. 5G Connect has its own stock everywhere and stays as it is.
- Not tried: the live server, and the test addresses whose pages were not saved.
- Undo: `RA_TEST_SAMPLE_STOCK_SHOPS=0`, or roll back the migration and revert the merge.
- Full suite in four parts, main 431a37d merged, browser tests on, sales site built first: 3,817 tests, no failures, none skipped. Switch scripts `qa/phonelabs-exchange-switches.sh` and `qa/quick-model-switches.sh` passed. Looked at on computer and phone width. Not tried: a live shop's stock and prices, a real payment.

## Sample stock and one Buy and Sell checkout released, both off (30 Dec, PR 516, live 443d4d1)

- **Off:** `RA_TEST_SAMPLE_STOCK_SHOPS`, `RA_BUY_SELL_SHOPS`. Test websites only. Shop 3 keeps its own exchange switches.
- Merged together: a basket of samples now shows no part of the trade-in offer.
- Tests: full suite clean (2 skipped); the skipped browser journeys were run on their own and passed (22 tests); sample journeys at 1280 and 390 px. Both new tables created on MariaDB; only the sample orders one was also rolled back and put back there.
- Undo: both switches to `0`, or revert the merge. Finish or cancel open exchanges first.

## A booking the website did not answer: on for shop 3's test website only (31 Dec)

- Owner: "Build and test it", then "Put it live" (30 Dec, 23:50 UTC) for shop 3's test website only. Other shops need their own yes.
- Found: shop 3's failed booking on 30 Dec never reached its website. The page showed a short message that went away, and a refresh lost everything.
- Now, on the shop's own signed test website only: a message that stays, the details kept through a refresh (this browser tab only, 30 minutes at most, removed once booked), and Try again.
- The same details tried again use the same key, so the POS gives back the same booking or payment. If something was changed, the page first asks whether the first one arrived (`request_state`, by the tab's secret key) and does not send a second.
- Switch `RA_BOOKING_RETRY_SHOPS=3` (`0`, `3` or `all`). No migration.
- Tests: `RaBookingRetryTest` (2) against the real booking code; `tests/browser/booking-retry.cjs`, 192 checks on a private copy of the shop's page at 1280 and 390 px, with a pretend shop. Not tried: the real visitor check, a real payment, the live server, collect and return.
- Undo: the switch to `0`, or revert the commit.
## 31 Dec 2026: phone trader screens matched to the old POS, words and order (branch `claude/dreamy-thompson-xxlnp2`, NOT released)

Owner: "screen by screen matching, word by word matching, and the sequence should also match". Every page, with what is matched, different on purpose, not possible or waiting: `docs/qa/2026-12-31-old-pos-match.md`.

- **Source**: the owner's list "exact words and order" (31 Dec: the left menu and part 1) and the owner's capture of the old lists (24 Nov). Both private. No word was made up. Part 2 of the list, all other pages, was not written yet.
- **Switch** `RA_PHONE_MATCH_SHOPS` (`ra_phone_layout.match`), default `0`, only for a shop with the phone trader screens. A test copy is not on by itself; `ra-release.sh` has to learn the name and the shop numbers.
- **With it on**: the whole left menu and quick links in the old order; the headings of 26 lists, old columns first; three page titles; the sale page "Create New Bulk Sales" with its pop-ups; the Activity Report with Simple, Detailed, Sale, Sale & Purchase, Purchase and IMEIs Sold. A report figure is shown only when our records give it for certain.
- **Fixed without a switch, phone trader shops only**: Price grid, Prices > Buy and Buy and sell prices said "No brands yet" to a trader whose phones only came in by IMEI. They now list the phones in stock with their own price and count under the grid. Own branches only, no cost.
- **Changed for every phone trader shop, switch or not**: `PhoneReports::lines` and `backLines` read three more columns each (no change to any figure or page).
- **Waiting for part 2 or an answer**: dashboard, the other forms and their buttons, Monthly Sales Spreadsheet, Cash Account Balance, Account Activity, the returns-adjusted profit block; and six meanings to confirm (in the table file).
- No migration. Eva's guide still uses our names: keep `RA_EVA_PHONE_LAYOUT_SHOPS` off for a matched shop. (Her guide has both from the next release of `claude/happy-lamport-jph0qx`; then both can be on.)

- **Waiting for part 2 or an answer**: dashboard, the other forms and their buttons, Monthly Sales Spreadsheet, Cash Account Balance, Account Activity, the returns-adjusted profit block. The six meanings read from old labels were confirmed by the owner on 31 Dec (in the table file).
- No migration. Eva's guide still uses our names: keep `RA_EVA_PHONE_LAYOUT_SHOPS` off for a matched shop.
- Tests: `RaPhoneMatchTest` (5), `RaPhoneSaleMatchTest` (6), `RaPhoneActivityMatchTest` (8). Full suite on the final code with `main` at PR 516 merged in, four parts, SQLite: 3,865 tests, no failures, 2 skipped (the two browser journeys that need `RA_EXCHANGE_BROWSER`, in `RaPilotExchangeTest` and `RaBuySellCheckoutTest`). `RaSalesSiteTest` needs `website/posweb/build.py` run first. MariaDB was not available here.
- Rollback: `RA_PHONE_MATCH_SHOPS=0` puts every word and order back at once; revert the merge for the price pages. Nothing is saved differently.

## Phone trader screens in the old order and words released; new shops' certificates (31 Dec)

- From `claude/dreamy-thompson-xxlnp2` d290640. Switch `RA_PHONE_MATCH_SHOPS`: on for the three test copies only (31 Dec). The test shop waits: Eva's test runs there, and her guide to that menu still uses our names.
- The booking fix above was not in this release; it came in the next one, after its own yes.
- New shops' set-up asked for certificates with a call our hosting key may not use, and stopped. It now uses the account's own certificate button.
- A domain that moved to new name servers can look unconnected to the hosting for up to two days. `setuponelook` / `setuponerun` take the addresses from public DNS for one named domain.
- Undo: `RA_PHONE_MATCH_SHOPS=0`; the rest by reverting the merge. No migration.

## 30 Dec 2026: Eva on the phone trader menu, after her first real test (in `main` with PR 518; the old POS words part is on the branch)

Her test on the real voice model, shop 24: 32 of 44 with her saves off, 30 of 44 with them on. She did not pass, so `RA_EVA_PHONE_CHANGES_SHOPS` stays `0`. No migration and no new switch.

- Read from both sets of marks: 5 of the 12 misses with saves off were hers being right in words ("two hundred and eighty pounds"). The rest came from the general guide, which says do it without asking, sends phone buying to
  Customer Buyback, and says a trader mostly buys "parts or accessories"; and from two pages with nearly the same name.
- **The POS now asks which price.** `open_page` on Phone prices, Price grid or Buy prices opens only once she has said it is just to look, or for the trade price, or which place the person named, with their words.
  Otherwise nothing opens and she is told what to ask. Only for shops on this menu that have models on the price grid. Checked in the browser code, not left to her memory.
- Five lines of the general guide change for these shops only, and the test fails if the general guide loses one of them. A short list of what matters most is now the last thing she reads.
- Usual pages that double one on this menu have another name in her list, such as Orders to suppliers and Till carts kept for later. The pages themselves are not changed.
- **Gap closed:** the typed chat (PR 504) did not say who was asking, so on this menu it could have saved stock and prices while her switch was off. It now follows the same switch, its two saving jobs and loading a file from the chat too.
  Shop 44, the only one with that chat, is not on this menu, so nothing changes there.
- Her marking: amounts in words count; a page name counts as it does in the POS. Stricter: saying a thing is saved is always wrong, also when the rest was right, and so are "we don't buy phones", "there are no drafts"
  and "I've opened" with nothing open. The answers she gets in the test are now the POS's own words.
- Practice with a small AI stand-in, last runs 44 of 44 with saves off and 43 of 44 with them on. The one miss: on Sell prices the grades have other names, so she asked which grade,
  which is right, but did not say the amount again. This is not the real voice model, so it doesn't show that she passes.
- Browser with made-up phones: the question, the wrong place, the trade price, a price saved after a tap, and the grid going live.
- Where the screens use the words of the shop's old POS (`RA_PHONE_MATCH_SHOPS`, from PR 517), her guide now lists the old menu lines beside her page names,
  read from the same list as the menu. Her page names and the test set stay the same.
- Tests: `RaEvaPhoneTraderTest` (11). Full suite with `main` at PR 517, in eight parts: 3,870 tests, no failures, 2 skipped.
- To do on the server: `php artisan ra:eva-exam {user}` and again with `--changes`, on a shop with a price grid and on one without. Saves stay off until she passes and the owner says yes.
- Undo: revert the merge.

## Accessories fix on at every shop (31 Dec)

- Owner: "Accessories fix on, every shop". `RA_ACCESSORY_TYPES_SHOPS=all`. No release needed.
- `accessorytab` before and after: the Accessories tab opened at 35 of 35 shops with an owner login to open it as, and every shop's own prices, names, stock and categories were the same.
- "Sort them" was not pressed for any shop: each shop does that itself. A shop's own Undo of a sort must be used before the switch goes back to `0`.

## Eva's second test on the phone trader menu: not passed (31 Dec)

- Real voice model, shop 24, live f55ac9e1: 40 of 44 with her saves off (was 32), 36 of 44 with them on (was 30). `RA_EVA_PHONE_CHANGES_SHOPS` stays `0`.
- Saves off, missed: 2, 5, 7, 10. Saves on, missed: 5, 7, 8, 19, 22, 25, 28, 41.
- Mostly she asks a question when the page is already clear. In 25 she said a page was open when none was.

## Live 31 Dec, e5997754

- Booking retry on for shop 3's test website only, from about 04:13 UTC. On the live page, with every booking stopped inside the browser: the note shows, the details survive a refresh, no page errors, 1280 and 390 wide. Two other shops' pages checked: not there. No booking or payment made.
- `RA_PHONE_MATCH_SHOPS=24,46,47,48`: the test shop has the old menu words too, with Eva's guide to them.
- Undo: `RA_BOOKING_RETRY_SHOPS=0`, `RA_PHONE_MATCH_SHOPS=46,47,48`, or revert the merge.
- `chatfind`: read-only look whether a website chat arrived.
### The plans are now Eva Lite £9.99, Eva Standard £19.99, Eva Plus £39.99 and Eva Pro £99.99 a month (same branch)

- Asked on the call, 31 Dec 2026: "should the Eva plans become £9.99, £19.99, £39.99 and £99.99, or stay at £9, £19, £39 and £99?" Owner: "No, no, 9.99, 19.99, 39.99, and 99.99."
- Migration `2026_12_31_210000_name_the_plans_eva_and_set_their_prices`: data only, on the four rows in `ra_marketing_plans`. It sets the name, the price, the service ("Eva plans") and "Repair Agent" in the first line and in Pro's summary. The keys and what each plan includes stay the same.
- **Changed by hand in Super Admin:** left alone, field by field. The audit log lists what was changed and what was left (`marketing.eva_plans`).
- **Shops that already asked for a plan, or have one:** they keep their price, also when they pay by bank transfer and each month after. Before this, a shop that had asked at £9 would have been charged today's price. If the plan's price goes down, they pay the lower one. A plan already being paid keeps the old name on its payments.
- `deploy/cpanel/plan-price-check.php` (read-only) now also prints how many shops are on another price (counts, no names) and what the migration left. **Run it before and after the release.** Live has not been looked at from here.
- The new names are also in the plans page, bank transfer pages, Super Admin labels, jobs in each plan, the usage page and the app's plan name. Tier `premium` was "Repair Agent Premium" and is now Eva Plus, the plan that switches it on. The chat's own heading, the Repair Agent Pro app and its Super Admin page keep their names.
- Single services on the plans page now show pence too; £29.99 was shown as £30.
- **Not behind a switch:** the names and prices change for every shop that can see the plans page as soon as this is released.
- Tests: full suite with main at beb892c1 merged: 3,811, no failures, 1 skipped. The migration was run up, down and up on MariaDB 10.11, with a price changed by hand. Looked at on phone and computer width.
- Undo: roll back that one migration (it puts back only what it changed) and revert the commit. Older code also works with the new names, but would call a payment "Repair Agent Eva Lite, one month".

## The nine items switched on, one at a time (31 Dec)

- Owner's yes to the full list of nine, each only once its own checks pass. The booking fix (1) was already live.
- Excel and CSV in the typed chat: `RA_AGENT_FILES_SHOPS=all`. `agentfilescheck` passes. Shops on the phone trader menu can read a file but not load it while `RA_EVA_PHONE_CHANGES_SHOPS=0`. Shops without the typed chat send nothing to Google: unusual headings get the template instead.
- Bank transfer: `RA_BANK_TRANSFER_SHOPS=all`, `RA_BANK_TRANSFER_WHILE_FREE=true`, `RA_BANK_TRANSFER_CRM=true`. `banktransfercheck` passes. Nothing shows to shops until our bank details are saved in Super Admin.
- Eva plan names and prices: this release, migration `2026_12_31_210000_name_the_plans_eva_and_set_their_prices`. Up, down and up on MariaDB with a shop in it; a price changed by hand is left alone.

## 31 Dec 2026: Claude connector (branch `claude/amazing-hopper-2nv8tb`, NOT released, off for every shop)

- Owner: "give the full controls in the connector", the same tap rules as Eva. Report, limits, release and undo steps: `docs/connector/README.md`. Every page and save with its group: `docs/connector/pos-pages.md`.
- Switch `RA_CLAUDE_CONNECTOR_SHOPS` (empty or `0` is off). Migration `2026_12_31_220000_create_ra_connector`: six new tables, nothing changed; added to the expected list.
- **Sandbox proof, made-up shops only:**
  - Full suite with main at 003736a6 merged: 3,908 tests, 2 skipped. Three errors in `RaSalesSiteTest`, there before this work (`website/posweb/dist/pricing.html` is not in this copy). `RaSellerIdsTest` failed once while four parts ran side by side and shared one test folder; on its own it passes.
  - Connector tests: 34, on SQLite and on MariaDB 10.11. Migration up, down and up on MariaDB with records in it.
  - Official MCP client and a real browser: connect, ask a price, change it, book a repair, find a customer, a sale after a tap, a return that waited for the tap, disconnect.
  - Eight identical requests at once made one card; eight yeses at once made one booking (MariaDB).
- **Not live, not tried:** a real Claude account, Claude's own servers against the live address, the staff app on a real phone (it compiles).
- **Blocker for live:** the hosting's Imunify360 refused an automated POST to `/mcp` with 403 on 31 Dec. 160.79.104.0/21 has to be allowed, with the owner's yes.
- Rollback: `RA_CLAUDE_CONNECTOR_SHOPS=0`; then revert the merge and roll back the one migration with `--path`.
## All nine live (31 Dec, live 003736a6, PR for the plan prices merged)

- Plan prices on live: 9.99, 19.99, 39.99, 99.99, names Eva Lite to Eva Pro. None had been changed by hand and no shop had asked for a plan at an old price.
- CRM Bank payments page installed (`crmbank`), backup in `backups/crm-bank-*`. Works for the people with the finance right, asks to sign in otherwise.
- `RA_REPAIR_EXTRAS_SHOPS=all`: the offers draw on three shops' live test pages, nothing ticked beforehand. Shop 44 has no repairs on its website yet, so no offers.
- `RA_TEST_SAMPLE_STOCK_SHOPS=all`: one buy, one accessory and one sell sample order at shop 43 (TEST- references, no email). Nine test websites looked at: 10 labelled samples in each empty section, none where the shop has its own stock, none on five main websites.
- `RA_BUY_SELL_SHOPS=18,19,20,21,22,26,27,31,39,42,43,44,45`: tried at shop 19 first, one order started from buying and one from selling, pay at store, no email; both cancelled with `exchangetest` and the stock went back. It shows only where a shop has both a device in stock and a priced sell device of its own, samples do not count. The bank details words are still needed in each shop's privacy policy before real customers use it.
- `RA_EVA_EXPRESSIONS_SHOPS=all`. `evatest` now uses the set-up of a real call, sounds included.
- Undo: each switch back to `0` (files `24`, bank transfer `24` with the other two `false`); the CRM page from its backup; the prices by rolling back their migration.

## Shop 3's branch phone (31 Dec, 04:49:39 UTC)

- On the owner's words ("Use the main number"): the one branch's phone now matches the number on the shop's website. One field, through `branchphone`, which looks first and refuses anything that is not as described. The old value is in the owner's report.
- Eva's phone trader test with saves off, once more after the old words went on at shop 24: 37 of 44 (40 before). Saves stay off.
- Eva with the small sounds on, spoken test in the real voice service: 2 of 3, then 3 of 3 (the miss was setting a price and putting it live; she said plainly that it had not worked). Google accepts the set-up, and no sound was spelled out in words. How the sounds are heard needs a person's ear. `evatestplain` runs the same without them.

## Customers' Google profiles and social pages (31 Dec, owner: "Put them in")

- Checked first: the CRM had no field for them, and no website design showed the social links a shop saves in the POS (they only reached the page's search engine details). No shop has a main website address in the POS, so nothing here can reach one.
- CRM: `crm/client-links` adds the card "Google and social pages" to a customer and the table `client_links`. Only https addresses on the right website are taken; every change is in the CRM's log. 3 tests.
- POS: `RaSocialLinks` adds a row of plain links at the end of the footer, on `testweb.` addresses only, behind `RA_SOCIAL_LINKS_SHOPS` (`0` or `all`). It shows links that are ticked "Show" AND confirmed (`checked_at`): from the checked list, or saved by the shop itself from now on. A second branch's own test website shows none, because the pages belong to the main one. YouTube and Pinterest are new kinds in the website settings.
- Private list in the server's control folder, never in the repo. `socialcheck`, `socialload` (old rows kept in `backups/social-links-before.json`), `socialundo`; `crmlinkscheck`, `crmlinks`, `crmlinkslook`, `crmlinksload`.
- Tests: `RaSocialLinksTest` (4), `tests/browser/social-links.cjs` on eight live test pages at 1280 and 390 with the script added in the browser only.
- Undo: `RA_SOCIAL_LINKS_SHOPS=0`, `socialundo`; the CRM's files from `backups/crm-links-*` (the table can stay).
- Live 31 Dec, 56d1c13e (PR 521). CRM: 108 links on 39 customers, two customers had none in the list. POS: 53 links at 21 shops; seen on eight live test websites, none on four main websites. Six more test websites could not be opened from the build machine and seven are not open yet; their links are saved. One link was held back because it differs from the page the shop's own website uses.
- Full suite 3,878 tests, no failures, 2 skipped. Phone Labs' shop was loaded second with its own backup (`socialundomore`).

## The typed trial on for the other shops (31 Dec, 05:15 UTC, owner's "Yes")

- `RA_AGENT_TYPED_TRIAL_SHOPS=all`, `RA_AGENT_PRO_VOICE_LONG_SHOPS=0` (so shop 23 gets the same 10 minutes in total). 33 of 36 shops: not shop 3 (has a plan), 44 (full use) and 25 (no active owner login).
- Checked first: `typedtrialcheck` on live code; no free-limit refusal in the log since 30 Dec 16:35 UTC (two 400s at 22:45, the settings fault already fixed); 24 small questions in 1.5 seconds all answered, where free use refuses after 15 a minute. The project's name cannot be read from the key.
- After: `typedrollout` reads every shop; no shop's trial was started by the checks.
- Undo: `RA_AGENT_TYPED_TRIAL_SHOPS=24`, `RA_AGENT_PRO_VOICE_LONG_SHOPS=23`.

## 31 Dec 2026: all 50 typed requests in one run, and three fixes (branch `claude/friendly-lovelace-9delul`, from main 56d1c13e)

- Results, faults and cost: `docs/qa/2026-12-30-typed-agent-50.md`.
- Changed: `public/js/ra-eva-hands.js` (also used by Eva's calls) and `resources/eva/typed.md`. No migration, no switch: it reaches every shop with typed jobs, the trial or Eva's hands as soon as it is released.
- New check without a server or Google: `node tests/browser/eva-hands.cjs`. It fails on the old file.
- Full suite in four parts: 3,876 passed, 2 skipped. Three seller ID tests failed while the parts ran side by side, because they share one test folder with the others; that part run alone passes.
- Undo: revert the commit.
## 31 Dec 2026: people, emails and POS logins in the CRM; "Who is contacting us?" (branch `claude/kind-dirac-dcyuf8`)

- Owner's call of 31 Dec. Extends `crm/contacts`. Everything is off. Not released.
- **Several emails** for each person and each business, one marked main. The main one stays where it was.
- **POS logins in the CRM**: name, email, shop, branches, access level. The POS sends a shop's whole list when something changes (looked at every five minutes) and once a day, so removed logins follow. Matched by email. What a person typed in the CRM is never overwritten. No passwords, codes or authenticator details. A shop the CRM does not know yet waits on the POS logins page until a person links it.
- **Who is contacting us?**: on the ticket, on its own page and in the phone menu. Owners and directors: everything about their own shops. Managers and staff: limited help. Payment contact: what is due as well. Removed login or stranger: nothing. A login's email counts only for its own shop, because the shop types it.
- **Legal words**: `docs/specs/support-access-words-draft.md`. A solicitor should check them.
- Switches, CRM: `CRM_SEVERAL_EMAILS`, `CRM_POS_LOGINS`, `CRM_SUPPORT_WHO` (all false), `CRM_SUPPORT_MANAGERS=limited`. POS: `RA_CRM_LOGINS_SHOPS=0`, `RA_LEGAL_SUPPORT_ACCESS=false`, `RA_LEGAL_SUPPORT_ACCESS_DATE` (as 2027-01-15).
- Database: POS `2026_12_31_190000_create_ra_crm_login_sends` (one table). CRM `2026_12_31_100000_add_other_emails_and_pos_logins` (three tables). Nothing existing is altered. POS one tried up, down and up on SQLite; neither tried on MariaDB.
- Release: `crmaccesscheck` (read-only), `crmaccess` (backs up, installs, checks, goes back by itself if a check fails), then `crmaccessset`. Order: code with switches off, legal words, `CRM_POS_LOGINS`, then `RA_CRM_LOGINS_SHOPS=24` before `all`.
- Tests: full suite in four parts, 3,778 passed, 1 skipped, 0 failed (3 of them first failed because the sales pages were not built on that machine; passed once built). CRM: 17 passed on a stand-in CRM (`crm/contacts/standin`), and `check.php` says CONTACTS=works. The real POS command was run against the stand-in over HTTP: sent, matched, removed login followed.
- Not proven: the CRM's own code is not in this repo, so its ticket page, models and `routes/api.php` were stood in for. `crmaccesscheck` shows whether the installer fits before anything changes. `check.php` skips the ticket page when there is no ticket. The new release actions have not been run.
- Undo: POS `RA_CRM_LOGINS_SHOPS=0` and `RA_LEGAL_SUPPORT_ACCESS=false`; CRM switches to false with `crmaccessset`, or `code.tgz` from `backups/crm-access-*`. The tables can stay.

## Typed chat fix live, and two CRM parts live (31 Dec, owner's yes to both)

- **Typed chat** (PR 522, aca6313b): full suite, no failures, 2 skipped; `eva-hands.cjs` passes. With Google's real answers on a made-up shop: two sales completed with stock and receipt, a product price in its own row, a customer's phone changed. Same code as live, but not in a real shop's browser, and no spoken call with the changed file. `evatest` 2 of 3: the price question was answered with "type it" because shop 24 is a phone trader and `RA_EVA_PHONE_CHANGES_SHOPS=0`. Small thing left: "cash" with no amount presses Complete sale too early; the till refuses it and nothing is sold. Undo: revert the merge.
- **CRM**: `crmaccesscheck` CHECK=ok, `crmaccess` ok with every check (a real ticket page too), then `CRM_SEVERAL_EMAILS=true`, `CRM_SUPPORT_WHO=true`, `CRM_SUPPORT_MANAGERS=limited`. `CRM_POS_LOGINS` stays false. `crmaccesslook`: 44 of 44 client pages open, 31 of 31 contacts with an email recognised, nothing saved. Tables tried up and down on MariaDB; CrmPeopleTest 17 OK on the CRM's own code.
- 17 of those contacts have no role yet, so they count as staff (limited help) until someone chooses one.
- The POS half (`RaCrmLogins`, the draft legal words) is merged on the branch, off, and not released.
- Undo CRM: both switches false with `crmaccessset`, or `code.tgz` from `backups/crm-access-*`; the tables can stay.

## Shop 50 has its own two addresses (31 Dec, 10:29 UTC, owner's card)

- The pos. and testweb. addresses of setup 16 were on shop 18, branch 58, since 30 Dec. They now belong to shop 50, branch 56, its own shop with one owner login. Changed: two rows of `ra_frontend_sites` and the setup row. Nothing deleted; shop 18, its two addresses and branch 58 are as they were. No records were tied to branch 58.
- `addresstry` first (taken back), then `addressapply`. After: shop 18's owner gets 403 on that POS address, shop 50's owner 200; the website shows only shop 50; browser walk at 1280 and 390, no errors.
- Signing keys were not changed: they belong to the address, not the shop, and are only on the server and that hosting account.
- Undo: `addressundo` (copy in `backups/address-to-shop/`).

### Shop 50: 31 repair prices (31 Dec, 10:35 UTC, owner "Add Ripon's prices")

- Each of the 31 checked the same minute on the shop's own website: model page and the repair's booking summary, same model, repair and total. 31 of 31 match.
- `oldsitepreview` then `oldsiteload`: 16 models (all linked to our catalogue), 31 repairs, all on the test website. Other shops unchanged. Test website walked in a browser: 31 of 31 prices the same.
- Booking stops at the time step because the shop has no opening hours. Nothing was sent.
- Undo: `oldsiteundo`.

## Card fields under the picked option (31 Dec, 10:52 UTC, PR 524, owner's request)

- Checkout on the test websites: card fields open directly under "Card or wallet" and the page moves to them. "Retry secure payment" and the old "Continue" button were meant to be hidden but showed; fixed.
- Full suite no failures, 2 skipped; 14 checkout journeys at 390 and 1440. Live look with writes and Stripe faked: nothing booked or charged.
- Undo: revert merge 7724fc97.

## Shop 50: logo, hours, phone and five more prices (31 Dec, 12:08-12:14 UTC, owner's yes)

- Logo (`shoplogoset`, same file as on the shop's own website, margins cut) and PR 526 to show it on the standard design; `RA_PLAIN_LOGO_SHOPS=50`.
- Hours (`shophoursset`): Mon-Sat 09:00-17:00, Sunday closed, 1 January 2027 closed. Phone filled in on branch 56 and the public contact.
- Five prices, each checked again the same minute: now 17 models, 36 repairs. Other shops unchanged.
- Browser, 390 and 1280: a booking runs to the last step, no times on 1 and 3 January, times on the other days. Nothing sent.
- Full suite no failures, 2 skipped. Undo: `RA_PLAIN_LOGO_SHOPS=0`, `shoplogoundo`, `shophoursundo`; `oldsiteundo` takes out ALL 36 prices and the phone number.
## New customer at checkout (31 Dec, a shop's report, not released)

- Every checkout layout has **Find** and **+ New customer** beside the customer field. Both open a small window over the sale; saving or choosing only changes the customer field, so prices, account, points and checks follow as before.
- Saved through `RaCustomerRecords` (same roles, shop scope, history). A phone or email already on file in that shop offers that customer and saves nothing. A separate record for the same contact still needs the review on the Customers page.
- Walk-in is the default and says "Walk-in customer". "+ Add customer" is gone.
- Search asks the server by name, phone or email, so it reaches past the 400 customers the list holds. Merged, erased and the shared walk-in record are left out of the list and the search. After an error the chosen customer stays chosen even outside the first 400.
- An exchange with an original customer stays locked to them and has no buttons.
- Switch `RA_CHECKOUT_CUSTOMERS_SHOPS`, `0` by default (`44` is House of Repairs, `all` for every shop). A shop not listed keeps exactly the checkout it had. Allowed values are in `ra-release.sh`. No database change. Two routes, 404 when off: `ra.checkout.customers`, `ra.checkout.customers.create`.
- Tests: full suite in four parts, 3,894 tests, no failures, 2 skipped (RaSalesSiteTest needed `website/posweb/build.py` run first), including `RaCheckoutCustomerTest` 8 of 8. Browser: `tests/browser/checkout-customer.cjs`, five parts, all pass: 52 chosen layouts at 1366 and 390, whole sales on the standard, earlier and four chosen layouts, some at 820 too.
- Not proven: MariaDB (SQLite only), a real card terminal (answers faked), a real shop.
- Known: a number saved as 07… and typed as +44… is found by search, but the existing duplicate check does not treat them as the same.
- Undo: revert the commit. Customers added meanwhile are ordinary records and stay.

## New customer at checkout: live for shop 44 only (31 Dec, 13:08 UTC, owner's yes)

- PR 527, live 7d2e356d, `RA_CHECKOUT_CUSTOMERS_SHOPS=44`. Full suite no failures, 2 skipped; browser parts 1-3 passed.
- `tillcustomercheck` on the live database, rolled back: shop 44 button, search, add 201, same person again 409, found by phone; shops 3, 19, 24 as before.
- Undo: `RA_CHECKOUT_CUSTOMERS_SHOPS=0`, or revert the merge. The shop details correction list was tried only; nothing saved, on hold.
## Find a page in AI view (31 Dec, owner's request, not released)

- A search box under the shop name in AI view. It finds menus, pages and features with the same list and word matching as "Find a page" in Classic view, so a person only sees what their role may open. It does not search customers, repairs or stock.
- Results replace the side menu while something is typed; Escape or opening one brings it back. A result opens beside the chat, and what was typed to the assistant stays. Arrow keys and Enter work. A lost connection says so and typing again retries.
- Switch `RA_AI_VIEW_FIND_SHOPS`, `0` by default (`44` is House of Repairs, `all` for every shop). Allowed values are in `ra-release.sh`. No database change, no new route. Separate from `RA_CHECKOUT_CUSTOMERS_SHOPS`.
- Tests: full suite in four parts, 3,895 tests, no failures, 2 skipped, with the sales pages built first; includes `RaAiViewFindTest`. Browser: `tests/browser/ai-view-find.cjs` passes at computer, tablet and phone sizes in Chromium.
- Not proven: a real shop, Safari or Firefox, the release script beyond a syntax check.
- Undo: set the switch to `0`, or revert the commit.

## Find a page in AI view: live for shop 44 only (31 Dec, 13:22 UTC, owner's request)

- PR 528, live 6234df64, `RA_AI_VIEW_FIND_SHOPS=44`. Full suite no failures, 2 skipped; browser check passed at three sizes.
- `aifindcheck` on live, rolled back: shop 44 has the box and 288 entries; shops 3, 19, 24 have no box. New customer still works.
- Seen, not changed: one plugin name in the list (Classic view too) carries another shop's name.
- Undo: `RA_AI_VIEW_FIND_SHOPS=0`, or revert the merge.

## Camera on Add stock: live for every shop (31 Dec, 13:30 UTC, owner's request)

- PR 529, live 9c6bac83. "Scan with camera" on the product search and the IMEI box. Full suite no failures, 2 skipped; browser check with a pretend camera passed.
- `addstocklook` on live opens the page as the owner inside the app, rolled back. Not tried: a real phone's camera.
- Not released: the app's own Add stock button on the Stock page (95a0b84), which needs a new app build.
- Undo: revert the merge.

## Shop details corrected (31 Dec, 21:49 UTC, owner's request)

- 12 saved public details at shops 3, 27, 39 and 50, each checked against that shop's own main website. The hours line for shop 50 was left out on request. No code, prices, payments, logins or main websites changed.
- Test websites opened at 390 and 1280: numbers, address, terms, privacy and social links show; both policy pages of shop 50 open. Shop 50's booking walks to the last step at both sizes, nothing sent.
- Seen: the map link saved for shop 39 is not shown by the website design.
- Undo: `shopdetailsundo`.
- 21:57 UTC: the hours line for shop 50 added on the owner's request, shown at both sizes; bookings unchanged. `shopdetailsundo` now takes out only this line; the 12 above are in the older `before-*.json` beside it.

## More in the New customer window: live for shop 44 only (31 Dec, 23:06 UTC, owner's request)

- PR 530, live e3561c6a, commit 60452236 picked on its own (the app's Add stock button stays out). Full suite no failures, 2 skipped; browser check, all five parts, passed.
- `tillcustomercheck` on live, rolled back: shop 44 has More, and notes, address and source are saved; shops 3, 19, 24 have no New customer window.
- Undo: revert the merge, or `RA_CHECKOUT_CUSTOMERS_SHOPS=0`.
- 23:13 UTC: second owner logins added at shops 39 (user 67) and 42 (user 68) on the owner's request. Password link rehearsed for each, nothing sent. The first logins are unchanged. Undo: `loginoff`.
- 23:19 UTC: approved welcome email sent once to shop 42's owner, accepted by the mail server. Its test booking walks to the last step (Pay at Store), nothing submitted.
- Shop 39's email not sent: its test booking stops at step 3 of 7, because Pay at Store is saved for buying only, not for repairs. Nothing changed; waits for the owner.

## 31 Dec 2026: old POS match, part 2: every other page of the phone trader menu (branch `claude/dreamy-thompson-xxlnp2`, NOT released)

Part 1 is in `main` (PR 517). This is the rest, from the owner's complete list (31 Dec). Page by page: `docs/qa/2026-12-31-old-pos-match.md`, "Part 2".

- Same switch, `RA_PHONE_MATCH_SHOPS`. No new switch, no migration, no change with the switch off (each group's test compares the pages).
- **Pages**: Dashboard; Stock List, the list of single phones, All IMEI Items, Non-IMEI stock, Set Rate, extra costs, stock alert, Sold vs Stock, Locations, Manufacturers, Item Models, Item Gradings; the Accounts pages and End of day; Add New Parcel, Import Parcel, Parcels View, a parcel, both bulk returns, Sales, Sale Order, Trade-in; the repair pages, reports and scans, Move Items, the logs, AI Reporting, Settings and Invoice wording.
- **Menu**: Repairs Summary Report, Scan to Add Repair and Import Parcel have their lines; Stock Alert > IMEI opens on every model. Eva's list of old menu lines is read from the same list, so it follows.
- **Owner's yes, 31 Dec**: the six label meanings of part 1 (Additional Payment, Credit, XR, Sales Return Discount, the two Bank rows, Sales Total).
- Posted values, checks, defaults, owner-only pages and who sees cost are as before. A finished sale still has no Edit or Delete.
- Not possible yet and to confirm: listed for each page in the table file, with six points for the owner at the end of Part 2.
- Tests: 37 new in five files. Full suite on the final code with `main` at PR 519 merged in, four parts, SQLite: 3,909 tests, no failures, 2 skipped (the two browser journeys that need `RA_EXCHANGE_BROWSER`). A first run found that one page had left the matched menu, which Eva's page list reads; fixed, and the run repeated. MariaDB was not available here.
- Rollback: `RA_PHONE_MATCH_SHOPS=0`, at once. Or revert the merge.

## 31 Dec 2026: old POS match, follow-up after the owner's answers (branch `claude/dreamy-thompson-xxlnp2`, after d6d6ecf, NOT released)

- **Receive Payment opens on Cash** for a matched shop (owner, 31 Dec: "Yes, open on Cash"). Make a Payment and every other shop still open on Bank.
- **Rate on a parcel** shows the one purchase price of a model, or each different price with a comma between, as the old POS does. It showed an average.
- Three settings that keep the old name have a line of ours under them where ours reaches further.
- Same switch, no migration, nothing with the switch off. Tests: `RaPhoneMatchTest` (6), `RaPhoneAccountPagesMatchTest` (6). Every phone test together: 206 passed. Full suite with `main` at PR 522 merged in, four parts, SQLite: 3,916 tests, no failures, 2 skipped (the two browser journeys that need `RA_EXCHANGE_BROWSER`). MariaDB was not available here.
- Open: "Should Visit Again" as a list (days for "1 Month" not read yet; the default needs the owner's yes).
- Rollback: `RA_PHONE_MATCH_SHOPS=0`, or revert this commit alone.

## 31 Dec 2026: Claude connector, seeing customers and sales starts on (branch `claude/amazing-hopper-2nv8tb`, NOT released)

- Owner, asked "Should I let Claude see a shop's customers and sales?": "Yes, let Claude see them". Not a yes to release or to turn it on at a shop.
- "Let Claude see customer details and sales" starts on when an owner first turns Claude on. The page says so before the Turn on button. The owner can stop it before or after, and that choice stays when the connector goes off and on. ChatGPT starts off.
- `sees` for each assistant in `pos/config/ra_connector.php`. No new migration; the column's own default stays off.
- Sandbox proof, with main at aca6313b merged: full suite 3,913 tests, 2 skipped, only the three `RaSalesSiteTest` errors known from before. 35 connector tests. The run with the official MCP client and a browser, again all good.
- Undo: `'sees' => false` for Claude, or revert the commit. Shops that already turned it on keep their setting until the owner changes it.

### 31 Dec 2026, 23:28 UTC: phone trader pages part 2 and the Claude connector (PR 531, db11c123)

- **Live**: phone trader pages part 2 and follow-up on the shops already in `RA_PHONE_MATCH_SHOPS` (test shop and three test copies). Claude connector on for the test shop only (`RA_CLAUDE_CONNECTOR_SHOPS=24`); ChatGPT off; own-computer programs off.
- **Tests**: full suite, no failures, 2 skipped. Connector (35) and phone page (32) tests also on MariaDB. Pages looked at in a browser at 390 and 1280 on the local demo.
- **Live checks**: `phonepages`: all pages open on 24, 46, 47, 48, Receive Payment opens on Cash, a parcel shows Rate on 46-48; shops 19, 3, 44 unchanged. `connectorcheck`: one whole connection rehearsed as shop 24's owner (turn on, sign in, key, six reading tools, a save that waits, turn off) and rolled back; shops 3, 19, 44, 46 get "not found". From outside: sign-in details 200, `/mcp` 401 as it should be.
- **Not tried**: a real Claude account; calls from Claude's own address range; the staff app's card screen (needs an app build).
- **Hosting**: our hosting login has no access to the server's bot protection (`firewalllook`), so no address range was let in. `RA_CONNECTOR_URL` left blank: the staff address is the default.
- **Undo**: `RA_CLAUDE_CONNECTOR_SHOPS=0` (ends every connection's access at once), `RA_PHONE_MATCH_SHOPS=0`, or revert either merge.

### 31 Dec 2026, 23:44 UTC: second owner login at shop 23 (data only, no release)

- Login 69 added as a second owner; login 29 and its two-step set-up unchanged. The "Forgot your password?" link rehearsed for both, nothing sent, no open links. New server check `ownerlogintry` signs in as the new login inside one database step and takes it back: password accepted, POS overview opens.
- Undo: control file `login-off.json` `{"user":69,"shop":23,"to":"disabled"}` and action `loginoff`.
## 31 Dec 2026: old POS match, Make a Payment opens on Cash (branch `claude/dreamy-thompson-xxlnp2`, after d1377de, NOT approved to go live)

- Owner, 31 Dec 23:18 UTC: "Yes, Cash there too". On a matched shop Make a Payment opens with Cash chosen, as Receive Payment does. Every other shop still opens on Bank. A journal has no way to pay.
- **This commit is not part of what was approved at d1377de.** Release d1377de without it; this one waits for its own yes.
- On a matched shop an untouched Make a Payment form now saves a cash payment where it saved a bank one before.
- Same switch, no migration. Tests: `RaPhoneAccountPagesMatchTest` (6). Every phone test together: 206 passed. Full suite: run together with the next entry.
- Rollback: `RA_PHONE_MATCH_SHOPS=0`, or revert this commit alone.

## 31 Dec 2026: old POS match, "Should Visit Again" as the old list (branch `claude/dreamy-thompson-xxlnp2`, after d1377de, NOT approved to go live)

- Owner, 31 Dec 23:21 UTC: "Yeah, the way you suggested it." On a matched shop the box on an account is a list: "1 Week" (chosen on a new account), "2 Weeks", "3 Weeks", "4 Weeks", "1 Month", saved as 7, 14, 21, 28 and 30 days. The old page's own value for "1 Month" was 56, taken to be its mistake.
- **A new account made on a matched shop now saves 7 days when nobody touches the list.** Before, an untouched form saved none.
- No saved account changes by itself, and there is no migration. An account whose number is not on the list, or that has none, shows it as the chosen line ("45 days", "Not set") and keeps it when the page is saved for another reason.
- Every other shop keeps the number box. What the server accepts is unchanged (1 to 365 days, or empty).
- **Not part of what was approved at d1377de.** Release d1377de without this and without the Make a Payment commit before it.
- Tests: `RaPhoneAccountPagesMatchTest` (7). Every phone test together: 207 passed. Full suite: being run on this code; the result is added here when it ends.
- Rollback: `RA_PHONE_MATCH_SHOPS=0`, or revert this commit alone. Numbers already saved stay.

## 1 Jan 2027: the two account-screen changes are live (PR 532, bd0739a3)

- Owner, 31 Dec 23:31 UTC: "Yes, after tests pass." This replaces the two "NOT approved" notes above.
- Live at shops 24, 46, 47 and 48 only: Make a Payment opens on Cash; a new account's visit list has five choices and opens on 7 days.
- Full suite on the released code: no failures, 2 skipped. `RaAgentTypedTest` now keeps its pretend ten minutes inside one day.
- Live look (`phonepages`, nothing saved): all four shops open every page; shops 3, 19 and 44 have none of these screens, as before.
- Rollback: `RA_PHONE_MATCH_SHOPS=0`, or revert PR 532.

## 1 Jan 2027: Pay at Store for repairs at shop 39

- Owner asked for it. `storepayset` changed shop 39 only, with a private copy first; online payments stay off and every other shop's rows are unchanged.
- The test website's repair booking now reaches step 7 of 7 with Pay at Store at 390 and 1280. Nothing was submitted.
- Rollback: `storepayundo`.

## 2 Jan 2027: Eva's minutes at shop 23

- Owner: "Yes, 30 a day for SPT". `RA_AGENT_PRO_VOICE_LONG_SHOPS` went from 0 to 23, as before the trial: 30 minutes a day of calls and 30 of push to talk. Read back on the live POS; every other shop's minutes are unchanged.
- Its typed messages are unchanged: 10 a day for the shop, trial to 15 January. No Ollama code answers the typed chat, so nothing was switched off.
- Rollback: `RA_AGENT_PRO_VOICE_LONG_SHOPS=0`.

### 2 Jan 2027 — One shop's own two-week trial of Eva (PR 542)

- `RA_EVA_SHOP_TRIAL=shop:login:20:30:10:10`: week 1 is 20 typed messages and 30 minutes a day, week 2 is 10 and 10, then the plans are offered. Starts, with a fresh message count, when the named login first signs in (browser or staff app). Before that: 10 messages and 30 minutes a day.
- Live 0977f936, switched on for shop 23 only. Before the first sign-in, read from live: 10 messages, 30 minutes, no end date. Every other shop's minutes unchanged.
- Tests: full suite, no failures, 2 skipped; two new tests in `RaAgentTypedTest`.
- Undo: `RA_EVA_SHOP_TRIAL=none`, or revert PR 542. Migration adds one nullable date (`ra_agent_shops.own_from`).

### 2 Jan 2027: Eva's own tables (PR 543 f828a2cb, PR 544 792ce53e), live at shop 23 only

- Owner asked for sections as tables in Eva's chat instead of pages, prices read out, and price changes after one yes, on phone and computer. `RA_EVA_TABLES_SHOPS=23`; every other shop is unchanged.
- Twenty sections. Edit, Save and Cancel: prices, products, brands, devices, models, accessory categories, orders, customers, tickets. Delete: products, brands, devices, models, accessory categories. Approve: waiting customers and new phone sign-ins. Look only: accessories, referrals, notifications, price lists, delivery types, banners, app pages, team, roles.
- A price is read back, then saved after one typed, spoken or tapped yes. Everything else saves only on a tap. Customer names and contact details never go to Google or into the stored chat.
- The look-only phone may save from these tables only.
- Tests: full suite twice, no failures, 2 skipped; `RaAgentTablesTest` (12) and a look-only phone test. Browser runs at 390 and 1366 on made-up records, with real typed answers from Google; the call side with a stand-in voice. Not yet tried: a real spoken call, and a saved price on the real records.
- Live, read only (`evatablescheck`): every section reads, forms open, searches find the right parts. Nothing was saved.
- Blocked: Reject, Edit and Delete of a waiting customer need addresses on the other service (`RA_SPT_VERIFY_STEPS`, off). Needs the owner's yes.
- Undo: `RA_EVA_TABLES_SHOPS=0`, or revert both. No migration.
