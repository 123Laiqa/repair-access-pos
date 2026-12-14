# Trade POS batch 1: invited shops (14 Dec 2026)

Brief: "APPROVED staging: Trade POS invited shops first, then pending mobile apps"
(ChatGPT relay, 14 Dec; product owner said "start" in chat). Staging only.

## Reconcile

| Item | State before | Action |
|---|---|---|
| Invite a Shop (prefilled details, secure setup link, owner sets own password) | Not built | Built (batch 1) |
| Onboarding status under the inviting trader's management area | Not built | Built: "Invited shops" page |
| Existing-account check before creating a duplicate | Not built | Built: refused, flagged for decision |
| Trader turns an invited shop's free till Off/On | Not built | Built (till and new counter sales only) |
| Invited retailers get core POS free (no £20 plan) | Plan row only created by trial signup | Invited setup creates no plan row, so never billed |
| Trade buying limited to the inviting trader | Wholesale marketplace open to all buyers | Not built: batch 2 |
| Trade repair limited to the inviting provider | Any owner/manager can book any listed provider | Not built: batch 3 |
| Trader warehouses | Exists (`is_warehouse`, `stock-warehouses`, stock-requests spec) | No change |
| Branch-scoped staff till login | Exists (till PINs, `ra_till_pins`, Q-DSK-4) | No change |

## What batch 1 does

- Feature flag `RA_TRADE_INVITES_ENABLED` (default off; off = no routes, no pause).
- Email flag `RA_TRADE_INVITES_SEND_EMAIL` (default off). When off, the
  setup link is shown once to the trader to pass on; no customer email is sent.
- Trader owner/manager (approved shop, business mode trade or both):
  `/pos/invited-shops` lists invites with onboarding stage
  (Invite sent / Link opened / Link expired / Cancelled / Set up), resend,
  cancel, and Pause till / Turn till on for set-up shops.
- Setup link `/trade-invite/{token}`: 48-char token, stored hashed, single
  use, 7-day expiry, replaced on resend. Owner confirms prefilled details and
  sets a password (min 10, letters + numbers). Creates the shop (approved,
  retail), owner user and main branch, then sends them to sign in and set up
  two-step sign-in.
- Pause: blocks new counter sales (web checkout and desktop offline cash
  sales from next check-in). Does not suspend the shop or touch websites,
  marketing, apps, records, repairs or refunds. Offline sales made before the
  pause still sync.
- Audit entries on both shops for sent / resent / cancelled / accepted /
  paused / restored.

## Decisions flagged (need owner confirmation)

1. Invited shops are approved on setup (trader vouches). Super Admin can still suspend.
2. An email that already has an account is refused; linking existing accounts is not built.
3. One inviting trader per shop; a second trader's invite to the same email is refused.
4. Setup email off by default (customer-email rule).

## Tests

- `RaTradeInvitesTest`: 6 tests (flag off, roles, duplicates, other trader
  isolation, setup, no plan row, single use, expiry/cancel/resend, pause and
  restore scoped to own shop, flag off releases pause, race on accept).
- `RaDesktopDevicesTest`: pause narrows `offline_scope` to repair intake.
- Full suite: 1,965 passed (8,953 assertions).

## Rollback

Set `RA_TRADE_INVITES_ENABLED=false` (immediate, data kept), or
`php artisan migrate:rollback --step=1` (drops `ra_trade_invites` and
`ra_trade_shop_links`; shops/users already created stay).

## Batch 2: trade buying from the inviting trader

- Flag `RA_TRADE_BUYING_ENABLED` (default off; needs `RA_TRADE_INVITES_ENABLED`).
- Trader, on "Invited shops": per shop, tick Parts / Accessories / Devices
  (all off until ticked) and pick one of its own active named price lists
  (`ra_price_lists`). No list = trader's trade price, or retail if none.
- Invited shop owner/manager: "Trade Buying" page lists only the inviting
  trader's active products in the ticked lines, at that shop's price, with
  In stock / Ask (quantities not shown). Sends an order request.
- Order: routed to the inviting trader; each line tagged part / accessory /
  device; unit price and list name kept on the order. Same request key on
  retry returns the first order. Trader accepts or declines with a note;
  buyer can cancel until answered.
- Nothing else: no stock movement, sale, invoice or payment. Trader's retail
  and trade prices and its own counter are unchanged. Open wholesale
  marketplace unchanged (decision flagged).
- Cross-trader: another trader cannot set offers, see or answer orders; a
  shop cannot order another trader's product, an inactive product or an
  un-ticked line; orders stop when the trader is no longer approved/trade.
- Tests: `RaTradeBuyingTest` 6 tests. Full suite 1,971 passed (9,053 assertions).
- Rollback: flag off, or `migrate:rollback --step=1`
  (`2026_12_14_190000_create_ra_trade_buying`: drops the two order tables and
  the offer columns). Checked migrate → rollback → migrate on SQLite.

## Batch 3: trade repairs with the inviting provider

- No new flag or migration: applies whenever `RA_TRADE_INVITES_ENABLED` is on,
  and only to invited shops (shops with a trader link).
- Invited shop: the trade repair directory shows only its inviting trader's
  approved provider (even if not publicly listed), with a notice. Booking any
  other provider is refused (404); a service of another provider is refused (422).
- Prices: the provider's own trade repair services and prices (existing
  provider settings page) are used; the job keeps the service price.
- Trader's "Invited shops" page says invited shops book repairs only with it
  and links to its trade repair prices (owner), or says it offers none yet.
- Unchanged: shops that were not invited (public directory, listed providers
  only; an unlisted provider stays private); provider job access (another
  provider cannot open the job). If the trader has no approved provider, the
  invited shop cannot book trade repairs.
- Tests: `RaTradeInvitedRepairsTest` 3 tests. Full suite 1,974 passed (9,086 assertions).
- Rollback: flag off restores the old directory and booking for everyone.
