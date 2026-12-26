<?php
// Read-only: why a shop's testweb address does or does not show its theme. Names, sizes and dates only; never file contents,
// a key, a person's name or an email address. Usage: php testweb-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaWebsiteLive;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\DB;
$cp = app(App\Services\Hosting\WhmHostingDriver::class);
$rows = DB::table(RaFrontendSites::TABLE)->where('host', 'like', 'testweb.%')->get();
$other = DB::table('ra_storefront_domains')->where('domain', 'like', 'testweb.%')->get(['ra_shop_id', 'domain']);
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->get(['id', 'name']) as $s) {
    $hosts = $rows->where('ra_shop_id', $s->id)->pluck('host')->merge($other->where('ra_shop_id', $s->id)->pluck('domain'))->unique();
    foreach ($hosts as $h) {
        $r = $rows->firstWhere('host', $h);
        $t = DB::table('ra_theme_sites')->where('ra_shop_id', $s->id)->first();
        $c = DB::table('ra_shop_themes')->where('ra_shop_id', $s->id)->first();
        echo "{$s->id} {$s->name} | $h | connection=".($r ? "{$r->status},storefront={$r->storefront_enabled},preview=".($r->preview_only ?? '?') : 'none').' | chosen='.($c->draft_theme ?? '-').' installed='.($t ? $t->theme_slug.'/'.$t->status : '-')."\n";
        try {
            $d = substr($h, 8);
            $m = $cp->findDomain($d);
            if (count($m) !== 1) { echo '   hosting: '.count($m)." matches\n"; continue; }
            $root = $cp->subdomains($m[0]['user'])[$h] ?? null;
            $root = is_array($root) ? ($root['docroot'] ?? json_encode($root)) : $root;
            $rel = trim(preg_replace('#^/home\d*/[^/]+/#', '', (string) $root), '/');
            $f = $cp->listFiles($m[0]['user'], $rel);
            echo '   folder='.$rel.' main folder='.basename((string) $m[0]['docroot']).' files='.(is_array($f) ? count($f) : 'cannot read').' '.mb_substr(json_encode(is_array($f) ? array_slice($f, 0, 30) : null), 0, 1300)."\n";
        } catch (Throwable $e) { echo '   '.get_class($e).': '.mb_substr($e->getMessage(), 0, 160)."\n"; }
    }
    foreach (DB::table('ra_audit_logs')->where('ra_shop_id', $s->id)->where(fn ($q) => $q->where('action', 'like', 'themes.%')->orWhere('action', 'like', 'website.%'))->orderByDesc('id')->limit(4)->get(['action', 'created_at']) as $l) echo "   {$l->created_at} {$l->action}\n";
}
