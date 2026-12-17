#!/usr/bin/env bash
# Runs every migration against MySQL/MariaDB with production's strict settings (16 Dec 2026).
# The PHPUnit suite uses SQLite, which accepts index names over 64 characters and a second
# TIMESTAMP NOT NULL column; production refuses both. This script catches those before deploy.
#
#   DB_CONNECTION=mysql|mariadb DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=ra_ci \
#   DB_USERNAME=root DB_PASSWORD=... BASE_REF=origin/main pos/tools/ci/mysql-migrations.sh
#
# 1. Fresh install: migrate:fresh on an empty database.
# 2. Upgrade: an empty database gets the migrations that already exist at BASE_REF (as they read
#    now), then the plain `migrate` applies the new ones, as a deploy to an existing server does.
# Run from the repository root or pos/. Needs git history for BASE_REF (fetch-depth: 0 in CI).
set -euo pipefail
cd "$(dirname "$0")/../.."   # pos/
: "${DB_CONNECTION:?set DB_CONNECTION to mysql or mariadb}"
export DB_CONNECTION

echo "== Fresh install on $DB_CONNECTION"
php artisan migrate:fresh --force --no-interaction
pending=$(php artisan migrate:status --no-interaction | grep -c Pending || true)
[ "$pending" = "0" ] || { echo "Fresh install left $pending migrations pending"; exit 1; }

BASE_REF=${BASE_REF:-}
if [ -z "$BASE_REF" ]; then echo "BASE_REF not set: upgrade check skipped"; exit 0; fi
if ! git rev-parse --verify --quiet "$BASE_REF^{commit}" >/dev/null; then echo "BASE_REF $BASE_REF not found: upgrade check skipped"; exit 0; fi

echo "== Upgrade from $BASE_REF on $DB_CONNECTION"
old=$(mktemp -d)
trap 'rm -rf "$old"' EXIT
git -C "$(git rev-parse --show-toplevel)" ls-tree --name-only "$BASE_REF" pos/database/migrations/ | while read -r f; do
  name=$(basename "$f")
  [ -f "database/migrations/$name" ] && cp "database/migrations/$name" "$old/$name"
done
count=$(ls "$old" | wc -l)
echo "$count migrations existed at $BASE_REF"
php artisan db:wipe --force --no-interaction
if [ "$count" -gt 0 ]; then php artisan migrate --force --no-interaction --realpath --path="$old"; fi
php artisan migrate --force --no-interaction
pending=$(php artisan migrate:status --no-interaction | grep -c Pending || true)
[ "$pending" = "0" ] || { echo "Upgrade left $pending migrations pending"; exit 1; }

# 3. Rollback rehearsal (ROLLBACK_CHECK=1, 17 Dec 2026): undo only the migrations added since BASE_REF,
#    check exactly those are pending again, then upgrade once more. Production rollback keeps the
#    additive tables; this only proves each new migration's down() and a second up() work.
if [ "${ROLLBACK_CHECK:-0}" = "1" ]; then
  added=$(( $(ls database/migrations/*.php | wc -l) - count ))
  echo "== Rollback rehearsal: $added migrations added since $BASE_REF"
  if [ "$added" -gt 0 ]; then
    php artisan migrate:rollback --force --no-interaction --step="$added"
    pending=$(php artisan migrate:status --no-interaction | grep -c Pending || true)
    [ "$pending" = "$added" ] || { echo "Rollback left $pending pending, expected $added"; exit 1; }
    php artisan migrate --force --no-interaction
    pending=$(php artisan migrate:status --no-interaction | grep -c Pending || true)
    [ "$pending" = "0" ] || { echo "Re-upgrade left $pending migrations pending"; exit 1; }
  fi
fi
echo "== MySQL migration checks passed on $DB_CONNECTION"
