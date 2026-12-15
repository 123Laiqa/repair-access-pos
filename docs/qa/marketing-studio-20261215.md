# Marketing Studio (staging QA, 15 Dec 2026)

Branch `claude/marketing-tools-batch2`, built on top of `claude/competitor-gaps-batch1`.
Staging only. Every switch is off and every provider is a fake by default.

## What it adds
- **Marketing Studio** (POS, owner and manager): Google Ads daily figures with change against the previous period, connected accounts, design orders, social posts.
- **Google Ads**: the owner connects their own Google Ads account (OAuth). `ra:marketing-run --ads` pulls daily clicks, impressions, cost and conversions into `ra_google_ads_daily`.
- **Social posting** to Facebook Page, Instagram, TikTok and Google Business Profile. Posts by managers wait for the owner's approval; nothing publishes without an approved post. TikTok posts go up private (SELF_ONLY) until TikTok audits the app. Google Business Profile posts are handed to the existing GBP queue (`ra_gbp_posts`).
- **AI banners and videos**: Super Admin sets each design product's provider, cost and price (price below cost is refused). POS admins pay from a prepaid marketing balance; the price is taken up front and refunded once if the design fails. Providers: OpenAI images, Claude (SVG banners, sanitised), Higgsfield (video).
- **Super Admin**: "Marketing Studio prices" page with cost, price and margin per product, and a credit grant for a shop's balance.
- Media for Meta and TikTok is served from a signed public link that expires after 3 days.

## Switches (`config/ra_marketing.php`)
`RA_MARKETING_ENABLED`, then `google_ads.enabled`, `social.enabled`, `design.enabled`. Providers default to `fake`.

## Tests
`php artisan test --filter=RaMarketingTest`: 13 tests pass. Full suite: 2059 pass, 13 fail, the same 13 that fail on unchanged main in this environment (gift cards, loyalty, retail acceptance, commissions, cash session route).

## Before any live switch-on
- Confirm the API versions in config (Google Ads `v21`, Meta Graph `v21.0`) and the Higgsfield endpoints against each platform's current docs.
- Accounts the owner must open (Claude opens none): Google Ads API developer token and an OAuth client; a Meta app with app review for page and Instagram publishing; a TikTok developer app with Content Posting API audit and a verified domain; Higgsfield API key and secret; OpenAI and Anthropic API keys; Google Business Profile API access.
- Card top-up of the marketing balance by owners is a later follow-up; for now Super Admin grants credit.

## Rollback
`php artisan migrate:rollback --path=database/migrations/2026_12_15_200000_create_ra_marketing_studio.php`, then restore `routes/web.php` and `resources/views/ra/layout.blade.php` from the BEFORE hashes, and remove the new files listed in the manifest.
