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

## Brief update (14 Dec, 01:06): email-only invites and shared links

- Invite form: only the email is needed; shop name, owner name and the rest
  are optional. The owner reviews them and fills in what is missing at sign-up
  (shop name and their name are required there).
- No email: the invite becomes a shared link (`channel = share`). The trader
  gets the one-time link plus a "Share on WhatsApp" button (`wa.me/?text=`):
  WhatsApp opens with the message, the trader picks the recipient; Repair
  Access sends nothing. The owner enters their sign-in email on the setup
  page; existing accounts are refused. The server-issued 48-character code
  (stored hashed, single use, expiring) links the shop to the right trader.
- Same invite system for email and mobile. The Trade POS Admin mobile app's
  WhatsApp share is scheduled after the Trade POS staging gate (with the
  mobile builds); it needs a small JSON endpoint that creates an invite.
- Migration `2026_12_14_200000_relax_ra_trade_invites` (additive): shop_name,
  owner_name, email become nullable; adds `channel`. Rollback drops `channel`
  only (columns stay nullable). migrate → rollback → migrate checked.
- Tests: `RaTradeInvitesTest` now 8 tests. Full suite 1,976 passed (9,130 assertions).

## Trade order history and repair tracking (brief 14 Dec, 01:47)

- Reuses the PR 74 order record and reference (`#id`) and statuses; no second
  order record, catalogue search unchanged.
- New pages, same shared view: Retail POS "Trade orders sent"
  (`/pos/trade-buying/orders`) and Trade POS "Trade orders received"
  (`/pos/invited-shops/orders`). Full paginated history (25 a page, newest
  first, no cap); search by reference (`#42` or `42`); filters for status and
  date range, alone or together; invalid filters are ignored; filters stay on
  when paging. The Trade Buying page shows the latest 5 with a link; the
  Invited shops page shows how many are waiting with a link.
- Each order shows the same reference, items, kept prices and current status on
  both sides, with a dated timeline: sent (buyer's note), accepted/declined
  (trader's note), cancelled. Both notes are written for the other side; there
  are no internal notes on orders.
- Trade repair tracking: verified, no visibility gap found. The retailer and
  its provider see the same job reference and the same dated events and notes
  after provider updates; the outgoing/incoming lists and status filter work;
  the unrelated pair gets 403. No code change. Existing behaviour to note: a
  status update queues an email to the retailer's owner in
  `ra_trade_mail_outbox` (trade party, not a customer), as before.
- Tracking creates no sale, stock, invoice or customer record (asserted).
- Tests: `RaTradeHistoryTest` 3 tests (two retailer/provider pairs, 60 orders),
  `RaTradeBuyingTest` updated. Full suite 1,979 passed (9,235 assertions).
- No migration. Rollback: revert the commit.

## Super Admin pricing for invited shops (addendum 14 Dec, 01:36)

- Supersedes "always free". Super Admin page "Invited shop pricing"
  (`/admin/invited-shop-pricing`): per trader, Can invite on/off and the core
  POS monthly price of its invitations: Free £0, Discounted £10 or £15,
  Standard £20, or Custom (up to £500/month). A trader with no setting may
  invite for free, so nothing changes until Super Admin sets one.
- Each invite keeps the price it was created with. Super Admin can change it on
  one open invite (or put it back to the trader default). Traders see the price
  but cannot set it; amounts posted by a trader are ignored.
- The owner sees the exact amount and plain terms on the setup page before
  accepting. Priced offers need a tick box. If the price changed after the page
  was opened, acceptance is refused and the new price is shown.
- Accepted price is kept on the trader link (`core_monthly_pence`,
  `core_terms_accepted_at`) and never repriced: accepted invites cannot be
  overridden, and a new trader default affects new invites only.
- Recording only: no `ra_shop_plans` row, no billing, no charge. Existing plans
  are untouched (asserted byte-for-byte). Website, marketing and app add-ons
  are unchanged and separate.
- Migration `2026_12_14_210000_create_ra_trade_invite_terms` (additive; rollback
  checked).
- Tests: `RaTradeInviteTermsTest` 5 tests. Full suite 1,984 passed (9,364 assertions).

## Existing-shop invites, sponsorship and exit (brief 14 Dec, 03:08)

- Inviting the email of an existing shop's active owner now creates an
  existing-shop invite (`kind = existing`, `target_shop_id`). The owner signs in
  and accepts at `/pos/supplier-invite/{code}`; only the signed-in owner of that
  shop with the invited email can open it (others 403/404). The new-shop
  sign-up page refuses these codes.
- Default is **supplier-only** (`ra_trade_shop_links.kind = supplier`): the
  shop, its plan, add-ons, stock and users are unchanged (asserted with a
  before/after snapshot). The trader cannot pause the till (refused), does not
  see the shop's stock, and the shop keeps its own repair provider choice.
- Refused: staff or inactive accounts, trade/both shops, a shop that already
  has a supplier, the trader itself.
- **Sponsored transfers**: a new per-trader Super Admin permission
  (`ra_trade_invite_terms.sponsored_transfers_allowed`), off by default. Only
  where it is on does the owner see a separate, unticked opt-in with the Super
  Admin price. Sponsorship is rechecked at acceptance (permission withdrawn →
  refused), needs the price to match, and a tick for a priced offer. It records
  `core_monthly_pence` only: no plan row, no charge. The trader may then pause
  or restore counter sales only; website, marketing, apps and paid add-ons stay
  under Super Admin.
- **Direct management**: owner-only page `/pos/trade-supplier` (nav "Trade
  Supplier" when a link exists). With a confirm tick, the switch is immediate:
  `kind = supplier`, till on, trader till control removed, recorded price
  cleared, `direct_since`/`direct_by` stored, audited on both shops. No trader
  or Super Admin approval. Account, records and paid services unchanged
  (asserted). Also works for shops that signed up through an invite.
- Not built (open decisions): billing start/cancellation notice, Super Admin
  approval of new invited retailers, several traders per shop, sale/invoice on
  trade acceptance.
- Migration `2026_12_14_220000_add_trade_existing_shop_links` (additive;
  rollback checked).
- Tests: `RaTradeExistingShopTest` 7 tests; one expected message in
  `RaTradeInvitesTest` updated. Full suite 1,991 passed (9,484 assertions).

## Soft Access VAT on service invoices (brief 14 Dec, 03:08)

- Super Admin → Commissions & billing → "Soft Access VAT on service
  invoices". It is off by default and separate from each shop's VAT settings.
  Settings: VAT number (UK formats, normalised) and the HMRC effective date of
  registration. The rate is the standard 20%. Changes are audited
  (`company_vat.changed`).
- Fees and charges stay net. A new statement records the VAT rate and number
  that apply on its issue date (UK time); `net_pence`, `vat_pence` and
  `total_pence` follow from that. A £100 statement is £100 with VAT off and
  £100 + £20 VAT = £120 with VAT on. £0 stays £0. VAT is rounded to the
  nearest penny.
- Issued statements are never re-rated. Switching VAT on or off, or changing
  the date, does not touch existing statements. A waived charge recalculates
  using the statement's own rate. The shop billing page shows Net / VAT /
  Total and the VAT number when VAT applies.
- Nothing is activated: no live VAT, no charges, no customer notifications.
  Open point for review: an open statement issued before the effective date
  stays without VAT even if charges are added after it. Confirm the tax-point
  rule before going live.
- Migration `2026_12_14_230000_add_soft_access_vat` (additive; rollback
  checked).
- Tests: `RaCompanyVatTest` (4 tests). Full suite: 1,995 passed (9,538
  assertions).

## Several traders per shop, category access, switch-back rule and alerts (brief 14 Dec, 03:39)

Supersedes the earlier one-supplier rule and the unrestricted switch back to direct management.

- **Several traders.** A retail shop can link to several traders (unique per
  trader and shop). At most one trader manages the till: a second sponsorship
  opt-in is refused, but the trader can still be accepted as a supplier. Trade
  Buying has a supplier switcher, and orders go to the chosen supplier. The
  Trade Suppliers page lists every supplier. A new-shop invite still refuses an
  email that another trader has an open invite for; existing shops can be
  invited by several traders.
- **Category exclusivity.** Super Admin → Invited shop pricing → "Linked shops
  and category access". A category can be made exclusive to one supplier for
  one shop, but only a category that supplier supplies to that shop. The
  exclusivity lapses if the supplier stops supplying the category.
  - With one claim, other suppliers' products in that category are not
    offered to that shop. Tested for a parts and accessories supplier (devices
    stay open) and for a devices supplier (parts stay open).
  - Two claims on the same category are flagged ("Overlap") and nothing is
    hidden: no priority is invented.
  - The open wholesale marketplace is not filtered by these rules (for review).
- **Switch back to direct management.** A new per-trader Super Admin
  permission, "Shops can switch to direct", off by default.
  - If on: the owner sees £20/month from the switch date with no new trial,
    and confirms that price. The switch is immediate, removes the trader's till
    control and records `direct_monthly_pence`. No plan row is created and
    nothing is charged.
  - If off: there is no self-service switch, a paused till stays paused, and
    add-ons are unchanged. The page shows "please contact Repair Access" (the
    support path is open).
- **Product and price alerts.** Flag `RA_TRADE_NOTIFY_ENABLED`; each trader's
  mode is off by default. Modes: off, manual (preview, then "Send alert now")
  or automatic (`ra:trade-notify-scan`, scheduled hourly at :23, which acts
  only for traders in automatic mode).
  - Audience: all linked shops, or tiers (Standard, Gold, VIP) that the trader
    sets per shop.
  - People: owners always, with managers and cashiers optional.
  - Channels: browser/desktop (the POS "Supplier Alerts" page with an unread
    count) and mobile (recorded as `sandbox`, never pushed).
  - Only linked shops are alerted, and each only about categories it can order.
    Turning alerts on starts from current prices. Repeated sends and scans
    cannot duplicate alerts. No email.
- Migrations: `2026_12_14_240000_trade_multi_supplier` and
  `2026_12_14_250000_create_ra_trade_notifications`. Both are additive and
  their rollback was checked. Rolling back keeps a plain index if a shop
  already has two traders; no data is removed.
- Tests: `RaTradeCategoryAccessTest` (6) and `RaTradeNotifyTest` (4). Updated:
  `RaTradeExistingShopTest` (+1 no-switch test), `RaTradeBuyingTest` and
  `RaTradeInvitesTest`. Full suite: 2,006 passed (9,644 assertions).

## Batch: subscription lifecycle (brief 14 Dec 03:39)

- **Schedule `advance_v2`** (`RA_TRIAL_SCHEDULE`, default `advance_v2`; set
  `monthly_v1` to keep the old monthly trial). Plans that already exist keep
  `monthly_v1` and are not touched by the new runner.
- **Trial and first payment.** 30 free days. Nothing is charged if the shop
  cancels by day 7. On day 8, £20 is collected in advance for days 31–60.
  The pricing, signup, payment and welcome pages show the exact collection
  date, the service period and the cancellation terms before signup.
- **Cancelling before the trial ends.** If the £20 was collected, it is
  refunded once (keyed `ra-refund-{id}`). Retries and renewals stop, and access
  continues to day 30. A late bank confirmation for a cancelled period is
  refunded once, and repeated callbacks change nothing.
- **After the trial.** Cancelling needs 30 days' notice, and the page shows
  the exact end date. A period that starts before the notice ends is still
  collected; nothing is collected after it.
- **Renewals.** Collected 10 days before each 30-day period. A failed payment
  is retried every 5 days while it is still due, with no retry limit or grace
  period invented. Each attempt has one fixed idempotency key. The shop owner
  is emailed each result through the `ra_trial.mailer` (sandbox only).
- **Manage Subscriptions** (`/pos/subscriptions`, owner only):
  - core plan, next payment, upgrade or downgrade from the next period, and
    cancellation with the outcome shown first;
  - paid add-ons with 30 days' notice (recorded only, nothing sent to the
    provider);
  - the Soft Access VAT setting is reused and stays off by default.
- **Gateways.** New `PlanRefundGateway`. The simulated gateway is used on
  staging; Stripe refunds only run in the plan's own mode, with an
  idempotency key. Nothing live is charged or refunded.
- Migration: `2026_12_14_260000_subscription_lifecycle`. It is additive, and
  its rollback was checked.
- Tests: `RaSubscriptionsTest` (11), covering dates, the day-7 no-charge
  cancel, day 8 and renewals, a single refund, retries, double callbacks,
  notice, plan change, add-ons and role checks, emails, and v1 plans left
  untouched. `RaTrialSignupTest` is pinned to `monthly_v1`. Full suite:
  2,017 passed (9,716 assertions).
- Rollback: set `RA_TRIAL_SCHEDULE=monthly_v1`, or run `migrate:rollback
  --step=1` and restore the files listed in the overlay's BEFORE file.
- Open for review: 30-day periods vs calendar months; whether a period that
  starts during the notice is charged in full or in part; the failed-payment
  stop and grace rules; and add-on cancellation through the provider.

## Batch: shop verification and auto-approval (brief 14 Dec 03:39)

- Flag `RA_SHOP_VERIFICATION_ENABLED` (off by default). Provider
  `RA_SHOP_VERIFICATION_PROVIDER=sandbox`. Any other value counts as "no
  service", so the shop waits for a person. No live service is chosen or called.
- **Registration and trial signup** have two optional fields: company number
  and postcode.
  - A **retail** shop that passes is approved straight away.
  - A failed or unclear check leaves the shop **pending** with a plain note.
    Nothing is rejected automatically.
  - **Trade and trade-and-retail** applicants always stay pending for Super
    Admin, even when the check passes.
- When verification is on, trial shops start as pending until the check
  passes. A pending shop is never collected from: the advance schedule skips
  it.
- **Super Admin → Shop Verification** (`/admin/shop-verifications`) shows
  every check, with its evidence lines and outcome, and a "Run again" button
  for pending shops. Approval and rejection stay on the existing shop review.
  An approved shop is never changed by a later check.
- Sandbox rules (sample only):
  - passes: 6–8 digit company number (SC/NI/OC prefix allowed) plus a
    UK-format postcode;
  - fails: `00000000` (not found) and numbers starting `99` (not active);
  - needs review: anything else.
- Migration: `2026_12_14_270000_create_ra_shop_verifications` (new table plus
  two nullable trial-signup columns). It is additive, and its rollback was
  checked.
- Tests: `RaShopVerificationTest` (6). Full suite: 2,023 passed.
- Rollback: switch the flag off; shops then follow the old review path.

### Verification options for review (no service chosen)

| Option | What it can confirm | Gaps and notes |
|---|---|---|
| Companies House public data API (free key) | Company number, active status, registered office, officers | Sole traders and partnerships aren't listed. The registered office is often an accountant's address, not the shop. |
| Google Places / Business Profile data | A matching place at the trading address, its business status, phone and website | Matching is fuzzy, there's a cost per lookup, Google's terms limit storing results, and new shops may not be listed yet. |
| HMRC VAT number check API | A VAT registration and its registered name and address | Many small shops aren't VAT registered. |
| Payment-provider business onboarding (e.g. Stripe business verification on the payout account) | Legal entity, owner identity, bank account | Only works for shops that set up payouts. It's a third-party activation and needs approval. |
| Manual evidence upload (utility bill, shop-front photo) | Trading address | Needs a person to review it, so it isn't automatic. |

Open decisions: which service or combination to use; the policy when a check
fails or the service is down (current behaviour: stay pending for a person);
whether sole traders need a separate path; how long evidence is kept.

## Batch: Theme Shop (brief 14 Dec 03:48/03:55)

- Flag `RA_THEME_SHOP_ENABLED` (off by default), on top of the existing
  `RA_THEMES_ENABLED`. When it is off, the earlier gallery is unchanged. This
  extends the existing gallery, templates, private preview and choose/publish
  steps; nothing was rebuilt.
- **Gallery** (POS → Website Management → Themes, owner only):
  - large full-page thumbnail cards that scroll on hover;
  - filters: Retail Repair, Retail Website, Trade Website, Trade Parts, Trade
    Devices, with counts, "All", an empty state, and the filter kept in the
    address;
  - lazy images and `content-visibility`; 300 themes are tested.
- **Status:** each card shows Available, Sold or Yours.
- **One exact design per shop:** the database allows one shop per design and
  one design per shop. A simultaneous second claim fails cleanly ("just been
  taken") and creates nothing. A sold design can't be used, chosen or published
  by another shop.
- **Branding bar** pinned above the gallery:
  - logo: website logo, an upload (PNG/JPG/WebP, 1 MB) or none;
  - colours: the theme's own, matched to the logo, or chosen;
  - font: the curated list.
  - One draft per shop is applied to every preview, using the CSS variables
    each theme names in its manifest.
  - Colours are darkened when needed so white button text stays at 4.5:1 or
    better.
- **Preview with my shop** (the default action) is the existing private
  preview, now with the branding draft. It shows website-facing details only,
  and orders and requests stay blocked. A test confirms another shop can't see
  this shop's details or branding.
- **Live demo:** `/theme-demo/{slug}/{version}` is public and uses sample
  data ("Sample Phone Repairs"). Its catalogue API returns sample items, and
  every write endpoint returns 403. Set `RA_THEME_DEMO_DOMAIN` to put demos at
  `https://{slug}.{domain}` (staging DNS/hosting is not set up by Claude).
- **Use this theme** (owner only):
  - a confirmation page shows the shop, design, site address, branding and
    that the live site stays as it is;
  - confirming claims the design, records a **sandbox** site
    (`{shop}.{RA_THEME_SITES_DOMAIN}`; no DNS or hosting) and sets the existing
    chosen-theme draft;
  - publishing is still the existing separate owner step. Repeated clicks
    create one site.
- **Super Admin → Theme Catalogue:** list or hide each theme, set its filters
  and pin a version (newest ready by default). Every change is audited, and new
  versions come from theme folders.
- Migration: `2026_12_14_280000_create_theme_shop` (four new tables). It is
  additive, and its rollback was checked.
- Tests: `RaThemeShopTest` (9). Full suite: 2,032 passed.
- Open for review: payment and when assignment happens; reservation and
  re-listing (no release button exists); changing design after a claim
  (currently refused); real full-page thumbnail images for each theme (a
  placeholder is shown until a manifest sets `thumbnail`); demo hosting and
  DNS on staging.

## Follow-up: POS address for a shop with no branch (ChatGPT note 14 Dec 12:15–13:07)

- Cause confirmed in code: `RaDedicatedStorefront::binding()` aborts with 404
  when the shop behind a signed POS address has no active branch (or its chosen
  main branch is inactive). It was reproduced in a test. On live, ChatGPT fixed
  the address by adding the branch through the shop's own `/pos/branches`;
  nothing was changed on live from here.
- That address now answers **503 "This POS is being set up"** instead of
  "not found".
- **Super Admin → POS addresses:**
  - each address shows "Not ready: no active branch" (or "main branch is
    inactive");
  - **Add first branch** creates the branch for that address's shop only, sets
    it as the main branch and the shop's `main_branch_id` when that is empty,
    and is audited;
  - it is refused once the shop has an active branch;
  - adding an address for a shop without a branch shows a "Not ready yet"
    warning.
- No migration. Tests: `RaFrontendSiteFirstBranchTest` (3). Full suite:
  2,035 passed.

## Follow-up: iFix website domain and catalogue copy preview (ChatGPT notes 14 Dec 14:04/14:15)

- **Website domain clash.** The owner's Website Domains screen refuses an
  address only when it is exactly the platform host or a host registered in
  Super Admin → POS addresses. That check ignores On/Off, so a row switched
  Off still blocks it.
  - So `testweb.ifixrepairs.co.uk` is most likely registered there as a POS
    address. This was not checked on live from here.
  - The message now says so: "This address is registered as a shop POS
    address (switched off)…".
  - Sibling hosts of a POS address are accepted (tested).
- **`php artisan ra:catalogue-copy-preview {from} {to} {branch}
  [--from-branch=] [--out=]`** is read-only: it never writes to the database,
  and this is tested. It writes a CSV and prints its sha256 and these counts:
  ready, review, excluded (QA/TEST), conflict (SKU already in the target).
  - Reasons a row is held back: generic name (e.g. "Samsung"), missing
    category, channel or price; a device without a model; serialized stock
    that needs one IMEI per unit; a negative quantity; or an unverified
    default-looking quantity (a value shared by most rows, e.g. 10).
  - Only ready rows propose an opening quantity.
  - It has no apply step. Copying needs the owner's approval of the exact
    preview (its sha256).
- Tests: `RaCatalogueCopyPreviewTest` (2), plus 1 in
  `RaFrontendSiteFirstBranchTest`. Full suite: 2,038 passed.
- **Owner's confirmation (via ChatGPT, 14:27/14:33): copy, do not transfer.**
  - `ra:catalogue-copy-preview --accept-reason=unverified_default_quantity_10`
    marks rows held back only for that reason as ready, once the owner
    confirms those counts. The preview names the accepted reasons.
  - `ra:catalogue-copy-apply {preview} {from} {to} {branch}
    --approved-sha=<sha256>` runs only against the exact approved file;
    an edited or different file is refused. It creates only the "ready"
    rows, as new records owned by the target shop:
    - product and detail fields, plus categories matched or created by name
      in the target;
    - opening stock at the target branch, with a `catalogue_copy_opening`
      movement.
  - The source shop is never changed (tested). Rows that need a device model
    are skipped as `device_mapping_needed`, because device ids are
    shop-specific.
  - A SKU already in the target is skipped, and a row whose source count
    changed since the preview is skipped. Repeating the apply creates
    nothing. It is audited as `catalogue.copy_applied` with the preview
    sha256.
  - Customers, orders and payments are never read.
  - Tests: `RaCatalogueCopyPreviewTest` (5).

## 15 Dec: Customer website domain release and in-stock website publish preview

Source: ChatGPT note from 15 Dec. A shop's customer website address was refused as "the POS address", the shop's in-stock products showed "POS only", and the shop had no repair services.

- **Cause in code:** a website domain is refused only when it is the platform host or appears in Super Admin → POS addresses (in any status). A customer website address added there by mistake blocks the domain.
- **Super Admin → POS addresses → "Release for website":**
  - only for a switched-off address, and audited as `frontend_site.release`;
  - a released address no longer blocks the shop's website domain and never serves the POS;
  - "Switch on" undoes it, unless the host is now a website domain.
- **`php artisan ra:website-publish {shop} {branch} [--out=]`** (read-only):
  - prints the shop's POS addresses, website domains and repair-service counts;
  - writes a CSV plus its sha256, sorting every active product into ready / held / already for website;
  - held reasons: qa_or_test_row, postage_charge_product, missing_category, category_inactive, missing_channel, channel_not_sold_online, missing_price, no_stock_at_branch, generic_name.
- **Applying:** `--preview=<csv> --approved-sha=<sha> [--actor=]` marks only rows that are still ready. Stock and prices are never changed; the action is audited as `website.products_published` and is idempotent; a tampered file is refused.
- **Tests:** `RaWebsitePublishTest` (3). Full suite 2,044 passed.
- **Rollback:**
  - set the released row back on ("Switch on") after removing the website domain;
  - set `publish_website = 0` for the product ids listed in the audit entry;
  - no migration.
- **Blocked:**
  - repair prices: the shop's public site is not reachable from the build environment. Import through the existing repair CSV review flow;
  - live checks and applying anything need hosting plus the owner's approval.
