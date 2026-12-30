#!/usr/bin/env bash
# Exercise the real release-switch action in a temp fake environment, with no network.
set -eu
repo=$(cd "$(dirname "$0")/.." && pwd)
src="$repo/deploy/cpanel/ra-release.sh"
H=$(mktemp -d)
trap 'rm -rf "$H"' EXIT
export H L="$H/app" CTL="$H/control" TS=100 PHP="${PHP:-php}" FAIL_SMOKE=no
mkdir -p "$L" "$CTL" "$H/backups"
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
key=RA_WORKING_TESTWEB_CHECKOUT
printf 'EXISTING=untouched\nRA_MOBILE_BOOTH_TESTWEB=true\n' > "$L/.env"
run_case() {
 TS=$((TS+1))
 printf '%b' "$1" > "$CTL/switches"
 bash "$H/run" > "$H/log" 2>&1
}
accept() {
 run_case "$1" || { cat "$H/log"; exit 1; }
 grep -qx 'SWITCH=ok' "$H/log"
}
for ending in '' '\n'; do
 accept "$key=true$ending"
 printf 'EXISTING=untouched\nRA_MOBILE_BOOTH_TESTWEB=true\n%s=true\n' "$key" | cmp "$L/.env" -
 accept "$key=false$ending"
 printf 'EXISTING=untouched\nRA_MOBILE_BOOTH_TESTWEB=true\n%s=false\n' "$key" | cmp "$L/.env" -
done
reject() {
 cp "$L/.env" "$H/before"
 if run_case "$1"; then echo "Unexpected acceptance"; exit 1; fi
 cmp "$L/.env" "$H/before"
 grep -q '^FAIL:' "$H/log"
 [ ! -e "$H/backups/env-$TS" ]
}
for bad in "$key=1" "$key=all" "$key=t rue" "$key=true\0" "$key=true\n\n" "$key=true\r\n" \
 "$key=true\n$key=false" "$key=true\nRA_MOBILE_BOOTH_TESTWEB=false" "RA_TRADE_SITE=true\n$key=true" \
 "$key=true\nRA_PHONELABS_LIVE_ELEMENTS_ACCOUNT=acct_example"; do reject "$bad"; done
cp "$L/.env" "$H/before"
export FAIL_SMOKE=yes
if run_case "$key=true"; then exit 1; fi
grep -q '^ROLLED_BACK:' "$H/log"
cmp "$L/.env" "$H/before"
echo 'PASS exact isolated working testweb activation switch, unrelated settings preserved, malformed/mixed input rejected, rollback restored'
