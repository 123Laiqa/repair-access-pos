# Theme Store: go-live checklist

Everything ships switched off. Staging uses the simulated test-payment page.
No secrets go in this file, the repository or chat. Keys are entered in
Super Admin, or in the server's `.env` by the hosting operator.

## 1. Stripe (Repair Access's own account)

The Theme Store uses the existing **Super Admin → Platform Stripe** settings.
These are the same keys used for websites, apps and statements.

1. Super Admin → Platform Stripe: enter the publishable key, secret key and
   webhook signing secret. Pick **test** first.
2. In the Stripe Dashboard, add the webhook endpoint
   `https://<POS domain>/payments/platform/stripe/webhook`, with these events:
   - `checkout.session.completed`
   - `checkout.session.async_payment_succeeded`
   - `checkout.session.async_payment_failed`
   - `checkout.session.expired`
3. `.env`: `RA_THEME_GATEWAY=stripe`. With test keys, card payments run in
   Stripe test mode.
4. Live charging needs the product owner's go-ahead. Once approved:
   - switch the Stripe settings to **live** with live keys;
   - set `RA_THEME_LIVE_PAYMENTS=true`.

   Live keys are refused until that flag is true.

Each order is fulfilled once. It is triggered by the signed webhook, or by a
server-side check with Stripe when the owner returns from the payment page.
The amount and currency must match the order. Orders marked "Needs refund" are
refunded from Super Admin → Theme catalogue.

## 2. Hosting

| What | Example | Why |
|---|---|---|
| Sites domain + wildcard DNS | `*.sites.<your domain>` → server IP | Each shop's theme site is `<shop>.sites.<your domain>` |
| Wildcard SSL for it | AutoSSL / Let's Encrypt (DNS validation) | Theme sites run on HTTPS |
| Demo domain + wildcard | `*.demo.<your domain>` | Public demos with sample data |
| Server public IP (and/or CNAME host) | `203.0.113.10` | The "Go live on my main domain" DNS check |
| `.env` | `RA_THEME_SITES_DOMAIN`, `RA_THEME_DEMO_DOMAIN`, `RA_THEME_SERVER_IPS`, `RA_THEME_SERVER_HOST` | Tells the POS the above |
| Migrations | `2026_12_16_150000`, `2026_12_16_160000` (additive) | Licences, orders, holds, tiers, roles, history |
| Flags, in order | `RA_THEMES_ENABLED`, `RA_THEME_SHOP_ENABLED`, `RA_THEME_STORE_ENABLED`, later `RA_THEME_GOLIVE_ENABLED` | Release in steps |

The wildcard sites host must reach the POS the same way connected frontend
sites do: either through the signed frontend package, or by pointing its
document root at the POS. That choice is the hosting operator's.

No cron line is needed: a design hold lapses on its own when read.
`php artisan ra:theme-holds-expire` can be run by hand.

## 3. Rollback

- Turn `RA_THEME_STORE_ENABLED` and `RA_THEME_GOLIVE_ENABLED` off. The gallery
  falls back to the Theme Shop without purchases.
- A shop's main domain is rolled back from its Go-live page. Super Admin can
  also clear the shop's published theme.
- Both migrations are additive. Their `down()` restores the previous tables.
