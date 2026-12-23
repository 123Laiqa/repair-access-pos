<?php
// Read-only: which theme each shop has chosen, installed and published, and what its web addresses really show.
// Changes nothing; prints no key, token or customer. Usage: php theme-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\{RaStorefrontThemes, RaThemeGoLive, RaThemeStore, RaWebsiteSetup};
use Illuminate\Support\Facades\DB;
$ips = array_filter((array) config('ra_storefront_themes.server_ips'));
echo 'publish='.var_export(RaStorefrontThemes::publishEnabled(), true).' store='.var_export(RaThemeStore::enabled(), true).' golive='.var_export(RaThemeGoLive::enabled(), true)
    .' purchases closed='.var_export(RaThemeStore::purchasesClosed(), true).' server address set='.($ips || config('ra_storefront_themes.server_host') ? 'yes' : 'no')."\n";
$h = 'ra_hosting_setup.';
echo 'hosting: driver='.config($h.'driver').' whm='.(config($h.'whm.host') && config($h.'whm.token') ? 'set' : 'not set').' autosetup='.var_export((bool) config($h.'enabled'), true)
    .' publish='.var_export((bool) config($h.'publish_enabled'), true).' sites folder='.(config($h.'sites_dir') !== '' ? 'set' : 'default')."\n";
$cp = app(App\Services\RaHostingAutoSetup::class)->driver();
$where = function (string $host) use ($cp): string {
    if (!$cp instanceof App\Services\Hosting\RaCpanelProvisioner) return 'no hosting connection';
    try {
        $m = $cp->findDomain($host);
        if (count($m) !== 1) return count($m).' accounts';
        $home = '/home/'.$m[0]['user'].'/'; $root = rtrim((string) $m[0]['docroot'], '/');
        $files = str_starts_with($root.'/', $home) ? $cp->listFiles($m[0]['user'], substr($root, strlen($home))) : null;
        $inside = array_keys(array_filter($cp->subdomains($m[0]['user']), fn ($d) => str_starts_with(rtrim((string) $d, '/').'/', $root.'/') && rtrim((string) $d, '/') !== $root));
        return 'type='.($m[0]['type'] ?? '?').' items='.($files === null ? '?' : count($files)).' has='.implode(',', array_intersect(['index.php', 'index.html', '.htaccess', 'wp-config.php', 'ra-config.php', 'README.txt', 'site-assets'], $files ?? []))
            .' sites inside='.(implode(',', $inside) ?: 'none');
    } catch (Throwable $e) { return 'error: '.mb_substr($e->getMessage(), 0, 120); }
};
$conn = DB::table('ra_frontend_sites')->orderBy('ra_shop_id')->get(['ra_shop_id', 'host', 'status', 'storefront_enabled', 'preview_only']);
$setups = DB::table('ra_hosting_setups')->orderBy('id')->get();
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->get(['id', 'name']) as $s) {
    $doms = RaThemeGoLive::domains((int) $s->id); $c = $conn->where('ra_shop_id', $s->id); $u = $setups->where('ra_shop_id', $s->id);
    if (!$doms && $c->isEmpty() && $u->isEmpty()) continue;
    echo "site {$s->id} {$s->name}: domains=".(implode(',', $doms) ?: '-').' | '.$c->map(fn ($x) => $x->host.($x->status === 'active' ? '' : '('.$x->status.')').($x->storefront_enabled ? ($x->preview_only ? '[preview]' : '[website]') : '[pos]'))->implode(' ')
        .' | setups='.($u->map(fn ($x) => $x->domain.':'.$x->status.':'.($x->testweb_host ?? '-').':'.(($x->cpanel_user ?? null) ? 'account' : 'no account'))->implode(' ') ?: '-')."\n";
    foreach (array_slice($doms, 0, 2) as $d) echo "     $d ".$where($d)."\n";
}
$names = [];
foreach (RaStorefrontThemes::all() as $t) $names[$t['slug']] = $t['name'];
$see = function (string $host) use ($names): string {
    $a = @dns_get_record($host, DNS_A) ?: [];
    $c = curl_init('https://'.$host.'/');
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4, CURLOPT_TIMEOUT => 12, CURLOPT_USERAGENT => 'theme-check']);
    $h = (string) curl_exec($c);
    $out = 'dns='.(implode(',', array_column($a, 'ip')) ?: 'none').' http='.curl_getinfo($c, CURLINFO_RESPONSE_CODE).(($e = curl_error($c)) ? " ($e)" : '');
    preg_match('#<title>([^<]{0,80})#i', $h, $m);
    preg_match_all('#data-theme="([a-z0-9-]+)"|/\* *skin: *([a-z0-9-]+)#i', $h, $k);
    return $out.' bytes='.strlen($h).' ours='.(str_contains($h, '/storefront/') ? 'yes' : 'no').' skin='.(implode(',', array_filter(array_merge($k[1], $k[2]))) ?: '-').' md5='.substr(md5(preg_replace('#nonce="[^"]+"|<script.*?</script>#s', '', $h)), 0, 8).' title='.trim($m[1] ?? '');
};
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->get(['id', 'name']) as $s) {
    $c = RaStorefrontThemes::choice((int) $s->id); $site = DB::table('ra_theme_sites')->where('ra_shop_id', $s->id)->first();
    if (!$c && !$site) continue;
    echo "\nshop {$s->id} {$s->name}: chosen=".($c->draft_theme ?? '-').' published='.($c->published_theme ?? '-').' at='.($c->published_at ?? '-')
        .' | installed='.($site->theme_slug ?? '-').' status='.($site->status ?? '-').' at '.($site->installed_at ?? '-').' live domain='.($site->live_domain ?? '-')
        .' | choosing='.var_export(RaWebsiteSetup::choosing((int) $s->id), true).' owns='.implode(',', RaThemeStore::ownedSlugs((int) $s->id))."\n";
    foreach (DB::table('ra_audit_logs')->where('ra_shop_id', $s->id)->where('action', 'like', 'themes.%')->orderByDesc('id')->limit(6)->get(['action', 'details', 'created_at']) as $l) echo '   '.$l->created_at.' '.$l->action.' '.mb_substr((string) $l->details, 0, 170)."\n";
    foreach (DB::table('ra_frontend_sites')->where('ra_shop_id', $s->id)->get(['host', 'status', 'storefront_enabled', 'preview_only']) as $f) echo "   connection {$f->host} status={$f->status} storefront={$f->storefront_enabled} preview={$f->preview_only}\n";
    $hosts = array_unique(array_filter(array_merge(RaThemeGoLive::domains((int) $s->id), [$site->subdomain ?? null])));
    foreach (array_slice(array_unique(array_merge($hosts, DB::table('ra_frontend_sites')->where('ra_shop_id', $s->id)->where('storefront_enabled', 1)->pluck('host')->all())), 0, 4) as $h) echo "   $h ".$see($h)."\n";
    if ($site && $site->last_checks) foreach (json_decode($site->last_checks, true) ?: [] as $k) if (!$k['ok']) echo '   go live check failed: '.$k['key']."\n";
}
