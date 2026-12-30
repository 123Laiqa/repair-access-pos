#!/usr/bin/env bash
# Isolate the real switches case, .env helpers and PHP parser. No live app or network.
set -eu
repo=$(cd "$(dirname "$0")/.." && pwd)
src="$repo/deploy/cpanel/ra-release.sh"
H=$(mktemp -d)
trap 'rm -rf "$H"' EXIT
export H L="$H/app" CTL="$H/control" TS=100 PHP="${PHP:-php}" FAIL_SMOKE=no
mkdir -p "$L/app/Services" "$CTL" "$H/backups"
cp "$repo"/pos/app/Services/{RaCollectionRollout,RaQuickModels}.php "$L/app/Services/"
{
  echo 'set -u'
  sed -n '/^declare -A SWITCH_ALLOW=/,/^  .*\x27)$/p' "$src"
  grep -E '^(envget|setenv)\(\)' "$src"
  echo 'caches(){ :; }
recache(){ :; }
smoke(){ [ "$FAIL_SMOKE" = no ]; }
SMOKE_PAGES=(fixture)
case switches in'
  sed -n '/^switches)$/,/^  ;;$/p' "$src"
  echo esac
} > "$H/run"
bash -n "$src"
bash -n "$H/run"
pilot=RA_PHONELABS_QUICK_MODELS
full=RA_QUICK_MODELS_FULL_NAME
targets=RA_QUICK_MODELS_TARGETS
everywhere=RA_QUICK_MODELS_ALL
pin=RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT
one=testweb.phonelabs.co.uk=3:4
all=$("$PHP" -r '
 require $argv[1]."/app/Services/RaQuickModels.php";
 foreach (\App\Services\RaQuickModels::VERIFIED as $host=>[$shop,$branch]) $rows[]="$host=$shop:$branch";
 echo implode(",",$rows);
' -- "$L")
[ "$(printf '%s' "$all" | tr -cd ',' | wc -c)" -eq 13 ]
run_case() {
  TS=$((TS+1))
  printf '%b' "$1" > "$CTL/switches"
  bash "$H/run" > "$H/log" 2>&1
}
accept() {
  run_case "$1" || { cat "$H/log"; exit 1; }
  grep -qx 'SWITCH=ok' "$H/log"
}
rejected=0
reject() {
  cp "$L/.env" "$H/before"
  if run_case "$1"; then echo "Unexpected acceptance: $1"; exit 1; fi
  cmp "$L/.env" "$H/before"
  grep -q '^FAIL:' "$H/log"
  [ ! -e "$H/backups/env-$TS" ]
  rejected=$((rejected+1))
}
printf 'EXISTING=untouched' > "$L/.env"
check_config() {
  "$PHP" -r '
    require $argv[1]."/pos/vendor/autoload.php";
    Dotenv\Dotenv::createMutable($argv[2])->load();
    $cfg=require $argv[1]."/pos/config/ra_quick_models.php";
    $on=$argv[3]==="true";
    if ($cfg["phonelabs"]!==$on || $cfg["full_name"]!==$on || $cfg["targets"]!==$argv[4]) exit(1);
  ' -- "$repo" "$L" "$1" "$2"
}
check_config false ''
for end in '' '\n'; do
  accept "$pilot=true\n$full=true\n$targets=$all$end"
  printf 'EXISTING=untouched\n%s=true\n%s=true\n%s=%s\n' "$pilot" "$full" "$targets" "$all" | cmp "$L/.env" -
  check_config true "$all"
  accept "$targets=$one$end"
  grep -Fxq "$targets=$one" "$L/.env"
  accept "$pilot=false\n$targets=\n$full=false$end"
  check_config false ''
  grep -Fxq "$targets=" "$L/.env"
  accept "$targets=off\n$pilot=off\n$full=off$end"
  check_config false off
  grep -Fxq "$targets=off" "$L/.env"
done
for bad in "$one,$one" "$one," ",$one" "$one,,$one" "$one=" "$one " " $one" "$one\r\n" "$one\n\n" "$one\0" \
  "testweb.phonelabs.co.uk=03:4" "testweb.phonelabs.co.uk=3:04" "testweb.phonelabs.co.uk=19:4" \
  "testweb.phonelabs.co.uk=3:23" "testweb.phonelabsburnley.co.uk=3:4" "phonelabs.co.uk=3:4" \
  "testweb.other.example=3:4" "testweb.5gconnect.co.uk=19:25" "testweb.5gconnect.co.uk=19:0" \
  "testweb.5gconnect.co.uk=19" "testweb.5gconnect.co.uk:443=19:23" "testweb.5gconnect.co.uk=19:23|off" \
  "all" "*" "$one,testweb.unknown.invalid=1:2" "testweb.PhoneLabs.co.uk=3:4"; do
  reject "$targets=$bad"
done
for bad in "$everywhere=1" "$everywhere=" "$everywhere=true\nRA_TRADE_SITE=true" "$pilot" "$full=1" "$full=" "$pilot=t rue" "$pilot=true=" "$pilot=true\n$pilot=false" \
  "$targets=\n$targets=$one" "$pilot=true\n\n$full=true" "$pilot=true\nRA_TRADE_SITE=true" \
  "RA_TRADE_SITE=true\n$targets=$one" "$pin=acct_fixture\n$full=true" "$targets=$one\n$pin=off" \
  "$full=true\nRA_PHONELABS_EXCHANGE_ENABLED=true" "$pin=acct_bad-id" "$pin=acct_fixture\n\n"; do
  reject "$bad"
done
accept "$everywhere=true\n"
grep -Fxq "$everywhere=true" "$L/.env"
accept "$everywhere=false"
grep -Fxq "$everywhere=false" "$L/.env"
review=RA_PHONELABS_SELL_KEY_REVIEW
accept "$review=true\n"
grep -Fxq "$review=true" "$L/.env"
accept "$review=false"
grep -Fxq "$review=false" "$L/.env"
for bad in "RA_PHONELABS_SELL_KEY_APPLY=true" "$review=true\nRA_TRADE_SITE=true" "$review=true\n$review=false" \
  "$review=true\n$pilot=true" "$review=t rue" "$review=true\n\n" "$review=true\0" "$review=1"; do
  reject "$bad"
done
extra=RA_TESTWEB_EXTRA_SITES
accept "$extra=testweb.a.example=190:290,testweb.b.example=190:291"
for end in '' '\n'; do
  accept "$extra=testweb.sample-shop.example=190:290,testweb.second.example=191:291$end"
  grep -Fxq "$extra=testweb.sample-shop.example=190:290,testweb.second.example=191:291" "$L/.env"
  accept "$extra=off$end"
  grep -Fxq "$extra=off" "$L/.env"
  accept "$extra=$end"
  grep -Fxq "$extra=" "$L/.env"
done
for bad in "$one" "testweb.sample.example=3:4" "testweb.sample.example=190" "sample.example=190:290" "testweb.sample.example=190:290," \
  "testweb.sample.example=190:290 " "testweb.sample.example=190:290\0" "testweb.sample.example=190:290\n$full=true" \
  "testweb.a.example=190:290,testweb.b.example=190:290" "all"; do
  reject "$extra=$bad"
done
reject "RA_TRADE_SITE=true\n$extra=off"
accept 'RA_TRADE_SITE=true'
accept "$pin=acct_fixture"
accept "$pin=off\n"
cp "$L/.env" "$H/before"
export FAIL_SMOKE=yes
if run_case "$full=true\n$targets=$all"; then exit 1; fi
grep -q '^ROLLED_BACK:' "$H/log"
cmp "$L/.env" "$H/before"
echo "PASS all 14 targets, both newline forms, rollback, legacy and pin controls, $rejected rejections"
