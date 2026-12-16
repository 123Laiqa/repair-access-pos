# QA note: trade website batch 2 (16 Dec 2026)

Branch `claude/trade-website-batch2-20261216`, built on batch 1
(`claude/trade-website-sections-20261216`, 7f5e47a). Staging and sample data only.

## Switches (all off by default)

| Setting | Effect |
| --- | --- |
| `RA_TRADE_WEBSITE_ENABLED` | Master switch for the trade website work. |
| `RA_TRADE_ACCOUNTS_ENABLED` | Trade applications, trade prices, trade orders, POS **Website Trade** screen. Every route 404s while off. |
| `RA_TRADE_PARTS_SECTION_ENABLED` | Parts in the website catalogue payload. Keep off until the storefront has a Parts tab. |

## Database

Migration `2026_12_16_180000_trade_website_accounts_orders`: adds nullable
columns to `ra_trade_buyer_accounts` (company, VAT, contact, terms, review),
creates `ra_price_list_breaks`, `ra_trade_web_orders`,
`ra_trade_web_order_lines`. Short explicit index names; only `dateTime`
columns besides the standard timestamps. Checked fresh install, rollback and
reapply on MySQL 8.0 and MariaDB 10.6.

Existing approved trade buyers (from Price Lists → trade buyers) keep working
for app prices. They need a price list set on the Website Trade screen before
they see website trade prices.

## Tests

`tests/Feature/RaTradeWebsiteAccountsTest.php` (7 tests): flags off, sign-in
and registered website required, application and approval states, owner and
manager allowed and cashier refused, price list prices ex VAT with quantity
breaks, minimum order, stock check, pay-on-account refusal, no stock moved on
order, order accept once only, two shops kept apart (POS screen, approvals,
price lists, products, website domains), parts in the catalogue only when on.
Related suites (trade POS, price lists, website home and sections, storefront)
still pass.

## Manual check on staging

1. Turn on `RA_TRADE_WEBSITE_ENABLED` and `RA_TRADE_ACCOUNTS_ENABLED`, run
   `php artisan config:clear`.
2. Sign in to a sample shop website account and post an application.
3. In POS as owner, open **Website Trade**, approve with a price list,
   minimum order and pay on account; add a quantity break.
4. Read trade prices and place an order from the website account; check it
   appears in Website Trade, then accept it.
5. Sign in as a cashier and check Website Trade is refused.

## Rollback

Turn the switches off and run `php artisan config:clear` (instant; nothing
shows). To remove the tables and columns:
`php artisan migrate:rollback --path=database/migrations/2026_12_16_180000_trade_website_accounts_orders.php`
(take a database backup first; trade applications and website trade orders
are deleted).
