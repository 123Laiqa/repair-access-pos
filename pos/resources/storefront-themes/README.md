# Storefront themes

Each theme lives in `<slug>/<version>/` with a `manifest.json`. The gallery
(POS Admin → Website Management → Themes) reads these folders, so adding a
design needs no POS code change.

manifest.json fields:

- `slug`: lowercase letters, digits and dashes; must match the folder name.
- `name`, `description`: shown in the gallery.
- `category`: `retail` or `trade` (the gallery tab).
- `version`: `MAJOR.MINOR.PATCH`; must match the folder name.
- `contract`: `ra-storefront-v1` (the placeholders and same-origin endpoints
  every theme uses; see `views/ra/website/dedicated-shop.html`).
- `template`: `index.html` in the same folder, or `core:dedicated-shop` for
  the built-in standard design.
- `status`: `ready` (can be previewed and published) or `packaging` (listed,
  not selectable yet).
- `source`: where the design came from (for the record).

Templates must not contain merchant names, logos, prices, catalogue data,
credentials or third-party embeds. Everything shop-specific comes from the
shop's own settings and catalogue through the contract.
