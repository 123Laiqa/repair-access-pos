#!/bin/bash
# Synthetic fixtures only. Supply a local PHP binary and Laravel Composer autoloader.
set -eu
PHP=$1 VENDOR=$2
HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)
D=$(mktemp -d)
trap 'rm -rf "$D"' EXIT
mkdir -p "$D/vendor" "$D/bootstrap/cache" "$D/config"
# Explicitly load exact pure source classes; the fixture contains no live data or keys.
printf '<?php require %s;\n' "$("$PHP" -r 'echo var_export($argv[1],true);' "$VENDOR")" > "$D/vendor/autoload.php"
for name in RaQuickModels RaLocalPostcodeLookup RaCollectionRollout; do
  printf 'require %s;\n' "$("$PHP" -r 'echo var_export($argv[1],true);' "$ROOT/pos/app/Services/$name.php")" >> "$D/vendor/autoload.php"
done
cp "$ROOT"/pos/config/{ra_postcode,ra_quick_models,ra_booking_retry}.php "$D/config/"
printf 'RA_POSTCODE_LOCAL_ENABLED=true\nRA_POSTCODE_LOCAL_SHOPS=3,19\nRA_WORKING_TESTWEB_CHECKOUT=true\nRA_TESTWEB_EXTRA_SITES=testweb.phonefixripon.co.uk=50:56\nRA_BOOKING_RETRY_SHOPS=all\nSECRET_FIXTURE_DO_NOT_PRINT=do-not-print-me\n' > "$D/.env"
observe() { env -i PATH="$PATH" "$PHP" "$HERE/testweb-preflight.php" "$D"; }
check() { local result; result=$(observe); [[ "$result" == *"$1"* && "$result" != *do-not-print-me* ]]; }
check '"cache":"absent"'
# Generate only fake cached config with the same framework dotenv semantics.
env -i PATH="$PATH" "$PHP" -r '
require $argv[1]."/vendor/autoload.php";
$a=new Illuminate\Foundation\Application($argv[1]);
Dotenv\Dotenv::create(Illuminate\Support\Env::getRepository(),$a->environmentPath(),$a->environmentFile())->load();
$c=[];foreach(["ra_postcode","ra_quick_models","ra_booking_retry"] as $n)$c[$n]=require $argv[1]."/config/$n.php";
file_put_contents($argv[1]."/bootstrap/cache/config.php","<?php return ".var_export($c,true).";");' "$D"
check '"cache":"targeted-values-match"'
printf 'RA_BOOKING_RETRY_SHOPS=0\n' >> "$D/.env"
set +e
result=$(observe); rc=$?
set -e
[[ "$rc" -eq 1 && "$result" == '{"status":"failed","code":"stale-cache"}' ]]
rm "$D/bootstrap/cache/config.php"
printf 'RA_TESTWEB_EXTRA_SITES=testweb.example.org=51:61\n' >> "$D/.env"
set +e
result=$(observe); rc=$?
set -e
[[ "$rc" -eq 2 && "$result" == *blocked-unlisted-profile* && "$result" != *example.org* ]]
printf 'RA_TESTWEB_EXTRA_SITES=invalid\n' >> "$D/.env"
set +e
result=$(observe); rc=$?
set -e
[[ "$rc" -eq 1 && "$result" == '{"status":"failed","code":"extra-profile"}' ]]
# Missing marker/head/repo guard errors (no actual DB or server).
mkdir "$D/ctl"
set +e
result=$(bash "$HERE/testweb-preflight.sh" "$D" "$D" "$PHP" "$D/ctl"); rc=$?
set -e
[[ "$rc" -eq 1 && "$result" == *expectation* ]]
printf '%040d\n' 1 > "$D/ctl/testwebpreflight-expected-head"
set +e
result=$(bash "$HERE/testweb-preflight.sh" "$D" "$D" "$PHP" "$D/ctl"); rc=$?
set -e
[[ "$rc" -eq 1 && "$result" == *repo* ]]
echo '7 synthetic bootstrap/cache/command-error checks passed'
