# Customer apps (brief 0125): shared marketplace app and shop-branded apps

Status: **G1–G4, G7 (link page and QR), G8 and G9 built** behind `RA_CUSTOMER_MARKET_ENABLED` (off by default), tested with two synthetic shops (`RaCustomerMarketTest`, staging screenshots 85–88). Not built yet: G5 marketplace sign-in (accounts stay per seller), G6 trade access in the app (trade prices are never exposed), G10 branded builds, G11 push, the app clients and the fee types. No marketplace, payment, fee, billing or store release is activated.
It sits on the roadmap after the current queue, as a third product separate from Soft Access CRM (staff) and Repair Access POS (shop users).

The two options:

- **Option 1: shared marketplace app.** Soft Access publishes one app per platform, with shop deep links and QR codes. Customers can browse every participating seller.
- **Option 2: standalone branded app.** The shop owns the store listing. The app uses the same backend, locked to one authorised shop.

## 1. What already exists and can be reused

| Piece | Where | Reuse |
|---|---|---|
| Customer app API (catalogue, request submit, status, email-code account, history, support) | `routes/retail-mobile.php`, `RetailMobileController`, `StorefrontAccountController` | Option 2 almost as-is. Option 1 needs a seller parameter instead of host resolution. |
| App channel pricing | `ra_products.app_price_pence`; `StorefrontCatalogue::$channel = 'app'` | Both options. Per-seller app prices already exist. |
| Branch-aware catalogue with live stock net of Stripe reservations and stock-request holds | `StorefrontCatalogue::items()` | Both options. This prevents overselling between web, POS and app because all three read the same stock. |
| Listing permission (`publish_website`, active category, hidden repair models) | `ra_products`, `ShopRepairQuotations::hiddenModels` | Both options. A separate `publish_app` switch would let a shop choose app items (gap G4). |
| Orders, trade-ins and repair bookings routed to the shop's POS | `StorefrontRequests::submit`, booking API `api/v1/bookings`, `WebsiteFulfilment` | Both options, unchanged. Every request already belongs to one shop. |
| Card checkout on the shop's own Stripe, with a stock hold | `RaRetailStripeCheckout`, `RaStripeStockReservationService` | One shop per checkout, which is exactly the pilot rule. |
| Trade prices and seller-approved trade terms | `ra_products.trade_price_pence`, `RaTradeConditions` | Both options. Trade prices stay hidden unless the seller has approved the customer for trade (gap G6). |
| Shop identity by host | `StorefrontTenant`, `ra_storefront_domains`, `ra_frontend_sites` | Option 2 (one host or app key per shop). Option 1 replaces this with a seller slug. |
| Draft and published page copy, home sections | `RaStorefrontPageCopy`, `StorefrontHomeSections` | Storefront preview and publish in both options. |
| Platform fee rules and charges (switched off) | `RaPlatformBilling::TYPES` (`online_booking` already covers "connected apps"), Super Admin → Billing | Pricing configuration (section 5). Charging stays off. |
| Feature switches per shop | `RaShopFeatures`, `EnsureRetailMobileEnabled` | Request, enable and pause per shop. |

**Not reusable:** the *wholesale* marketplace (`ra_wholesale_*`) is business-to-business between shops, with its own products and orders.
The customer app does not use it, and it must not become a second marketplace.

## 2. True gaps

| # | Gap | Option | Notes |
|---|---|---|---|
| G1 | **Seller directory**: which shops participate, their public name, branches, location and services | 1 | New table `ra_app_sellers` (shop, slug, status draft/published/paused, published_at). Only published sellers are listed. |
| G2 | **Cross-seller search** over published listings | 1 | A read model built from each seller's catalogue: name, model, price, availability and collection/delivery options, with the seller and branch on every offer. It holds no copy of the POS catalogues: it is a projection rebuilt from `StorefrontCatalogue`. |
| G3 | **Seller-scoped API**: `api/v1/market/sellers/{slug}/…` instead of host resolution | 1 | Calls `StorefrontTenant::use()` for that seller, then the existing catalogue, request and checkout code. |
| G4 | **App listing choice**: shop picks eligible items and services; draft preview separate from publication | 1, 2 | `publish_app` flag (defaults to `publish_website`), plus a draft/published state per seller. |
| G5 | **Customer identity across sellers** | 1 | Accounts are per shop today (`unique(ra_shop_id, email)`). Proposal: one marketplace sign-in that links to a separate per-seller account on first order. No seller sees another seller's orders. Needs Q-CAP-3. |
| G6 | **Trade access per seller** | 1, 2 | Trade prices are shown only to customers the seller has approved for trade. This needs an approval record (customer, seller, approved_by). |
| G7 | **Deep links and QR codes** that open a shop first, including after install | 1 | A universal/app link `…/s/{slug}` plus deferred deep linking. Store listing and icon stay shared. The QR code is generated in POS. |
| G8 | **Attribution**: mark each order, booking or trade-in that came from the app (and from which link) | 1, 2 | Additive column on the request/booking records (`channel`, `app_link_id`). Needed for any commission. |
| G9 | **Request, preview and approval in POS** (shop admin), with **approval in Super Admin** | 1, 2 | POS screen: request storefront → preview → choose items → get QR/link. Super Admin approves publication. |
| G10 | **Branded app build pipeline** (Option 2): app config per shop (name, icon, colours, shop key), store assets, review checklist | 2 | The shop owns the developer accounts and submits the app. Soft Access prepares builds. No automatic publication. |
| G11 | **Push notifications** to customers (order ready, booking confirmed) | 1, 2 | Needs APNs/FCM. Blocked on credentials, as for staff apps. |

## 3. Checkout and routing rules (Option 1 pilot)

- One seller per basket. Adding an item from another seller asks the customer to finish or clear the current basket. There is no cross-store cart or pooled stock.
- Stock is re-checked at checkout against **that seller's** branch stock (existing `StorefrontCatalogue` and reservation), and only that seller's stock is reserved.
- The order, booking or trade-in is created in that seller's POS through `StorefrontRequests` or the booking API.
  Sellers are **never swapped silently**: if stock is gone, the customer is told and can pick another offer themselves.
- Retail shopping and bookings are public where the seller enables them. Trade prices and ordering need seller-approved trade access (G6).

## 4. Option 2: what makes a pilot more than a logo swap

To meet Apple's minimum-functionality and Google Play's repetitive-content rules, the app must offer shop-specific features. Proposed pilot set, all from existing backend data:

- repair booking with live status;
- trade-in quotes;
- the shop's own accessory and phone stock with collection or delivery;
- account history and support;
- push updates (once G11 is unblocked);
- loyalty and gift-card balance where the shop has them switched on.

Option 2 uses one authorised shop on the same backend: no cloned POS and no second stock database.

## 5. Pricing configuration (plan only; nothing decided or charged)

Super Admin billing gets new fee types, **switched off**:

| Fee type | Unit | Applies to |
|---|---|---|
| `customer_app_monthly` | fixed | Shared app listing per shop per month (Abbas floated £5; not approved) |
| `customer_app_booking` | fixed / percent | Completed app-attributed repair booking |
| `customer_app_sale` | percent | Completed app-attributed retail sale |
| `customer_app_tradein` | fixed / percent | Completed app-attributed sell-to-shop / trade-in |
| `branded_app` | fixed | Option 2 (price not set) |

"Free access with commission" is the suggested adoption-first launch model. It is not a pricing approval.
Open questions: rates, which transactions qualify, attribution window, rounding, cancellations and refunds, overlap with the existing `online_booking` and courier/marketplace fees, and standalone pricing.

## 6. Synthetic pilot test plan (staging)

The pilot uses two synthetic shops, A and B, each with one published seller profile.

1. A QR link for shop A opens A first, both on a fresh install (deferred link) and with the app already installed.
2. From A, the customer finds shop B in search and browse. Every offer shows the seller, branch, availability, price and collection/delivery options.
3. Checkout from A creates the order in A's POS only, and a booking at B goes to B's POS only.
4. Overselling is prevented: the last unit is sold on A's website while it is in an app basket, and app checkout is refused cleanly.
5. Tenant isolation:
   - B cannot read A's orders, customers or trade prices;
   - a customer approved for trade at A sees retail prices at B;
   - a draft seller is never listed.
6. A paused seller disappears from search, and its deep link explains that the shop is unavailable.

## 7. Business decisions needed before a synthetic pilot

| ID | Question | Recommendation |
|---|---|---|
| Q-CAP-1 | Who approves a shop's publication in the shared app? | Super Admin approval after shop preview |
| Q-CAP-2 | Can customers see shops outside their area by default, or nearest-first only? | Nearest-first, all reachable |
| Q-CAP-3 | One marketplace customer sign-in linked to per-seller accounts (G5)? | Yes; each seller still sees only its own customers |
| Q-CAP-4 | Pricing model for the pilot (monthly vs free + commission), qualifying transactions, refunds | Free for the synthetic pilot; decide before any live launch |
| Q-CAP-5 | Which shop and which features for the first Option 2 pilot? | One shop with repairs and trade-ins switched on |
| Q-CAP-6 | Mobile client framework and repository (shared with the staff app?) | Same stack as staff app (Q-MOB-3); separate apps |

## 8. Blockers outside our control

- Store developer accounts for the shared app (Soft Access) and for Option 2 (each shop). Signing, store listing and review. Owner: Abbas.
- APNs/FCM credentials for push.
- Universal/app link domain files on a public host. This needs DNS and hosting approval.

## 9. Proposed build order once approved

Each step is behind its own flag, tested with the two synthetic shops, with no live activation:

1. G1 + G3: seller directory and seller-scoped API.
2. G4 + G9: app listing choice, draft preview and Super Admin approval.
3. G2: cross-seller search read model.
4. G8: attribution.
5. G7: deep links and QR codes.
6. G6 + G5: trade access and marketplace sign-in.
7. Fee types, switched off.
8. Option 2: config pipeline and pilot.
