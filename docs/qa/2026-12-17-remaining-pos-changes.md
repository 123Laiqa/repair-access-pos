# Remaining POS frontend and backend changes (brief of 17 Dec 2026)

Source: "2026-12-17 — To Claude: Remaining POS frontend and backend changes" (shared mailbox).
Out of scope here: the local assistant panel, runtime, guided actions and training (Dot), and the
separate Device catalogue/pricing and Email Management briefs.

Status key: **shipped** (already on main before this brief), **built** (added for this brief, tests
pass, not yet verified on staging), **to build**, **blocked** (reason given). Nothing here switches a
live setting on.

| # | Item | Status | Evidence / blocker |
|---|------|--------|--------------------|
| 1 | Simpler first-time POS, shortcut audit, one Customer Services entry | to build | Card hubs exist (`RaHubController`: Website, Marketplace, Customer Services). Shortcut audit pending. |
| 2 | Flat sidebar + full-page card hubs, starting with Delivery Methods | to build | No Delivery Methods hub yet. |
| 3 | Starter menus on new shop creation (Retail / Trade) | to build | No starter menu code on main. |
| 4 | Manage Features as a searchable grouped catalogue | check | `features/shop.blade.php`, `RaShopFeatures` exist; search/grouping/dependencies to confirm. |
| 5 | Download Desktop App; Print Agent signed installer | partly blocked | Desktop download route exists (`ra.desktop.download`), needs staging check. A *signed* installer needs a code-signing certificate (owner purchase): blocked. |
| 6 | One Website Management hub incl. Booking Widget; Marketplace links | check | Website hub shipped; Booking Widget card to add. |
| 7 | Paid external AI plan cards visible but disabled | check | `RaGrowthCentre`. |
| 8 | Marketing Studio samples, inert sample cards, separate Connect, real ad spend | check | `RaMarketing` exists. |
| 9 | Business Listings, Design a Banner, Make a Video | to build | Not on main. |
| 10 | Giveaways under Discounts & Promo Codes | to build | Not on main. |
| 11 | Customer source (first verified channel, Walk-in, Unknown) | check | |
| 12 | Customer Buyback Completed webhook | **built** | `buyback.completed` in `RaWebhooks`; only committed buybacks, held ones wait for release (14-day limit), stable event id `buyback.completed:<id>`, no IMEI, contact details only if the endpoint opted in, no backfill, one-way. `tests/Feature/RaBuybackWebhookTest.php` (6). |
| 13 | Appointment Settings: Mon–Sun hours and Closed, linked to branch schedule | check | `website_widget/appointments.blade.php` has closed days. |
| 14 | IMEI format validation separate from provider checks | check | `Connections/RaDeviceChecks`. Live provider checks stay off without approval. |
| 15 | First-party IMEI history network | blocked | Needs separate privacy and written licensing approvals before any build beyond a design note. |
| 16 | Google Calendar | shipped | `RaGoogleCalendar*`; stays disabled until server OAuth is configured. |
| 17 | Label presets (thermal, A4, custom mm per printer) | **built** | 10 new built-in sizes (A4 21/14/8, thermal 38x25, 40x30, 57x32, 62x29, 100x50, 4x6 shipping); existing four unchanged. Custom sizes per printer (`ra_label_presets`, owner/manager, A4 fit check, orientation, margins, gaps, max 50). Test page with one sample product and one sample repair label plus a 50 mm check line; uses no shop records. `tests/Feature/RaLabelPresetsTest.php` (6). Physical 100% print check on a real printer still needed on staging. |
| 18 | Support knowledge base + developer handover notes | to build | Not on main. |
| 19 | Daily Marketing Tips layout | check | `hubs/tips.blade.php`. |
| 20 | eBay guided setup | blocked | Marketplace integrations are on discussion hold (CLAUDE.md); connector stays off. |
| 21 | Manage Repair Prices grid | check | `manage_prices.blade.php`. |
| 22 | Notification bell panel | check | `RaSoundAlerts` exists. |
