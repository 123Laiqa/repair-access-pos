# Staff POS layout review

Baseline `bd0739a3`. Two additional recipes run only in a Laravel test with disposable shop 24. No deployment, persistent assignment, production flag, new endpoint or change to the website, mobile app or admin store. The try banner belongs to the real view. Screenshots are inert and the browser harness blocks submissions.

**Arcade** starts at checkout. A left basket keeps totals visible beside large category-filtered targets. The repair board separates stages. **Folio** opens to a repair list with a selected job and stage counts. A horizontal menu leaves space for a wide sales ledger and separate payment summary.

| Page | Arcade desktop | Folio desktop | Arcade phone | Folio phone |
|---|---|---|---|---|
| home | [1440](arcade-home-1440.png) | [1440](folio-home-1440.png) | [390](arcade-home-390.png) | [390](folio-home-390.png) |
| checkout | [1440](arcade-checkout-1440.png) | [1440](folio-checkout-1440.png) | [390](arcade-checkout-390.png) | [390](folio-checkout-390.png) |
| repairs | [1440](arcade-repairs-1440.png) | [1440](folio-repairs-1440.png) | [390](arcade-repairs-390.png) | [390](folio-repairs-390.png) |
| stock | [1440](arcade-stock-1440.png) | [1440](folio-stock-1440.png) | [390](arcade-stock-390.png) | [390](folio-stock-390.png) |

![Arcade till](arcade-checkout-1440.png)
![Folio work queue](folio-repairs-1440.png)

## Inventory

The PHP registry merges `pos/config/ra_layouts.php`, `ra_layouts_more.php` and the new entries in `ra_layouts2.php`. Simple (`standard`) uses the base screens. The other 52 have second-edition recipes below. Repair counter and Work list require the repair shop allowlist. The phone-specific menu can supersede this selection. Native staff layouts have their own generated snapshot.

No exact second-edition duplicates were found. The existing pairwise test requires three placement differences and two major differences. Grouping by menu, sale, basket side and repairs yields nine repeated structures covering 24 recipes. Handset Shop, Mobile Counter, Peg Rail, Button Tin, Bit Stage and Repair counter all use side navigation, tiles, right basket and table. They differ in product grouping, payment, stage filters or landing page. Other meaningful differences include Work list's tracking view and Queue Desk's split view. Try Arcade and Folio as alternatives before retiring any options.

Appearance is independent. The six swatches are Repair Access blue, Midnight, Forest, Berry, Graphite and Sunset. Fonts are Standard, system, Verdana, Arial, Trebuchet and Georgia. Personal choices override shop defaults. The preview changes neither.

Key | Name | Menu | Start | Sale | Groups | Tile | Basket | Pay | Repairs | Stages
---|---|---|---|---|---|---|---|---|---|---
till | Till Express | drawer | checkout | tiles | rail | edge | right | one | table | left
workshop | Repair Station | rail | overview | tiles | drill | plain | left | bar | table | chips
counter | Chequer | bottom | checkout | tiles | none | solid | right | save | rows | tabs
tot-up | Tot Up | rail | checkout | tiles | tabs | compact | right | methods | table | chips
high-street | High Street Till | bottom | overview | tiles | drill | photo | right | one | table | tabs
long-counter | Long Counter | side | checkout | tiles | chips | compact | right | one | dense | tabs
tillslip | Tillslip | bottom | checkout | tiles | tabs | list | right | one | rows | chips
hayfield | Hayfield | rail | overview | tiles | drill | solid | right | save | cards | tabs
loyal-till | Loyal Till | drawer | checkout | tiles | bottom | photo | right | save | rows | select
ramble | Ramble | rail | checkout | tiles | chips | plain | right | one | dense | chips
brass-till | Brass Till | side | overview | tiles | select | list | right | one | dense | select
kitbox | Kitbox | home | overview | tiles | chips | photo | left | one | board | select
suite-till | Suite Till | rail | checkout | tiles | tabs | photo | right | icon | table | select
corner-shelf | Corner Shelf | drawer | checkout | tiles | tabs | solid | left | bar | dense | left
dawn-till | Dawn Till | top | checkout | tiles | tabs | compact | left | bar | table | chips
jubilee | Jubilee Till | bottom | overview | tiles | chips | solid | left | save | cards | chips
classic-web | Classic Web Till | side | overview | tiles | drill | plain | right | now | dense | chips
canvas-apron | Canvas Apron | top | repairs | tiles | tabs | compact | right | methods | dense | chips
job-order | Job Order | side | repairs | form | none | plain | right | one | board | select
bright-cell | Bright Cell | home | overview | desk | none | list | right | bar | dense | tabs
brass-hook | Brass Hook | top | overview | desk | none | plain | right | one | table | cards
handset-shop | Handset Shop | side | checkout | tiles | rail | list | right | now | table | select
mobile-counter | Mobile Counter | side | overview | tiles | select | plain | right | one | table | cards
peg-rail | Peg Rail | side | overview | tiles | tabs | round | right | now | table | cards
smooth-handset | Smooth Handset | top | overview | desk | none | plain | right | save | rows | cards
night-counter | Night Counter | rail | overview | desk | none | plain | right | methods | grouped | chips
fix-ledger | Fix Ledger | side | overview | form | none | plain | right | methods | rows | left
button-tin | Button Tin | side | overview | tiles | drill | photo | right | now | table | select
fix-current | Fix Current | side | overview | desk | none | plain | right | one | board | chips
fix-diary | Fix Diary | rail | overview | tiles | chips | photo | right | save | dense | select
side-shelf | Side Shelf | top | overview | tiles | chips | round | right | one | rows | right
tin-drawer | Tin Drawer | side | overview | form | none | plain | right | one | dense | left
fix-plaza | Fix Plaza | side | overview | tiles | chips | edge | right | save | cards | chips
pencil-shelf | Pencil Shelf | right | overview | tiles | drill | edge | right | one | table | left
long-shelf | Long Shelf | bottom | overview | tiles | chips | list | right | one | split | chips
bit-stage | Bit Stage | side | overview | tiles | tabs | compact | right | save | table | tabs
front-desk | Repair counter | side | overview | tiles | tabs | plain | right | one | table | chips
work-list | Work list | bottom | repairs | tiles | chips | edge | right | methods | track | chips
tap-board | Tap Board | drawer | checkout | tiles | right | solid | left | methods | cards | left
carrier-desk | Carrier Desk | top | overview | form | none | list | right | one | dense | select
penny-till | Penny Till | side | checkout | tiles | rail | round | right | icon | cards | select
tri-bench | Tri Bench | side | overview | tiles | tabs | edge | right | methods | board | tabs
morning-bench | Morning Bench | rail | overview | tiles | tabs | round | right | one | cards | cards
dial-deck | Dial Deck | top | overview | tiles | select | solid | right | one | cards | select
address-book | Address Book | side | overview | form | none | plain | right | save | rows | select
red-thread | Red Thread | rail | overview | tiles | select | edge | right | bar | dense | cards
track-shelf | Track Shelf | top | repairs | tiles | left | list | right | save | table | left
queue-desk | Queue Desk | side | overview | desk | none | plain | right | now | split | tabs
whole-bench | Whole Bench | bottom | overview | tiles | rail | plain | right | methods | grouped | tabs
slip-folder | Slip Folder | top | repairs | tiles | tabs | plain | right | one | table | select
chalk-board | Chalk Board | rail | repairs | tiles | right | plain | right | icon | board | tabs
service-bar | Service Bar | top | repairs | tiles | left | compact | right | now | grouped | select

## Bindings and pilot

`RaShopLayouts::for/current/def` resolve the starter menu, saved edition, owner trial and custom arrangement. The staff layout Blade shell includes layouts2 styles, bar and script. Checkout uses `RaShopLayouts::till`. Stock uses the shared shell. The existing approved-shop active owner check in `RaPlugins::on` excludes support grants. Trials bind to user and shop. Staff keep feature and role filters. `RaActiveBranch` limits non-owners to assigned active branches and rechecks the session selection.

1. Review the captures. Reproduce from `pos/` with testing dependencies, Chromium and Python Playwright. Keep the export local in ignored test storage.

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL='' MAIL_MAILER=array STAFF_PREVIEW_EXPORT=1 php vendor/bin/phpunit --filter disposable_staff tests/Feature/RaLayoutTwoTest.php
python ../docs/qa/staff-pos-preview/smoke.py
```

2. For a later approved interactive pilot, isolate a disposable copy with synthetic fixtures and outbound integrations disabled. Add a default-off preview allowlist for that copy only, block assignment and test Stop trying, sign-out, support denial, custom menus, edition 1, role changes and branch revocation. Check real touch, screen readers, zoom and long labels. Discard the copy to roll back.
3. Before any customer migration, verify usage and retain every saved key. Snapshot layout, edition, custom order, menu preferences, style and history. Require explicit owner opt-in and verify restoration on a clone. Never withdraw a gated key as a rollback shortcut since the existing resolver can restore an older layout on read. Stop on permission, basket, readability or stock differences. Restore the snapshot and verify assignments before resuming.

The smoke check replays actual rendered responses and a fixture lookup offline. It checks document width, script errors and keyboard search, Tab and Enter to a £12 basket. It does not complete a payment, submit a repair, mutate stock or exercise a live device. Mobile stage strips scroll within the page and the existing floating basket can cover part of a tile while scrolling.
