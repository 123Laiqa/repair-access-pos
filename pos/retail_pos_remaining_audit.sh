#!/usr/bin/env bash
# Repair Access: read-only delivery audit. No DB writes, migrations, emails or payment requests.
set -u
cd /home/phonelabs/repair-access || { echo 'ERROR: application directory missing'; exit 1; }
export APP_CONFIG_CACHE="${APP_CONFIG_CACHE:-bootstrap/cache/config.php}"
echo 'RETAIL POS DELIVERY AUDIT (READ ONLY)'
date -u '+UTC: %Y-%m-%d %H:%M:%S'
echo '=== BASIC HEALTH ==='
php artisan --version
php artisan route:list --json > /tmp/ra_pos_routes_audit_$$.json || { echo 'ERROR route:list failed'; exit 1; }
python3 - /tmp/ra_pos_routes_audit_$$.json <<'PY'
import json,sys
routes=json.load(open(sys.argv[1]));
if isinstance(routes,dict): routes=routes.get('routes',[])
areas={
'Core checkout':['pos/checkout','pos/sales','pos/invoices'],
'Stock / purchasing':['pos/inventory','pos/stock-controls','pos/purchase-orders'],
'Returns / till':['pos/returns','pos/financial','pos/financial/reconciliation'],
'Staff / access':['pos/staff','pos/customer-service-access'],
'Tax / margin':['pos/tax-settings','pos/branch-tax-settings','pos/margin-preflight'],
'Stripe / payments':['pos/settings/stripe','pos/online-payments','payments/stripe/{shop}/{mode}/webhook'],
'Hardware':['pos/hardware'],
'Support / CRM':['pos/support','pos/customers','pos/website-requests'],
'Offers / referrals':['pos/vouchers','pos/referrals'],
'Supplier / quotes':['pos/purchase-orders','pos/quotes'],
}
paths={r.get('uri','').strip('/') for r in routes}
for area,targets in areas.items():
 print('\n'+area)
 for t in targets:
  status='FOUND' if t in paths else 'NOT AT THIS EXACT PATH (may use another route)'
  print('  '+status+' '+t)
print('\n=== RELATED ROUTES (bounded listing) ===')
keys=['voucher','referral','support','ticket','notification','quote','mail','supplier','customer','website','warranty','payment']
found=[r for r in routes if r.get('uri','').startswith('pos/') and any(k in r.get('uri','').lower() for k in keys)]
for r in found[:110]: print('  '+r.get('method','')+' '+r.get('uri','')+' '+r.get('name',''))
if len(found)>110: print('  ... '+str(len(found)-110)+' more related routes omitted')
PY
rm -f /tmp/ra_pos_routes_audit_$$.json
printf '\n=== NONSECRET CONFIG FLAGS ===\n'
php artisan tinker --execute='foreach (["app.env","app.debug","ra_financial.actions_enabled","ra_stripe.mode","ra_stripe.checkout_enabled","ra_stripe.live_enabled"] as $key) { $v=config($key); echo $key."=".(is_bool($v)?($v?"ON":"OFF"):(is_scalar($v)?$v:"unset")).PHP_EOL; }' 2>&1 | tail -10
printf '\n=== IMPORTANT FILES AND TEST COVERAGE ===\n'
for file in tests/Feature/RaW167FinancialCashSessionTest.php tests/Feature/RaW141ReservationProtectionTest.php tests/Feature/RaW172StockTransferSecurityTest.php tests/Feature/RaW53GoodsReceiptSecurityTest.php; do if test -f "$file";then echo "PRESENT $file";else echo "MISSING $file";fi;done
printf '\n=== PROJECT TRACKED CHANGES ===\n'
if command -v git >/dev/null && test -d .git; then git status --short | head -60; else echo 'Git working tree not available'; fi
echo '=== END: No live payments, emails, or DB mutations performed ==='
