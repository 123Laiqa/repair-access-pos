# Trade website: what exists and what is missing (16 Dec 2026)

Status: **on hold**. The product owner will ask for this record before work starts.
Nothing here is approved to build yet.

## Already in the POS

- Trade selling in the POS: set-up presets "Parts and accessories first" and
  "Devices and accessories first", plus sell-parts / sell-accessories /
  sell-devices switches (`RaTradeLines`).
- Customer price lists at the counter (`RaPriceLists`), Bulk Stock Add and Bulk
  Sale by list.
- Trade POS invited shops: invites, trader till, multiple traders, category
  exclusivity, switch-back permission, product/price notifications
  (`RaTradeInvitesController`, `RaTradeBuying`, `RaTradeNotify`).
- Website management (retail style): home sections "Trending right now" and
  "More than just phones" (`StorefrontHomeSections`), home content, page copy,
  public contact, repair add-on offers, per-channel delivery rules for Buy and
  Accessories, Sell by post (`WebsiteFulfilment`).
- Theme Store: 10 trade designs (trade parts, trade devices). These are skins
  on the retail storefront (`core:dedicated-shop`), not a trade storefront.

## Missing for a real trade website

1. **Section switches.** The storefront always shows Repair, Buy, Sell and
   Accessories (`tabs` is fixed in `dedicated-shop.html`). No POS setting hides
   a section.
2. **Parts section.** Parts are sold in the POS but the website has no Parts
   tab or parts catalogue (by model: screens, batteries, etc.).
3. **Trade accounts.** No trade account application, shop approval or trade
   login before trade prices are shown.
4. **Trade prices online.** The website does not use POS price lists, has no
   ex-VAT display, quantity breaks or minimum order.
5. **Trade checkout.** No pay-on-account for approved customers, no VAT number
   or company details on the order, and orders do not reach the POS as trade
   orders.

## Proposed batch (when approved)

All behind a flag, off by default; staging with sample data only.

- POS → Website: section switches (Repair / Buy / Sell / Accessories / Parts).
- Parts section on the storefront, fed by the existing parts line.
- Trade account application, approval in POS, trade login.
- Trade prices after login from the existing price lists, ex-VAT, quantity
  breaks, minimum order.
- Trade orders into the POS with company and VAT details; pay on account for
  approved customers. Online card payment waits for Stripe approval.
- Screens built in the existing POS style unless a design is supplied.
- Tests: tenant isolation, role/branch checks, price-list selection, approval
  states, rollback notes.

## What is built (16 Dec 2026)

- **Batch 1** (branch `claude/trade-website-sections-20261216`): POS → Website
  section switches behind `RA_TRADE_WEBSITE_ENABLED`.
- **Batch 2** (branch `claude/trade-website-batch2-20261216`, behind
  `RA_TRADE_WEBSITE_ENABLED` plus `RA_TRADE_ACCOUNTS_ENABLED`, and
  `RA_TRADE_PARTS_SECTION_ENABLED` for parts):
  - Trade account application from a signed-in website account
    (`POST /storefront/account/trade/apply`: business name, company number,
    VAT number, contact, phone, address, note) and status
    (`GET /storefront/account/trade`).
  - POS screen **Website Trade** (`/pos/trade-website`, owner or manager):
    approve with a price list, minimum order (ex VAT) and pay-on-account; turn
    down; suspend. Quantity breaks per price list (up to five). Website trade
    orders listed with Accept / Cancel.
  - Trade prices (`GET /storefront/account/trade/prices`): the approved
    account's POS price list, shown ex VAT at each product's VAT rate, with
    quantity breaks. Only active products published on the website, in a
    product line the shop sells.
  - Pay-on-account order (`POST /storefront/account/trade/order`): checks the
    account is approved and may pay on account, stock at the website branch,
    and the minimum order; saves company, VAT number, PO reference and lines.
    No card is charged and no stock moves; staff accept it and sell it at the
    counter with the customer's price list.
  - Parts in the website catalogue payload (`channel: "parts"`, retail website
    price, fitting models) when the parts flag is on.
- **Not built yet:** the storefront screens in `dedicated-shop.html` (Parts
  tab, trade sign-up form, trade price view, trade basket and order screen).
  The API above is ready for them. Until they exist, keep
  `RA_TRADE_PARTS_SECTION_ENABLED` off and leave Parts out of the published
  section list. Online card payment for trade orders waits for Stripe approval.
