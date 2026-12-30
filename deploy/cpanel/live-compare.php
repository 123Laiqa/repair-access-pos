<?php
// Read-only: is the live app the same as this copy of the code, and what each shop's price page and website payments are set to.
// Counts, on/off switches and addresses only: no keys, no customers, no amounts. Usage: php live-compare.php /path/to/app /path/to/release-repo
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage\n");
[$L, $R] = [$argv[1], $argv[2]];
$git = fn (string $a) => trim((string) shell_exec('git -C '.escapeshellarg($R).' '.$a.' 2>&1'));
echo 'release copy '.$git('log -1 --format="%h %cI | parents %p | %s"')."\n".$git('log --oneline -14 --format="  %h %cI %an %s"')."\n";
$same = 0; $bad = [];
foreach (explode("\n", $git('ls-tree -r HEAD pos/')) as $l) {
    if (!preg_match('~^\d+ blob ([0-9a-f]{40})\tpos/(.+)$~', $l, $m) || preg_match('~^(tests|storage|public)/|(^|/)\.|^database/database~', $m[2])) continue;
    $f = "$L/$m[2]";
    if (!is_file($f)) { $bad[] = "missing $m[2]"; continue; }
    $c = file_get_contents($f);
    sha1('blob '.strlen($c)."\0".$c) === $m[1] ? $same++ : $bad[] = "different $m[2] ".date('d M H:i', filemtime($f));
}
echo "files the same as the release copy: $same, not: ".count($bad)."\n  ".implode("\n  ", array_slice($bad, 0, 30))."\n";

require $L.'/vendor/autoload.php';
$app = require $L.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$b = fn ($v) => $v ? 'on' : 'off';
$pc = config('ra_postcode');
echo 'postcode shops '.$pc['local_shops'].' | collection windows '.$b($pc['collection_windows_enabled']).' payment '.$b($pc['collection_payment_enabled']).' rollout pairs ['.$pc['collection_rollout_pairs'].'] repair website payment '.$b($pc['repair_website_payment_enabled'])
    .' live card form pinned '.($pc['phonelabs_live_elements_account'] !== '' ? 'yes' : 'no').' | exchange '.$b(config('ra_exchange.enabled')).' reconcile '.$b(config('ra_exchange.reconcile')).' other shops ['.config('ra_exchange.shops').']'.' | quick models '.$b(config('ra_quick_models.phonelabs'))
    .' full name '.$b(config('ra_quick_models.full_name')).' targets '.config('ra_quick_models.targets')."\n";
echo 'stripe mode '.config('ra_stripe.mode').' website checkout '.$b(config('ra_stripe.website_checkout')).' | price page shops '.config('ra_price_page.shops').' | handover table '.$b(Schema::hasTable('ra_customer_handovers'))."\n";

echo "== price page\n";
foreach (DB::table('ra_master_catalogue')->where('kind', 'type')->get(['id', 'name', 'published']) as $t) echo "  super admin type $t->name ".($t->published ? 'published' : 'hidden')."\n";
foreach (DB::table('ra_shops')->orderBy('id')->get(['id', 'created_at']) as $s) {
    $models = fn () => DB::table('ra_catalog_devices as m')->join('ra_device_types as t', 't.id', '=', 'm.device_type_id')->where('m.ra_shop_id', $s->id)->where('t.ra_shop_id', $s->id);
    $types = $models()->groupBy('t.id', 't.name', 't.on_page')->selectRaw('t.name, t.on_page, sum(m.active=1) a, count(*) n')->get();
    $seen = $types->filter(fn ($t) => $t->on_page && $t->a)->map(fn ($t) => "$t->name $t->a")->implode(', ');
    $not = $types->reject(fn ($t) => $t->on_page && $t->a)->map(fn ($t) => "$t->name (".($t->on_page ? 'no active models' : 'hidden by the shop').", $t->n)")->implode(', ');
    echo "  shop $s->id made ".substr($s->created_at, 0, 10).": shows ".($seen ?: 'nothing').($not ? " | not shown: $not" : '').' | types '.DB::table('ra_device_types')->where('ra_shop_id', $s->id)->count()
        .' repair prices '.DB::table('ra_repair_services')->where('ra_shop_id', $s->id)->where('is_active', 1)->count()."\n";
}
foreach (DB::table('ra_device_types')->where('ra_shop_id', 44)->get() as $t) echo "  shop 44 type $t->name made $t->created_at on page ".(int) $t->on_page.' models '.DB::table('ra_catalog_devices')->where('ra_shop_id', 44)->where('device_type_id', $t->id)->count()."\n";

echo "== House of Repairs addresses\n";
foreach (DB::table('ra_frontend_sites')->where('ra_shop_id', 44)->get() as $s) echo "  $s->host $s->status storefront ".(int) $s->storefront_enabled." branch $s->default_branch_id\n";
foreach (DB::table('ra_branches')->where('ra_shop_id', 44)->get(['id', 'is_active', 'deleted_at']) as $s) echo "  branch $s->id active ".(int) $s->is_active.($s->deleted_at ? ' deleted' : '')."\n";

echo "== website payments\n";
$pm = app(App\Services\RaPaymentMethods::class); $st = app(App\Services\RaStripePaymentService::class);
$acc = Schema::hasTable('ra_stripe_settings') ? DB::table('ra_stripe_settings')->get()->groupBy('ra_shop_id') : collect();
$pks = [];
foreach ($acc as $id => $rows) foreach ($rows as $r) if ($r->publishable_key) $pks[substr(preg_replace('/^pk_(test|live)_/', '', $r->publishable_key), 0, 24)][] = $id.($r->mode === 'live' ? '' : ' test');
echo '  shops whose Stripe key belongs to the same account: '.(implode(' | ', array_map(fn ($x) => implode(' and ', $x), array_filter($pks, fn ($x) => count(array_unique($x)) > 1))) ?: 'none')."\n";
foreach (DB::table('ra_frontend_sites as f')->join('ra_shops as s', 's.id', '=', 'f.ra_shop_id')->where('f.host', 'like', 'testweb%')->orderBy('f.ra_shop_id')->get(['f.*', 's.terms_url', 's.privacy_url']) as $f) {
    $id = (int) $f->ra_shop_id;
    $live = ($acc[$id] ?? collect())->firstWhere('mode', 'live');
    $try = function ($fn) { try { return $fn(); } catch (Throwable $e) { return ['error '.class_basename($e)]; } };
    $m = DB::table('ra_workflow_service_methods')->where('ra_shop_id', $id)->where('workflow', 'repair')->pluck('enabled', 'method');
    echo "  $id $f->host $f->status ".($f->preview_only ? 'preview' : 'takes orders').' | stripe live '.(!$live ? 'not set up' : ($live->enabled ? 'on' : 'off').' keys '.((bool) $live->publishable_key ? 'p' : '-').((bool) $live->secret_key_encrypted ? 's' : '-').((bool) $live->webhook_secret_encrypted ? 'w' : '-'))
        .' ready '.($try(fn () => $st->creationAvailable($id)) === true ? 'yes' : 'no').' | buy: '.implode(',', $try(fn () => $pm->eligible($id, 'buy'))).' repair: '.implode(',', $try(fn () => $pm->eligible($id, 'repair')))
        .' | ways: '.($m->isEmpty() ? 'never set' : $m->map(fn ($v, $k) => $k.'='.($v ? 'ON' : 'off'))->implode(' ')).' | terms '.($f->terms_url ?: '-').' privacy '.($f->privacy_url ?: '-')."\n";
}
echo "== Phone Labs website requests since 29 Dec 17:00 (counts)\n";
foreach (DB::table('ra_storefront_requests')->where('ra_shop_id', 3)->where('created_at', '>', '2026-12-29 17:00:00')->get(['kind', 'status', 'email_state', 'details', 'created_at'])->groupBy(function ($r) {
    $d = json_decode($r->details, true) ?: []; $o = [];
    foreach (['online_payment', 'repair_payment', 'collection_payment', 'retail_payment'] as $k) if (isset($d[$k])) $o[] = $k.':'.($d[$k]['status'] ?? '?').' '.($d[$k]['mode'] ?? '').' '.($d[$k]['preferred_method'] ?? '');
    return "$r->kind $r->status email $r->email_state ".implode(' ', $o);
}) as $k => $rows) echo '  '.$rows->count()." x $k, last ".$rows->max('created_at')."\n";
