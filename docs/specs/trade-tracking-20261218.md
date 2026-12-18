# Retail ⇄ trade tracking (18 Dec 2026)

Product owner (18 Dec, call): retail and trade POS admins need pages to track what they are buying,
booking and offering between them: trade repairs, parts, devices and accessories, with status updates
and proper emails.

Everything is behind `RA_TRADE_TRACKING_ENABLED` (default off). While off, no screen, email or
route changes (the new routes 404) and only the shop owner is emailed about a trade job, as before.

## What it adds

- **Buying & Selling Tracker** (`/pos/trade/tracking`, owner or manager, nav "Trade Tracking").
  - *What I'm buying and booking*: trade repair jobs the shop sent, trade orders it placed.
  - *What I'm offering and selling*: trade repair jobs received as a provider, trade orders received.
  - Filters: everything / repairs / parts / accessories / devices; open, finished or cancelled, all.
  - Each row: type, reference, other shop, what, a stage bar, tracking number, latest update.
- **Trade order delivery stages** (`/pos/trade/tracking/orders/{id}`): after the supplier accepts an
  order, it marks it Packed, then Dispatched (optional courier and tracking number), and either side
  marks it Delivered/Received. Each step is a dated update both shops see, and queues an email to the
  other shop's owner in `ra_trade_order_mail_outbox`. Nothing moves stock or takes payment.
- **Trade job tracking card** on the trade job page: IMEI, courier, tracking number (either side), and
  the sending shop's own repair ticket (sending side only, own shop only). Linking a ticket copies its
  IMEI when the job has none.
- **Update your customer** (sending shop): sets the linked repair ticket's status and writes the same
  `ra_repair_events` row a staff status change writes, so the shop's existing customer status-email
  rules decide what the customer gets. No trade price or trade shop name is shared. A status is
  suggested from the trade job (accepted → diagnosing, in repair → in progress, completed → ready).
- **Warranty, quality and dispute cases** now alert the other shop in POS and queue an email.
- **Trade job emails to the sender** also go to the manager who sent the job, when not the owner.
- **Automatic sending**: `ra:trade-send-mail --auto` runs every five minutes from the scheduler and
  sends pending trade job and trade order emails, only while `RA_TRADE_MAIL_AUTO_SEND` is on (default
  off; needs the server's `schedule:run` cron). Failed rows are never retried automatically.
  `--orders` makes the manual modes work on the order outbox.

## Flags

| Flag | Default | Effect |
|---|---|---|
| `RA_TRADE_TRACKING_ENABLED` | false | Tracker, order stages, job tracking card, customer update, case alerts, creator email |
| `RA_TRADE_MAIL_AUTO_SEND` | false | Scheduler sends queued trade emails (to the two shops only) |
| `RA_TRADE_MAIL_BATCH` | 20 | Emails per outbox per run |

## Switch on (staging first)

Run migrations (`2026_12_18_120000_add_ra_trade_tracking`), set `RA_TRADE_TRACKING_ENABLED=true`.
Leave `RA_TRADE_MAIL_AUTO_SEND` off until email sending is approved for the environment.

## Rollback

Set the flag off. The migration is additive (nullable columns on `ra_trade_jobs` and `ra_trade_orders`,
two new tables); `down()` drops exactly those.

## Not built

- Website trade orders (from storefront trade accounts) are not on the tracker; it covers shop-to-shop only.
- No SMS or WhatsApp to the other shop; email and in-POS only.
- Courier tracking numbers are stored and shown, not looked up with a carrier (no carrier API access).

Tests: `tests/Feature/RaTradeTrackingTest.php` (7). Full suite: 2482 tests OK.
