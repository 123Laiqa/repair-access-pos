# Test website look: menus, footer and booking screens (30 Dec 2026)

Front end only. No migration, price, stock, payment, checkout, DNS or main-website change.

## What changed

All in the shared layer that the POS adds to signed `testweb.` pages (`resources/views/ra/website/quick-models`).

1. iPhone then Samsung come first in the menu, the brand step and the home page finder. Samsung's S series leads its other series. Other brands keep the shop's own order in the last two and A to Z in the menu, as before.
2. The menu no longer reopens over a new page when the mouse is resting on it.
3. The open menu label and the quote link on a dark banner can be read whatever colours the shop uses.
4. The appointment panel, progress bar, dates and selling summary use the shop's colours, not the template green.
5. Step headings are shorter, most of all on phones.
6. New switch `RA_QUICK_MODELS_ALL`, off by default. On, every signed `testweb.` site gets this look, new shops and themes included.
   It never adds payment logos, checkout, collection or service rights. Those still need the shop to be on the existing lists.
   A test site outside the list shows no payment logos until it is enrolled.

## Release

- Files: `RaQuickModels.php`, `config/ra_quick_models.php`, `picker.js`, `picker.css`, and `deploy/cpanel/ra-release.sh` (accepts the new switch).
- Items 1 to 5 appear on the enrolled test sites as soon as the files are live. No switch is needed.
- Then, to cover the remaining and future test sites, use the `switches` action with one line: `RA_QUICK_MODELS_ALL=true`.
  `RA_QUICK_MODELS_FULL_NAME` must already be on for the single Full name field.
- Check one enrolled site, one site outside the list and one main website (which must be unchanged), on a phone and a computer.
- Undo: `RA_QUICK_MODELS_ALL=false` for item 6; put the previous files back for the rest. No data to undo.

## Shared files

`RaQuickModels.php` is also changed by open pull requests 483, 484 and 494. This change adds one method and edits three lines in `page()`.
`eligible()`, which the payment and booking code calls, is untouched.

## Tests

- `php vendor/bin/phpunit tests/Feature/RaQuickModelsTest.php`: scope of the new switch.
- `node tests/browser/testweb-look.cjs <captures>`: menu, colours, headings, Full name and width at 1440, 820, 390 and 320.
- `node tests/browser/testweb-fonehut-sidebar.cjs`: the drawer now shows services on any `testweb.` address that has the layer; main domains stay excluded.
- `bash qa/quick-model-switches.sh`: the switch guard. Its count of listed sites was out of date (11, now 14).
