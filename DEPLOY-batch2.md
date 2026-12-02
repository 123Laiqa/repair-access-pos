# Deploy: features batch 2 (branch `features-batch-2`)

Live server: `/home/phonelabs/repair-access`, website `/home/phonelabs/testweb.phonelabsburnley.co.uk`.

## Before
1. Back up the database and every file listed by `git diff --name-only main..features-batch-2`.
2. Compare each live file with `main` (your developer may have changed live files). Merge if different.

## Copy
- Every changed file under `pos/` → `repair-access/` (same path).

## Settings (.env on the server)
- `RA_PLATFORM_STRIPE_SECRET` = Repair Access Stripe secret key (for selling websites/apps)
- `RA_PLATFORM_STRIPE_WEBHOOK_SECRET` = signing secret of the Stripe webhook below
- Stripe dashboard → Webhooks → `https://phonelabsburnley.co.uk/payments/platform/stripe/webhook`
  events: checkout.session.completed, invoice.paid, invoice.payment_failed, customer.subscription.updated, customer.subscription.deleted

## Commands (cPanel cron, one-off)
```
cd /home/phonelabs/repair-access && php artisan migrate --force && php artisan optimize:clear && php artisan config:cache && php artisan view:cache
php artisan ra:test-data --shops=3,1,17     # 4 trade-in conditions per shop + test stock and repairs
```
Later: `php artisan ra:test-data --shops=3,1,17 --remove` deletes only the test stock and repairs.

## Scheduler (cPanel cron, every minute) — needed for marketplace sync every 10 minutes
```
* * * * * cd /home/phonelabs/repair-access && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

## New pages
| Page | Who |
|---|---|
| /pos/pricing/bulk | owner, manager |
| /pos/settings/card-terminals | owner |
| /pos/marketplaces | owner, manager |
| /pos/online-platforms | owner |
| /admin/online-platforms | super admin |

## Card terminals
- SumUp: webhook is `https://phonelabsburnley.co.uk/payments/terminals/sumup/{token}` (set automatically per terminal).
- Worldpay: needs Worldpay IPS Cloud onboarding (paypoint reference + till activation code). The connection header used for the licence key must be confirmed during Worldpay certification.
