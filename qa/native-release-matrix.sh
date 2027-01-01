#!/bin/bash
# Run on an isolated Docker test worker only. Supply clean Composer vendor
# built without plugins/scripts from the pinned lock, and two reviewed commits.
set -euo pipefail
cd "$(dirname "$0")/.."
old=$(git rev-parse --verify "$1^{commit}")
rev=$(git rev-parse --verify "$2^{commit}")
tree=$(git rev-parse "$rev^{tree}")
vendor=$(realpath "$3")
[ -f "$vendor/autoload.php" ]
git diff --exit-code "$old" "$rev" -- pos/composer.json pos/composer.lock >&2
migration=$(git diff --name-only --diff-filter=A "$old" "$rev" -- pos/database/migrations)
[[ "$migration" =~ ^pos/database/migrations/([a-z0-9_]+)\.php$ ]]
name=${BASH_REMATCH[1]}
dir=$(mktemp -d)
id=ra-synthetic-${dir##*.}
cid=''
volume=''
cleanup() {
  if [ -n "$cid" ]; then docker container rm -fv "$cid" >/dev/null; cid=''; fi
  if [ -n "$volume" ]; then docker volume rm "$volume" >/dev/null; volume=''; fi
}
trap 'cleanup; rm -rf -- "$dir"' EXIT
for version in "$old" "$rev"; do
  mkdir "$dir/$version"
  git archive "$version" pos/{app,artisan,bootstrap,composer.json,composer.lock,config,database/data,database/migrations,ra-runtime-deps,resources,routes} |
    tar -x --strip-components=1 -C "$dir/$version"
done
git show "$rev:deploy/cpanel/release-schema.php" > "$dir/schema.php"
git show "$rev:deploy/cpanel/smoke.php" > "$dir/smoke.php"
cat > "$dir/test" <<'INNER'
set -euo pipefail
export APP_ENV=testing APP_URL=http://fixture.invalid DB_CONNECTION=mysql DB_SOCKET=/sql/test.sock DB_USERNAME=root
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=null MAIL_MAILER=array LOG_CHANNEL=stderr
APP_KEY=$(php -r 'echo "base64:".base64_encode(random_bytes(32));')
export APP_KEY
for version in "$1" "$2"; do
  mkdir "$version"
  cp -r "/src/$version/." "$version/"
  cp -r /deps "$version/vendor"
  mkdir -p "$version"/storage/{app,framework/{cache,sessions,views},logs}
done
create() {
  export DB_DATABASE="ra_synthetic_${1}_${RANDOM}"
  php -r '$p=new PDO("mysql:unix_socket=/sql/test.sock","root",""); $p->exec("CREATE DATABASE ".getenv("DB_DATABASE"));'
}
smoke() {
  php artisan route:list --path=login --json >/tmp/routes
  grep -q login /tmp/routes
  php /src/smoke.php "$PWD" 'fixture.invalid|/up' | grep '^200 '
}
schema() {
  result=$(php /src/schema.php "$PWD" "$candidate" "$migration" "$@")
  [ "$result" = SCHEMA_OK ]
}
candidate=$PWD/$2
baseline=$PWD/$1
migration=$3
cd "$candidate"
create fresh
php artisan migrate --force --no-ansi
schema after /tmp/fresh.json
smoke
cd "$baseline"
create upgrade
php artisan migrate --force --no-ansi
smoke
schema before
cd "$candidate"
php artisan migrate --force --no-ansi --path="database/migrations/$migration.php"
schema after /tmp/upgrade.json
cmp /tmp/fresh.json /tmp/upgrade.json
smoke
cd "$baseline"
schema after
smoke
INNER
for engine in mysql:8.0 mariadb:10.11; do
  volume=$(docker volume create)
  cid=$(docker run --pull=never --network none -d --name "$id" --tmpfs /var/lib/mysql:rw,size=1g \
    -v "$volume:/var/run/mysqld" -e MYSQL_ALLOW_EMPTY_PASSWORD=yes "$engine" --skip-networking --socket=/var/run/mysqld/test.sock)
  client=mysql
  if [[ "$engine" == mariadb:* ]]; then client=mariadb; fi
  for attempt in {1..90}; do
    if docker exec "$cid" "$client" -uroot --socket=/var/run/mysqld/test.sock -e 'SELECT VERSION()' >&2 2>/dev/null &&
       docker exec "$cid" sh -c 'test "$(cat /proc/1/comm)" = mysqld || test "$(cat /proc/1/comm)" = mariadbd'; then break; fi
    sleep 1
  done
  docker run --pull=never --rm --network none -v "$volume:/sql:ro" -v "$dir:/src:ro" -v "$vendor:/deps:ro" \
    --tmpfs /fixture:rw,size=900m -w /fixture ra-php-fixture bash /src/test "$old" "$rev" "$name" >&2
  cleanup
done
printf '%s %s %s %s\n' "$old" "$rev" "$tree" "$name"
