#!/usr/bin/env bash
# Repair Access R1 read-only inventory. No migrations, cache clears or data writes.
set -u
cd "${1:-/home/phonelabs/repair-access}" || exit 1
printf '=== R1_READ_ONLY_AUDIT ===\n'
printf 'Project: %s\n' "$PWD"
php -v | head -n 2
php artisan --version
printf '\n=== Working tree (if git) ===\n'
if [ -d .git ]; then git status --short | head -n 40; else echo 'No git metadata'; fi
printf '\n=== Critical source files and hashes ===\n'
for f in app/Http/Controllers/RaOperationsController.php app/Services/RaStripeStockReservationService.php app/Services/RaStripePaymentService.php tests/Feature/RepairAccessOperationsTest.php phpunit.xml; do
 if [ -f "$f" ]; then sha256sum "$f"; php -l "$f" 2>/dev/null | tail -n 1 || true; else printf 'MISSING %s\n' "$f"; fi
done
printf '\n=== Relevant routes ===\n'
php artisan route:list --path=pos --compact 2>/dev/null | grep -Ei 'checkout|repair|refund|return|stock|receipt|invoice|collection' | head -n 100 || php artisan route:list --path=pos | grep -Ei 'checkout|repair|refund|return|stock|receipt|invoice|collection' | head -n 100 || true
printf '\n=== Website API routes ===\n'
php artisan route:list --path=api/v1 2>&1 | head -n 100
printf '\n=== Test configuration (never run tests without isolation check) ===\n'
php -r '$x=simplexml_load_file("phpunit.xml"); if(!$x){exit(1);} foreach($x->php->env as $e){$n=(string)$e["name"];if(in_array($n,["APP_ENV","DB_CONNECTION","DB_DATABASE","DB_URL"],true)) echo $n."=".(string)$e["value"].PHP_EOL;}'
printf '\n=== Migration status (metadata read) ===\n'
php artisan migrate:status --no-ansi 2>&1 | tail -n 22
printf '\n=== Audit complete; no write operation requested ===\n'
