#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/../.."
if [[ ${GITHUB_ACTIONS:-} != true || ${DB_HOST:-} != 127.0.0.1 || ${DB_DATABASE:-} != ra_handover_ci ]]; then
  echo "Refusing anything except the disposable GitHub Actions database." >&2; exit 2
fi
export APP_ENV=testing APP_URL=http://127.0.0.1:18991 RA_HANDOVER_QA_ONLY=1
export RA_CUSTOMER_HANDOVER_ENABLED=true RA_MFA_ENFORCE=false BCRYPT_ROUNDS=4
export SESSION_DRIVER=file SESSION_DOMAIN=null SESSION_SECURE_COOKIE=false SESSION_COOKIE=ra_handover_ci SESSION_PATH=/ SESSION_SAME_SITE=lax SESSION_ENCRYPT=false
export APP_DEBUG=false APP_KEY=base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI=
export CACHE_STORE=array MAIL_MAILER=array QUEUE_CONNECTION=sync BROADCAST_CONNECTION=null
# DO NOT point this at any production, staging or customer's database. The schema name is fixed.
php artisan migrate:fresh --force
fixture=$(mktemp); log=$(mktemp)
chmod 600 "$fixture" "$log"
cleanup(){ if [[ -n ${server:-} ]]; then kill "$server" 2>/dev/null || true; fi; rm -f "$fixture" "$log"; }
trap cleanup EXIT
php tools/ci/customer-handover-fixture.php seed > "$fixture"
export RA_CUSTOMER_HANDOVER_OWNERS=$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["allowlist"])' "$fixture")
(cd public && exec env PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:18991 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) > "$log" 2>&1 &
server=$!
for i in $(seq 1 50); do if curl --silent --fail --output /dev/null "$APP_URL/login"; then break; fi; sleep .2; done
python3 tools/ci/customer-handover-concurrency.py "$fixture" || { tail -80 "$log"; exit 1; }
