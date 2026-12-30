#!/bin/bash
# Exercise the real switch cases with a disposable .env and stubbed Artisan and smoke.
set -eu
src="$(dirname "$0")/../deploy/cpanel/ra-release.sh"
H=$(mktemp -d)
trap 'rm -rf "$H"' EXIT
export H L="$H/app" CTL="$H/control" PHP="$H/php"
mkdir "$L" "$CTL" "$H/backups"
{
  sed -n '/^declare -A SWITCH_ALLOW=/,/^)\|^  .*\x27)$/p' "$src"
  grep -E '^(envget|setenv)\(\)' "$src"
  cat <<'STUB'
caches() { :; }
recache() { :; }
smoke() { [ "$FAIL_SMOKE" != yes ]; }
case "$1" in
STUB
  sed -n '/^switches)$/,/^sptcopy)$/ { /^sptcopy)$/!p; }' "$src"
  echo esac
} > "$H/run"
cat > "$PHP" <<'STUB'
#!/bin/bash
[[ "$1 $2" == "artisan ra:exchange-release-check" ]] || exit 1
if [[ "$5" == applied ]]; then
  [[ "$STALE" != yes ]] && grep -qx "$3=$4" .env
else
  [[ "$5" == acct_fixture3 ]]
fi
STUB
chmod +x "$PHP"
export FAIL_SMOKE=no STALE=no TS=100
apply() {
  TS=$((TS+1))
  printf '%s\n' "$1" > "$CTL/switches"
  bash "$H/run" switches
}
reject() {
  cp "$L/.env" "$H/before"
  if apply "$1"; then echo 'unexpected acceptance'; exit 1; fi
  cmp "$L/.env" "$H/before"
}
pin=RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT
poll=RA_PHONELABS_EXCHANGE_RECONCILE
intake=RA_PHONELABS_EXCHANGE_ENABLED
shops=RA_BUY_SELL_SHOPS
echo RA_PHONE_TRADE_SHOPS=24 > "$L/.env"
reject "$poll=true"
reject "$pin=acct_bad-id"
reject "$pin=acct_fixture3"$'\n'"$poll=true"
apply "$pin=acct_other"
reject "$poll=true"
apply "$pin=acct_fixture3"
reject "$poll=t rue"
reject "$poll=true"$'\n'"$intake=true"
reject "$intake=1"
reject "$poll=true"$'\n'"RA_PHONELABS_QUICK_MODELS=true"
reject "RA_QUICK_MODELS_FULL_NAME=true"$'\n'"$intake=false"
# Every other shop: named by number, never "all", never mixed with a Phone Labs exchange switch.
for bad in all true '' '19,' '019' '19;id' '19,20|3'; do reject "$shops=$bad"; done
reject "$shops=19"$'\n'"$intake=true"
for good in 19 19,20 0; do apply "$shops=$good"; grep -qx "$shops=$good" "$L/.env"; done
postcode=RA_POSTCODE_LOCAL_SHOPS
reject "$postcode=3"$'\n'"$intake=true"
reject "$poll=true"$'\n'"$postcode=3,19"
reject "$postcode=3, 19"
reject "$postcode=3,19"$'\n\n'
apply "$postcode=3,19"
apply "RA_PHONELABS_QUICK_MODELS=true"
reject "RA_PHONE_TRADE_SHOPS=3"
apply "$poll=true"
FAIL_SMOKE=yes reject "$intake=true"
STALE=yes reject "$intake=true"
apply "$intake=true"
grep -qx "$intake=true" "$L/.env"
bash "$H/run" switchesundo
! grep -q "^$intake=" "$L/.env" || exit 1
grep -qx "$poll=true" "$L/.env"
apply "$intake=true"
apply "$intake=false"
apply "$poll=false"
grep -qx "$intake=false" "$L/.env"
grep -qx "$poll=false" "$L/.env"
grep -qx 'RA_PHONELABS_QUICK_MODELS=true' "$L/.env"
grep -qx "$postcode=3,19" "$L/.env"
grep -qx "$pin=acct_fixture3" "$L/.env"
echo 'Exchange release switch tests passed'
