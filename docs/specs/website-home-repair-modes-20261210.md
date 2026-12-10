# Storefront homepage settings and repair booking options (10 Dec 2026)

Backend for the v4 storefront handoff ("configurable home sections and repair fulfilment").

## What the shop owner gets

POS → Website → **Homepage and repair options** (`/pos/website/home-content`, owners only):

- **Repair / Buy / Sell / Accessories pages**: up to 6 slides each (small heading, heading, text,
  button text, button target, image, image description, show/hide) and the page sections
  (show/hide, title, position). Saves are revision-checked so two people cannot overwrite each other.
- **Repair options**: public title, description and typical time for Visit our store, Postal repair,
  Collect & return and Repair at your address. Which options are offered and their prices stay in
  *Services & charges*. Priced areas (postcode/town tariffs) get an area name, town and optional map point.
- **Klarna for repairs**: terms are stored, but Klarna stays hidden: online payment for repair
  bookings is not built and needs product-owner approval.

## Public contract (catalogue `shop`)

- `websiteHome[channel]` = `{slides[], sections{id:{enabled,title?}}, sectionOrder[]}`; only saved pages.
- `websiteFulfilment.repair` = `store`, `postal{standard{enabled,feePence,feePayer,eta?}, instant{enabled:false}}`,
  `collectReturn`, `atHome` (each with `feePence`, `feePayer`, optional `feeVaries`, `coverage.areas[]`).
  Left out entirely when the shop never configured repair methods.
- `websitePayments.repair.klarna.enabled` is `false` until online repair payment exists.
- `POST shop-request.php` with `action: "repair_quote"`, `method` (postal/collect/home) and
  `address.postcode`/`town` returns the server charge. Call it before showing a total when `feeVaries` is true.
- Repair requests with method `postal`/`collect`/`home` need `fulfilment.mode` and an address, never a branch
  or visit. The server re-quotes; a different total with a customer charge is rejected. The charge is
  recorded with `payment_state` `due` (details: `not_collected`); no payment is taken.

## Flags (all off by default)

| Env | Effect |
|---|---|
| `RA_WEBSITE_HOME_ENABLED` | publishes `websiteHome` and `websitePayments`; shows the page tabs |
| `RA_WEBSITE_REPAIR_MODES_ENABLED` | publishes `websiteFulfilment.repair`; accepts postal/collect/home requests |
| `RA_STOREFRONT_PREVIEW_ENABLED` | staging-only `/storefront-preview/{token}/` for one shop |
| `RA_STOREFRONT_PREVIEW_PACKAGE_PATH` | server folder holding the storefront package (kept out of the repository) |

## Rollback

Switch the flags off (catalogue returns to its previous shape immediately). The migration is additive;
`php artisan migrate:rollback --step=1` removes the new tables and the nullable columns it added.

Tests: `pos/tests/Feature/RaWebsiteHomeTest.php`.
