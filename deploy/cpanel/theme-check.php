<?php
// Read-only: which theme each shop has chosen, installed and published, and what its web addresses really show.
// Changes nothing; prints no key, token or customer. Usage: php theme-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\{RaStorefrontThemes, RaThemeGoLive, RaThemeStore, RaWebsiteSetup};
use Illuminate\Support\Facades\DB;
$ips = array_filter(array_map('trim', explode(',', (string) config('ra_storefront_themes.server_ips'))));
echo 'publish='.var_export(RaStorefrontThemes::publishEnabled(), true).' store='.var_export(RaThemeStore::enabled(), true).' golive='.var_export(RaThemeGoLive::enabled(), true)
    .' purchases closed='.var_export(RaThemeStore::purchasesClosed(), true).' server address set='.($ips || config('ra_storefront_themes.server_host') ? 'yes' : 'no')."\n";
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
    foreach (array_slice($hosts, 0, 3) as $h) echo "   $h ".$see($h)."\n";
    if ($site && $site->last_checks) foreach (json_decode($site->last_checks, true) ?: [] as $k) if (!$k['ok']) echo '   go live check failed: '.$k['key']."\n";
}
