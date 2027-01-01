#!/usr/bin/env bash
# Destructive CI only. Both passes require the disposable loopback ra_ci database.
set -Eeuo pipefail
trap 'echo "FAIL migration verification at line $LINENO ($stage)" >&2' ERR
stage=preflight
cd "$(dirname "$0")/../.."
: "${BASE_REF:?set BASE_REF to a fetched base commit}"
[[ ${DB_CONNECTION:-} =~ ^(mysql|mariadb)$ && ${DB_DATABASE:-} == ra_ci && ${DB_HOST:-} == 127.0.0.1 ]]
export DB_URL='' DB_SOCKET=''
base=$(git rev-parse --verify --end-of-options "$BASE_REF^{commit}")
root=$(git rev-parse --show-toplevel)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/base"
git -C "$root" ls-tree -r --name-only "$base" -- pos/database/migrations > "$tmp/list"
while IFS= read -r path; do
  case "$path" in
    pos/database/migrations/*.php)
      name=${path##*/}
      [[ "$path" == "pos/database/migrations/$name" && -f "database/migrations/$name" ]] ||
        { echo "Missing or unsupported base migration $path" >&2; exit 1; }
      cp "database/migrations/$name" "$tmp/base/$name"
      ;;
  esac
done < "$tmp/list"
compgen -G "$tmp/base/*.php" >/dev/null
php tools/ci/mysql-readback.php guard
check() {
  php artisan migrate:status --no-interaction --no-ansi > "$tmp/status"
  [[ -s "$tmp/status" ]]
  if grep -q Pending "$tmp/status"; then cat "$tmp/status" >&2; return 1; fi
  php tools/ci/mysql-readback.php database/migrations "$tmp/$stage"
}
stage=fresh
php artisan migrate:fresh --force --no-interaction
check
stage=baseline
echo "== Upgrade from $base on $DB_CONNECTION"
php artisan db:wipe --force --no-interaction
php artisan migrate --force --no-interaction --realpath --path="$tmp/base"
php tools/ci/mysql-readback.php "$tmp/base" "$tmp/baseline"
stage=upgrade
php artisan migrate --force --no-interaction
check
diff -u "$tmp/fresh" "$tmp/upgrade"
echo "== MySQL migration checks passed on $DB_CONNECTION"
