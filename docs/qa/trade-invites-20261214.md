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
