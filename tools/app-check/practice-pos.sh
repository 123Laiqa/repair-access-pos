#!/usr/bin/env bash
# A throwaway POS with made-up shops, for the phone check. usage: practice-pos.sh <folder for its files>   Prints nothing secret: all of it is made up.
set -euo pipefail
W=$1; mkdir -p "$W"; cd "$(dirname "$0")/../../pos"
openssl req -x509 -newkey rsa:2048 -nodes -days 5 -subj /CN=practice-pos -addext subjectAltName=IP:10.0.2.2 -addext basicConstraints=critical,CA:TRUE -keyout "$W/key.pem" -out "$W/ca.pem" 2>/dev/null
composer install -q --no-interaction --prefer-dist
[ -f .env ] || { cp .env.example .env; php artisan key:generate -q; }
touch "$W/db.sqlite"
export APP_ENV=local APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE=$W/db.sqlite CACHE_STORE=file SESSION_DRIVER=file QUEUE_CONNECTION=sync MAIL_MAILER=array \
  RA_SPT_SAMPLE_SHOP_IDS=1 RA_SPT_DASHBOARD_ENABLED=true RA_MOBILE_STAFF_API_ENABLED=true RA_MOBILE_ADMIN_API_ENABLED=true RA_MOBILE_FULL_APP=true \
  ASSET_URL=https://10.0.2.2:8443 RA_MOBILE_READ_ONLY_SHOPS=1 RA_MOBILE_APP_PAGES_SHOPS=all RA_MOBILE_ANDROID_EVA_SHOPS=all RA_MFA_SKIPS_ENABLED=true RA_SUPPORT_CHAT_ENABLED=true RA_AGENT_CHAT_SHOPS=all RA_AGENT_PRO=true RA_AGENT_PRO_VOICE_SHOPS=all RA_EVA_HANDS_SHOPS=all RA_EVA_TEST_LIMITS=true RA_PLATFORM_ACCOUNTS=true RA_PRICE_PAGE_SHOPS=all RA_PHONE_TRADE_SHOPS=3 RA_MOBILE_TRADE_SHOPS=3 RA_FINANCIAL_ACTIONS_ENABLED=true PHP_CLI_SERVER_WORKERS=4
php artisan migrate --force -q
php artisan tinker --execute="require '$OLDPWD/tools/app-check/sample-shops.php';"
nohup php artisan serve --port=8123 >"$W/pos.txt" 2>&1 &
cat > "$W/tls.cjs" <<'J'
const fs = require('fs'), http = require('http'), W = process.argv[2];
require('https').createServer({ key: fs.readFileSync(W + '/key.pem'), cert: fs.readFileSync(W + '/ca.pem') }, (q, r) => q.pipe(http.request({ port: 8123, method: q.method, path: q.url, headers: q.headers }, a => { r.writeHead(a.statusCode, a.headers); a.pipe(r); }).on('error', () => r.writeHead(502).end()))).listen(8443);
J
nohup node "$W/tls.cjs" "$W" >"$W/tls.txt" 2>&1 &
sleep 5; curl -s -o /dev/null -w 'practice POS answers %{http_code}\n' --cacert "$W/ca.pem" --resolve practice:8443:127.0.0.1 --connect-to 10.0.2.2:8443:127.0.0.1:8443 https://10.0.2.2:8443/login
