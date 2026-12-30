#!/usr/bin/env bash
# Usage: build.sh <new folder>. Makes the stand-in CRM, installs crm/contacts on it and creates the tables (SQLite). Sample data only.
set -e
D=$1; H=$(cd "$(dirname "$0")" && pwd); [ -n "$D" ] && [ ! -e "$D/app/Models/PosInstallation.php" ] || { echo "Give a new folder"; exit 1; }
[ -f "$D/artisan" ] || composer create-project laravel/laravel:^12 "$D" --no-interaction --no-progress -q
rm -f "$D"/database/migrations/*; cp -R "$H/stubs/." "$D/"
touch "$D/database/database.sqlite"
sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=sqlite/; s/^SESSION_DRIVER=.*/SESSION_DRIVER=array/; s/^CACHE_STORE=.*/CACHE_STORE=array/; s/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=sync/' "$D/.env"
php "$H/../install.php" "$D"
(cd "$D" && php artisan migrate:fresh --force -q) && echo "STANDIN=ok"
