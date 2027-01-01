#!/bin/bash
# Read-only, exact deployed-base preflight. Inputs come from the existing trusted local dispatcher.
set -u
base=bd0739a3b17bf83be9dbf97fd4ea316bb89c0742
fail() { printf 'TESTWEB_PREFLIGHT=failed code=%s\n' "$1"; exit 1; }
[ "$#" -eq 4 ] || fail argument
ROOT=$1 L=$2 PHP=$3 CTL=$4
[ -f "$CTL/testwebpreflight-expected-head" ] && [ ! -L "$CTL/testwebpreflight-expected-head" ] || fail expectation
expected=$(cat "$CTL/testwebpreflight-expected-head" 2>/dev/null) || fail expectation
[[ "$expected" =~ ^[a-f0-9]{40}$ ]] || fail expectation
head=$(git -C "$ROOT" rev-parse HEAD 2>/dev/null) || fail repo
[ "$head" = "$expected" ] || fail revision
dirty=$(git -C "$ROOT" status --porcelain --untracked-files=all 2>/dev/null) || fail repo
[ -z "$dirty" ] || fail dirty-repo
git -C "$ROOT" cat-file -e "$base^{commit}" 2>/dev/null || fail base
# Validate the marker, not its raw contents. Marker may only prove recorded revision, not whole-tree integrity.
marker=$L/storage/app/ra-release.json
[ -f "$marker" ] && [ ! -L "$marker" ] || fail marker
"$PHP" -d display_errors=0 -d log_errors=0 -r '
try {$m=json_decode(file_get_contents($argv[1]),true,8,JSON_THROW_ON_ERROR);
exit(is_array($m)&&($m["rev"]??null)===$argv[2]&&is_string($m["released_at"]??null)&&preg_match("/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}Z$/D",$m["released_at"])===1?0:1);
} catch(Throwable){exit(1);}' "$marker" "$base" >/dev/null 2>&1 || fail marker
markerDigest=$(sha256sum "$marker") || fail marker
# Verify only source used by the observation, including the stateless profile parsers.
for file in config/ra_postcode.php config/ra_quick_models.php config/ra_booking_retry.php app/Services/RaQuickModels.php app/Services/RaLocalPostcodeLookup.php app/Services/RaCollectionRollout.php; do
  [ -f "$L/$file" ] && [ ! -L "$L/$file" ] || fail source
  blob=$(git -C "$ROOT" rev-parse "$base:pos/$file" 2>/dev/null) || fail source
  actual=$(git -C "$ROOT" hash-object --no-filters "$L/$file" 2>/dev/null) || fail source
  [ "$blob" = "$actual" ] || fail source
done
# The PHP helper emits only a single redacted JSON object; it never boots service providers.
"$PHP" "$ROOT/deploy/cpanel/testweb-preflight.php" "$L"
rc=$?
[ "$rc" -eq 0 ] || fail resolution
[ "$markerDigest" = "$(sha256sum "$marker")" ] || fail marker-changed
[ "$(git -C "$ROOT" rev-parse HEAD 2>/dev/null)" = "$head" ] || fail revision-changed
printf 'TESTWEB_PREFLIGHT=ok repo=%s deployed=%s\n' "$head" "$base"
