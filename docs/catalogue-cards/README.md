# POS catalogue cards review

Staged from main `bd0739a3b17bf83be9dbf97fd4ea316bb89c0742` on `stage/pos-catalogue-cards`. Leave `RA_CATALOGUE_CARD_SHOPS` empty pending review by the central publisher. Only explicit comma-separated shop IDs qualify. The switch grants no route access. Removing a shop from the list and refreshing the application configuration restores the ordinary filters on reload. For a full rollback, revert the feature commit on a review branch. No migration or record rollback is needed.

## What changed

* `pos/config/ra_price_page.php` supplies the empty allowlist. `pos/resources/views/ra/catalog/cards.blade.php` checks the shop and owner or manager role and provides the dialog. `pos/public/js/ra-catalogue-cards.js` reads the existing options, filters locally and dispatches native changes. Browsers without dialog support keep the original controls.
* Under `pos/resources/views/ra/`, `catalog/library.blade.php` uses cards for the existing device hierarchy, including optional series and brand-first order. Choose All models to clear the model filter. `prices/page.blade.php` covers Repairs, Buy and Sell. `prices/manage.blade.php` replaces parent selectors above the existing management controls. The types management page already has tiles. `price-grid.blade.php` covers brand and optional device series on the parts grid, retaining its model text search and price/stock mode selector.
* Cards use existing catalogue choices. They do not fetch or assign prices or units. Existing edit forms retain their original behaviour. There are no changes to storefront, sync, data sources or write endpoints.
* `pos/tests/Feature/RaCatalogueCardsTest.php` uses synthetic Nova and Distant shops. Screenshots in this directory show [Prices](prices.png) and [mobile model search](mobile.png).

## Verification

Run from `pos` with the PHPUnit testing configuration and in-memory SQLite.

```sh
node --check public/js/ra-catalogue-cards.js
php vendor/bin/phpunit tests/Feature/RaCatalogueCardsTest.php tests/Feature/RaPricePageTest.php tests/Feature/RaPriceModelsTest.php tests/Feature/RaDevicePriceGridTest.php
```

The feature test exercises authenticated GETs to `/pos/catalog-manager/devices`, `/pos/prices/{repairs,buy,sell}`, `/pos/prices/manage/{types,brands,models}` and `/pos/price-grid`. It checks disabled and eligible states, foreign IDs, model selection, series, restricted role and unchanged inventory counts.

Chromium review used the native test responses replayed with local assets and outbound requests blocked. On the Device Library, focus Device type, press Enter, type Tablet and press Enter again. Select Ember and Three Pro. Verify one model row, then switch to Phone and verify six rows. At 390 × 844 search Two, expect two matches, then try a nonexistent name. In brand-first mode select Zenith under Lumen and switch brands to check the series clears. Verify Escape dismisses the parts picker. The browser check did not exercise a live server session, real devices, assistive technology or production writes.
