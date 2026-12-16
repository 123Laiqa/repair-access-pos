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
