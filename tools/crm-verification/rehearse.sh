#!/usr/bin/env bash
# Only run against the throwaway CI schema produced by mysql-migrations.sh.
set -Eeuo pipefail
cd "$(dirname "$0")/../../pos"
export DB_URL='' DB_SOCKET=''
php tools/ci/mysql-readback.php guard
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/base"
git ls-tree -r --name-only bd0739a3b17bf83be9dbf97fd4ea316bb89c0742 -- database/migrations > "$tmp/list"
while read -r f; do cp "$f" "$tmp/base/"; done < "$tmp/list"
verify() {
  php tools/ci/mysql-readback.php "$1" "$tmp/$2.json"
  python3 - "$tmp/$2.json" "$2" <<'PY'
import json,sys
rows=json.load(open(sys.argv[1]))
now=sys.argv[2]!='base'
tables={}
for r in rows:
    tables.setdefault(r['t'],{})[r['c']]=r['nullable']
def check(ok,what):
    if not ok: raise SystemExit('Unexpected schema: '+what)
check(len(tables)==(718 if now else 715),'tables')
check(len(rows)==(7946 if now else 7912),'columns')
for t,cols in {
    'ra_sales_intake_outbox':'id source_id kind payload next_attempt_at sent_at attempts last_result created_at updated_at',
    'ra_crm_super_admin_handoffs':'id nonce token_hash binding crm_owner_id pos_owner_id destination target_path expires_at consumed_at created_at updated_at',
    'ra_ads_agency_requests':'id ra_shop_id customer_id requested_by status decided_by decided_at created_at updated_at'
}.items():
    check(set(tables[t])==set(cols.split()) if now else t not in tables,t)
for t,col in [('ra_connector_links','resource'),('ra_connector_links','scope'),('ra_marketing_connections','ads_auth_context')]:
    check(tables[t].get(col)==('YES' if now else None),t+'.'+col)
PY
}
verify database/migrations initial
# Negative control. Incorrect migration registry expectations must never pass.
if php tools/ci/mysql-readback.php "$tmp/base" "$tmp/invalid" > "$tmp/negative" 2>&1; then
  echo 'Unexpected success for wrong migration set' >&2
  exit 1
fi
grep 'Migration mismatch' "$tmp/negative"
for f in 093500_create_crm_super_admin_handoffs 093000_verified_google_ads_shop_links 090800_bind_chatgpt_connector_resource 090000_create_ra_sales_intake_outbox; do
  php artisan migrate:rollback --force --no-interaction --step=1 --path="database/migrations/2027_01_01_$f.php"
done
verify "$tmp/base" base
# Replay in the release owner's sequence, independent of timestamp order.
for f in 090000_create_ra_sales_intake_outbox 093500_create_crm_super_admin_handoffs 093000_verified_google_ads_shop_links 090800_bind_chatgpt_connector_resource; do
  php artisan migrate --force --no-interaction --path="database/migrations/2027_01_01_$f.php"
done
verify database/migrations restored
cmp "$tmp/initial.json" "$tmp/restored.json"
echo "PASS $DB_CONNECTION rollback and ordered replay"
