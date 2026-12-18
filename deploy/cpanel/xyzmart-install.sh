#!/bin/bash
# Theme Store TEST install on the xyzmart cPanel account (plan: docs/ops/xyzmart-theme-store-test.md).
# Run by cPanel Git deployment on the xyzmart account only. It never touches the Burnley POS.
# Action comes from ~/themestore-control/action: probe | install | status | check.
#   probe   - prints PHP / composer / uapi / disk facts, changes nothing.
#   install - copies the app to ~/themestore-test, composer install, creates the test database and
#             user on first run (password generated here and written only to the server .env),
#             migrates, seeds 3 sample shops (their one-time passwords go to ~/themestore-test-logins.txt,
#             mode 600, never to the log). Payments simulated, mail to log, no hosting/stock/marketplace.
#   status  - prints app version and switch values (names and true/false only).
# Roll back: remove the three subdomains, delete ~/themestore-test and the xyzmart_themestore database/user.
set -u
[ "$(id -un)" = "xyzmart" ] || { echo "FAIL not the xyzmart account"; exit 1; }
H=/home/xyzmart
REPO=$H/themestore-repo
T=$H/themestore-test
CTL=$H/themestore-control
mkdir -p "$CTL" "$H/themestore-logs"
ACTION=$(tr -dc 'a-z' < "$CTL/action" 2>/dev/null)
TS=$(date +%Y%m%d-%H%M%S)
LOG=$H/themestore-logs/install-$TS-$ACTION.log
exec >>"$LOG" 2>&1   # no /dev/fd on this host, so no tee
echo "START $ACTION $TS commit $(git -C "$REPO" rev-parse --short HEAD 2>/dev/null)"

PHP=""
for p in /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /opt/alt/php82/usr/bin/php /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/ea-php82/root/usr/bin/php /usr/local/bin/php /usr/bin/php; do
  [ -x "$p" ] && "$p" -r 'exit(PHP_VERSION_ID >= 80200 && extension_loaded("zip") ? 0 : 1);' 2>/dev/null && { PHP=$p; break; }
done
COMPOSER=""
for c in /opt/cpanel/composer/bin/composer /usr/local/bin/composer /usr/bin/composer; do [ -f "$c" ] && { COMPOSER=$c; break; }; done

case "$ACTION" in
probe)
  echo "php: ${PHP:-none >= 8.2} $( [ -n "$PHP" ] && "$PHP" -r 'echo PHP_VERSION;')"
  [ -n "$PHP" ] && echo "php ext: $("$PHP" -m | tr '\n' ' ' | grep -oE 'pdo_mysql|mbstring|intl|gd|zip|bcmath|curl|openssl' | sort -u | tr '\n' ' ')"
  for q in /opt/alt/php8*/usr/bin/php /opt/cpanel/ea-php8*/root/usr/bin/php; do [ -x "$q" ] && echo "candidate $q $("$q" -r 'echo PHP_VERSION, extension_loaded("zip")?" zip":" no-zip";' 2>/dev/null)"; done
  echo "composer: ${COMPOSER:-none}"
  echo "unzip: $(command -v unzip || echo none)"
  echo "uapi: $(command -v uapi || echo none)"
  echo "disk: $(du -sh $H 2>/dev/null | cut -f1)"
  echo "app present: $([ -f $T/pos/artisan ] && echo yes || echo no)"
  echo "END probe"; exit 0 ;;
status)
  [ -f "$T/pos/.env" ] || { echo "FAIL not installed"; exit 1; }
  grep -E '^(APP_ENV|APP_URL|RA_[A-Z_]+)=' "$T/pos/.env" | grep -vE 'KEY|TOKEN|SECRET|PASSWORD'
  echo "END status"; exit 0 ;;
check)
  # Fetch the test pages from the server itself (status codes only).
  for u in https://themestore.xyzmart.shop/ https://themestore.xyzmart.shop/login https://themestore.xyzmart.shop/theme-demo/aurora-repair/1.0.0 \
           https://aurora-repair.demo.xyzmart.shop/ https://demo-phone-repairs.sites.xyzmart.shop/; do
    echo "$u $(curl -s -o /dev/null -m 30 -w '%{http_code} ssl=%{ssl_verify_result} %{redirect_url}' "$u")"
  done
  tail -n 5 "$T/pos/storage/logs/laravel.log" 2>/dev/null | cut -c1-300
  echo "END check"; exit 0 ;;
install) ;;
*) echo "FAIL unknown action '$ACTION'"; exit 1 ;;
esac

[ -n "$PHP" ] || { echo "FAIL no PHP 8.2+"; exit 1; }
[ -n "$COMPOSER" ] || { echo "FAIL no composer"; exit 1; }
mkdir -p "$T/pos"
rsync -a --delete --exclude='/.env' --exclude='/storage/' --exclude='/vendor/' --exclude='/node_modules/' --exclude='/bootstrap/cache/' --exclude='/tests/' "$REPO/pos/" "$T/pos/" || { echo "FAIL copy"; exit 1; }
mkdir -p "$T/pos/storage/"{app/public,framework/cache/data,framework/sessions,framework/views,logs} "$T/pos/bootstrap/cache"
echo "code copy ok"
cd "$T/pos" || exit 1
COMPOSER_HOME=$H/.composer "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress 2>&1 | tail -3
[ -f vendor/autoload.php ] || { echo "FAIL composer install"; exit 1; }
echo "composer ok"

if [ ! -f .env ]; then
  DBN=xyzmart_themestore; DBU=xyzmart_ts
  DBP=$(head -c 48 /dev/urandom | tr -dc 'A-Za-z0-9' | head -c 28)
  uapi Mysql create_database name=$DBN >/dev/null 2>&1
  uapi Mysql create_user name=$DBU password="$DBP" | grep -q 'status: 1' || { echo "FAIL create db user (already exists? remove it to start again)"; exit 1; }
  uapi Mysql set_privileges_on_database user=$DBU database=$DBN privileges='ALL PRIVILEGES' | grep -q 'status: 1' || { echo "FAIL db privileges"; exit 1; }
  umask 077
  cat > .env <<EOF
APP_NAME="Repair Access Theme Store (test)"
APP_ENV=staging
APP_DEBUG=false
APP_KEY=
APP_URL=https://themestore.xyzmart.shop
LOG_CHANNEL=single
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=$DBN
DB_USERNAME=$DBU
DB_PASSWORD=$DBP
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
RA_THEMES_ENABLED=true
RA_THEME_SHOP_ENABLED=true
RA_THEME_STORE_ENABLED=true
RA_THEME_GATEWAY=simulated
RA_THEME_LIVE_PAYMENTS=false
RA_THEME_GOLIVE_ENABLED=false
RA_THEME_DEMO_DOMAIN=demo.xyzmart.shop
RA_THEME_SITES_DOMAIN=sites.xyzmart.shop
RA_MFA_ENFORCE=false
EOF
  unset DBP
  "$PHP" artisan key:generate --force >/dev/null && echo "env created (database $DBN, user $DBU)"
fi
grep -q '^RA_THEME_GATEWAY=simulated$' .env && grep -q '^RA_THEME_LIVE_PAYMENTS=false$' .env || { echo "FAIL .env must keep simulated payments"; exit 1; }
"$PHP" artisan config:clear >/dev/null
"$PHP" artisan migrate --force 2>&1 | tail -3
"$PHP" artisan storage:link >/dev/null 2>&1
if [ ! -f "$H/themestore-test-logins.txt" ]; then
  umask 077
  "$PHP" artisan ra:theme-store-demo-seed > "$H/themestore-test-logins.txt" 2>&1 && echo "sample shops seeded; one-time logins saved in ~/themestore-test-logins.txt (not in this log)" || { echo "seed refused:"; grep -i refused "$H/themestore-test-logins.txt"; }
fi
"$PHP" artisan view:cache >/dev/null 2>&1
echo "END install"
