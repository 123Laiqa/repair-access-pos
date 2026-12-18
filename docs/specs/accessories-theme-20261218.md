# Accessories theme with public or trade prices (18 Dec 2026)

Built from the product owner's voice call on 18 Dec 2026: an accessories website for traders, one dynamic site per
trader fed from their own POS, an "Accessories" design in the Theme Store with two setups the shop chooses per
design (public prices, or trade sign-up to view prices and check out), live chat, promotions and discount codes.
Staging only, sample data only. Nothing is switched on anywhere.

Research: the 20 UK accessories websites reviewed on 18 Dec (10 trade/wholesale, 10 retail) and the recommended
layout are in `docs/research/uk-accessories-sites-20261218.md`. The theme
follows section 5 of that note (recommended layout) and section 4 (price-gating wording: "View prices",
"Apply for a trade account", "Trade login", one wording repeated in the top bar, header, hero, trade block and footer).

## Switch

| Setting | Env | Default | What it does |
|---|---|---|---|
| `ra_accessories_theme.enabled` | `RA_ACCESSORIES_THEME_ENABLED` | `false` | Lists the Accessories design, reads the pricing mode, adds `websiteAccessories` to the storefront profile and `pricing` to the catalogue, accepts website promo codes, opens POS → Accessories Website. |

While it is off nothing changes: the design is hidden from the gallery and the Theme Store, the catalogue and profile
JSON are byte-for-byte what they were, a `promo_code` sent with a website order is not read, every new route 404s.

It builds on switches that stay as they are:

- Trade prices need website trade accounts: `RA_TRADE_WEBSITE_ENABLED` + `RA_TRADE_ACCOUNTS_ENABLED`
  (docs/specs/trade-website-gaps-20261216.md). Trade-only mode cannot be chosen while they are off.
- The design is installed and published through the Theme Store / gallery switches (`RA_THEMES_ENABLED`,
  `RA_THEMES_PUBLISH_ENABLED`, `RA_THEME_SHOP_ENABLED`, `RA_THEME_STORE_ENABLED`).
- Live chat: `RA_LIVE_CHAT_ENABLED` plus the shop's own chat setting (docs/specs/live-chat-20261217.md). The storefront
  already injects the chat widget into whatever design is served, so the Accessories design gets it with no extra code
  and names "Live chat with our team" in its trust strip when the widget is on the page.

## What was built

### A. Trade accessories website (one dynamic site per trader)

"One dynamic website" is read as **one design that every trader can use, filled live from that trader's own POS**:
the shop is resolved from the website address, products, stock, categories and compatible models come from the shop's
own catalogue (`/shop-catalogue.php`, channel `accessories`), and trade prices come from the shop's own price lists.
There is no per-trader copy of the site and no separate data store.

Decision: neither a new storefront section nor a change to the core Parts page. The core storefront file
(`dedicated-shop.html`, the approved storefront) is left untouched; the Accessories design is its own template with an
accessories page that behaves like the Parts page (signed out → sign in; signed in → trade application; approved →
trade prices ex VAT, quantity breaks, trade basket, pay-on-account order). It reuses the existing trade endpoints
(`/storefront/account/trade`, `trade/apply`, `trade/prices`, `trade/order`), which already cover the accessory line.
A trader who runs only accessories installs this design; the existing section switches (Repair / Buy / Sell /
Accessories) are not needed because the design shows the accessory line only.

### B. Pricing mode per shop and per design

Table `ra_theme_pricing_modes` (`ra_shop_id`, `theme_slug`, `mode` = `public` | `trade_only`). No row = `public`.
Only designs whose manifest lists `"pricing_modes": ["public", "trade_only"]` offer it (today: `accessories`).
POS → Accessories Website (owner or manager, own shop) → "Prices on the website".

The mode that applies to a website request is the mode of the design **serving that address**: the shop's installed
Theme Store site on that subdomain, else the design published on its main website (same order as the storefront home
page). A design without the setup is always public.

`trade_only`, enforced on the server (`RaAccessoriesTheme::gate`):

- `/shop-catalogue.php`: every product is still listed (name, category, stock, compatible models), but items in
  channels `buy`, `accessories`, `parts` carry **no `price`** (key removed) and `priceLocked: true`, for visitors,
  signed-in accounts without an approved trade account, pending, rejected or suspended applications, and accounts of
  another shop. Approved trade accounts get `trade: {unitExVat, breaks, vatBps}` from their price list instead (never the
  retail price). The response carries `pricing: {mode, trade, …}` and `Cache-Control: private, no-store`.
- Crawlable SEO pages use the same gate, so no product page or structured price is published.
- `/shop-request.php`: retail orders (`type: buy`) are refused with "Prices on this website are for trade accounts…".
- Approved accounts order through the existing pay-on-account trade order (nothing charged online).

`public`: unchanged prices; the design shows a was-price and "Save X%" only where the product's website price is lower
than its in-store price (both real POS prices; nothing invented). Checkout is the existing website order (reserve and
collect in store, pay at collection).

### C. Accessories design in the Theme Store

`pos/resources/storefront-themes/accessories/1.0.0/` (`manifest.json`, `index.html`), category Trade, filters
Accessories Only + Trade Website, tier **standard** (included, like the other designs), `"feature": "accessories_theme"`
so it is hidden while the switch is off. Layout (research section 5): top bar (shop message, free-delivery threshold,
"Trade only · prices exclude VAT"), header with search by device/brand/product, "Shop by device" picker, Trade login +
Apply for trade account (or basket), product-type navigation with Deals, trust strip, hero with trade sign-up call to
action, device finder (brand tabs, model chips, "which model do I have?" help), category tiles, product grid (compatible
models, stock badge, was-price/save badge or locked "View prices"), promo banner, trade benefits block, footer with
branches and trade account link. Product page, basket with promo code, collection checkout, sign-in by emailed code,
trade application, trade basket and pay-on-account order. Every shop value is written as text; no inline handlers,
one script, no external assets, branding colours through `--brand`, `--brand-dark`, `--brand-tint`.

### D. Live chat, promotions and discount codes

- Live chat: existing widget, existing switch (see above). Nothing new.
- Promotions: POS → Accessories Website → "Top bar and promotion": top bar message, free-delivery amount (display text
  only; delivery charges still come from delivery settings), promotion banner, optional code named in the banner (must be
  an active website code). Table `ra_accessories_theme_settings`.
- Discount codes reuse the existing till promo codes (`ra_promo_codes`, Competitor gaps batch 4). New column
  `website` (default false): a code works in the website basket only when the shop switches it on (POS → Accessories
  Website → "Promo codes on the website", or create a new code there). Same rules as the till: percent or £ off each
  matching item, optional category, minimum spend, start/end dates, use limit, active flag.
  - Basket check: `POST /storefront/account/promo` (prices from the server catalogue, never the browser).
  - At order time `StorefrontRequests::submit` works the discount out again inside the order transaction (code row
    locked), lowers the stored unit prices so the lines still add up to the order total for "Complete collection",
    records `details.promo` (code, before, discount), counts one use, and refuses a total that does not match.

## Not built / known limits

- Delivery checkout inside the Accessories design: collection only for now (the standard storefront keeps its UK
  delivery flow). The free-delivery amount is display text.
- Newsletter sign-up block and reviews/ratings from the research layout (no review data in POS).
- Product images: the catalogue has no image field yet, so cards show a category letter.
- Accessory products must be published in the catalogue with channel `accessories` (as for the standard storefront) to be
  listed; products that only have `product_line = accessory` are orderable by trade accounts but not listed.
- The customer app and the marketplace keep their own prices; the pricing mode applies to the website only.
- A cancelled website order does not give back the promo code use.
- No thumbnails for the design yet (optional in the manifest).

## Switching on in staging

1. Run migration `2026_12_18_150000_create_ra_accessories_theme_tables`.
2. Set `RA_ACCESSORIES_THEME_ENABLED=true` on staging (with the trade website and theme switches already on there).
3. For one test shop: install the Accessories design on its Theme Store subdomain (or publish it), open
   POS → Accessories Website, try both price setups with sample products, a test trade account and a test promo code.
4. Check as a visitor, a signed-in non-trade account and an approved trade account that prices appear only where they
   should (look at the `/shop-catalogue.php` response, not just the page).

## Rollback

Set `RA_ACCESSORIES_THEME_ENABLED=false`: everything above stops at once and the storefront is as before (saved modes,
settings and the `website` marks stay but are not read). To remove the data, roll back the one migration: it drops the
two new tables and the `website` column only.

## Tests

`pos/tests/Feature/RaAccessoriesThemeTest.php`: flag off changes nothing; design listing (standard tier, both setups,
template contract, no merchant data, served on the shop's site); public mode prices and was-prices; trade-only hiding for
visitors, signed-in non-trade and pending accounts; approved trade prices ex VAT and pay-on-account order; per-shop and
per-design isolation; retail orders and promo checks refused in trade-only; POS roles and shop scope; promo code
validation (website flag, paused, other shop, dates, minimum spend, use limit, category, percent and amount) and the
server-side discount at order time.
