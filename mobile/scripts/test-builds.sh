#!/usr/bin/env bash
# iPhone test builds of the seven Repair Access apps with Expo EAS. Run on your own Mac, from the repository.
#
#   bash mobile/scripts/test-builds.sh setup          # sign in to Expo yourself, create the EAS projects
#   bash mobile/scripts/test-builds.sh device         # register your iPhone (open the link it shows on the phone)
#   bash mobile/scripts/test-builds.sh sim  [app]     # simulator builds (no Apple account needed)
#   bash mobile/scripts/test-builds.sh phone [app]    # ad hoc builds for registered iPhones (Apple sign-in on the first one)
#   bash mobile/scripts/test-builds.sh android        # the 3 new Android test APKs: Trade, Sample Parts Supply, Staff staging
#
# [app] is one of: staff admin crm customer customer-northside trade trade-samplesupply (default: all seven).
#
# You type your Expo and Apple sign-ins into this terminal yourself. Nothing here stores a password, code or key;
# EAS keeps the signing certificate and profile in your Expo account. Test builds only: nothing is sent to the
# App Store or Google Play, and nothing here buys anything.
#
# Test server: the staging-locked Staff app, the Retail apps and the Trade apps are built against one HTTPS staging
# address. Give it once in RA_SERVER_URL (for example: RA_SERVER_URL=https://<staging host> bash ... setup); it is saved
# as an EAS environment variable in each project and is never written into the repository. The standalone Trade app
# also needs RA_TRADE_SUPPLIER_ID, the staging shop ID of the synthetic Sample Parts Supply supplier.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
EAS="npx --yes eas-cli@latest"
MODE="${1:-}"
ONLY="${2:-}"

# name|folder|APP_VARIANT|profile suffix|needs server address
APPS=(
  "staff|staff|staging|staging|yes"
  "admin|admin||main|no"
  "crm|crm-staff||main|no"
  "customer|customer|market|market|yes"
  "customer-northside|customer|northside|northside|yes"
  "trade|trade|trade|trade|yes"
  "trade-samplesupply|trade|samplesupply|samplesupply|yes"
)

each() {
  for row in "${APPS[@]}"; do
    IFS='|' read -r name dir variant suffix server <<<"$row"
    if [[ -n "$ONLY" && "$ONLY" != "$name" ]]; then continue; fi
    "$@" "$name" "$dir" "$variant" "$suffix" "$server"
  done
}

need_origin() {
  if [[ ! "${RA_SERVER_URL:-}" =~ ^https://[A-Za-z0-9.-]+(:[0-9]+)?$ ]]; then
    echo "Set RA_SERVER_URL to the HTTPS staging address (no path), for example RA_SERVER_URL=https://<staging host>" >&2
    exit 1
  fi
  if [[ ! "${RA_TRADE_SUPPLIER_ID:-}" =~ ^[0-9]+$ ]]; then
    echo "Set RA_TRADE_SUPPLIER_ID to the staging shop ID of the synthetic Sample Parts Supply supplier" >&2
    exit 1
  fi
}

init_one() {
  local name=$1 dir=$2 variant=$3 suffix=$4 server=$5
  echo "== $name: EAS project"
  cd "$ROOT/$dir"
  [[ -d node_modules ]] || npm ci
  if [[ -f app.config.js ]]; then
    # Multi-variant folders: eas init writes the ID to app.json for the current variant; keep it per variant instead.
    APP_VARIANT="$variant" $EAS init --non-interactive --force
    node -e '
      const fs = require("fs"); const v = process.argv[1];
      const a = JSON.parse(fs.readFileSync("app.json", "utf8")).expo || {};
      const id = a.extra && a.extra.eas && a.extra.eas.projectId;
      if (!id) { console.error("No project ID was written for " + v); process.exit(1); }
      let m = {}; try { m = JSON.parse(fs.readFileSync("eas-projects.json", "utf8")); } catch (e) {}
      m[v] = { projectId: id, ...(a.owner ? { owner: a.owner } : {}) };
      fs.writeFileSync("eas-projects.json", JSON.stringify(m, null, 2) + "\n");
      fs.writeFileSync("app.json", JSON.stringify({ expo: {} }, null, 2) + "\n");
    ' "$variant"
  else
    $EAS init --non-interactive --force
  fi
  if [[ "$server" == yes ]]; then
    APP_VARIANT="$variant" $EAS env:create --environment preview --name RA_SERVER_URL --value "$RA_SERVER_URL" \
      --visibility plaintext --non-interactive --force
  fi
  if [[ "$variant" == samplesupply ]]; then
    APP_VARIANT="$variant" $EAS env:create --environment preview --name RA_TRADE_SUPPLIER_ID --value "$RA_TRADE_SUPPLIER_ID" \
      --visibility plaintext --non-interactive --force
  fi
}

build_one() {
  local kind=$1 platform=$2; shift 2
  local name=$1 dir=$2 variant=$3 suffix=$4
  echo "== $name: $platform $kind build"
  cd "$ROOT/$dir"
  [[ -d node_modules ]] || npm ci
  # The first phone build asks for your Apple sign-in here, in this terminal, to make the ad hoc certificate/profile.
  # Android: EAS makes and keeps a test signing key in your Expo account on the first build.
  APP_VARIANT="$variant" $EAS build --platform "$platform" --profile "$kind-$suffix" --wait
}

case "$MODE" in
  setup)
    need_origin
    $EAS whoami >/dev/null 2>&1 || $EAS login
    each init_one
    echo "Done. Commit the eas-projects.json files and the app.json project IDs if you want others to reuse these projects."
    ;;
  device)
    cd "$ROOT/trade" && $EAS device:create
    ;;
  sim)   each build_one sim ios ;;
  phone) each build_one test ios ;;
  android)
    for ONLY in trade trade-samplesupply staff; do each build_one test android; done ;;
  *) sed -n '2,13p' "$0"; exit 1 ;;
esac
