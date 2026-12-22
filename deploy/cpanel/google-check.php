<?php
// Read-only (22 Dec): are the Google sign-in app keys saved, and what do shops see? Prints yes/no, counts and dates; never a value.
// Usage: php google-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaGoogleDrive as G;
use App\Services\RaPlatformAccounts as P;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$yn = fn ($b) => $b ? 'yes' : 'no';
echo 'Super Admin Accounts page available: '.$yn(P::available())."\n";
$row = P::row('google_signin');
echo 'Google sign-in app row saved: '.$yn($row).($row ? ' (updated '.$row->updated_at.')' : '')."\n";
$o = P::overview()['google_signin'];
foreach ($o['fields_state'] as $f => $s) echo '  '.$f.' saved: '.$yn($s['saved'])."\n";
if ($row && $row->secrets_encrypted) {
    try { Illuminate\Support\Facades\Crypt::decryptString($row->secrets_encrypted); echo "  secrets readable: yes\n"; } catch (Throwable) { echo "  secrets readable: NO\n"; }
}
$slots = Schema::hasTable('ra_platform_accounts') ? DB::table('ra_platform_accounts')->orderBy('slot')->pluck('updated_at', 'slot')->all() : [];
echo 'slots with anything saved: '.($slots ? implode(', ', array_map(fn ($k, $v) => "$k ($v)", array_keys($slots), $slots)) : 'none')."\n";
foreach (DB::table('ra_audit_logs')->where('action', 'like', 'platform_accounts.%')->orderByDesc('id')->limit(10)->get(['action', 'details', 'created_at']) as $a) {
    echo '  audit: '.$a->created_at.' '.$a->action.' slot='.(json_decode((string) $a->details, true)['slot'] ?? '?')."\n";
}
foreach (['client_id', 'client_secret'] as $k) echo "server .env Drive/Calendar $k set: ".$yn((string) config("ra_google_drive.$k") !== '')."\n";
echo 'client id looks like a Google client id: '.$yn(preg_match('/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', G::clientId()))."\n";
echo 'RA_GOOGLE_DRIVE on and table present: '.$yn(G::available()).'; keys found: '.$yn(G::configured())."\n";
if (Schema::hasTable('ra_google_drive_connections')) echo 'Google accounts connected: '.DB::table('ra_google_drive_connections')->count()."\n";
// What each shop's integrations list says for Google items (same code the page uses).
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $id) {
    $g = [];
    foreach (App\Support\RaIntegrationsDirectory::groups((int) $id) as $items) foreach ($items as $i) if (str_contains($i['name'], 'Google')) $g[] = $i['name'].'='.$i['state'].($i['url'] ? '' : ' (no link)');
    echo "shop $id: ".implode('; ', $g)."\n";
}
// Does Google accept our return address? Opens the public sign-in address without signing in; no secret is sent.
$hosts = DB::table('ra_frontend_sites')->where('status', 'active')->where('host', 'like', 'pos%')->pluck('host')->all();
$tests = array_map(fn ($h) => "https://$h/pos/google-drive/callback", array_merge(['pos.phonelabsburnley.co.uk'], $hosts));
$tests[] = App\Services\RaGoogleConnect::callbackUrl(); // the one address for Connect with Google
echo 'Connect with Google return address: '.App\Services\RaGoogleConnect::callbackUrl().'; ready: '.json_encode(array_combine(App\Services\RaGoogleConnect::SERVICES, array_map(fn ($s) => App\Services\RaGoogleConnect::ready($s), App\Services\RaGoogleConnect::SERVICES)))."\n";
$tests[] = 'https://superadmin.phonelabsburnley.co.uk'.route('ra.admin.google-drive.callback', [], false);
foreach ($tests as $uri) {
    try {
        $r = Illuminate\Support\Facades\Http::timeout(12)->withOptions(['allow_redirects' => ['track_redirects' => true]])->get(config('ra_google_drive.auth_url'),
            ['client_id' => G::clientId(), 'redirect_uri' => $uri, 'response_type' => 'code', 'scope' => config('ra_google_drive.scope'), 'state' => 'check']);
        $end = $r->header('X-Guzzle-Redirect-History').' '.$r->effectiveUri();
        parse_str((string) parse_url((string) $r->effectiveUri(), PHP_URL_QUERY), $q);
        $err = isset($q['authError']) ? preg_replace('/[^A-Za-z_]+/', ' ', (string) base64_decode(strtr($q['authError'], '-_', '+/'))) : '';
        $code = preg_match('/redirect_uri_mismatch|invalid_client|deleted_client|access_denied|invalid_request|disabled_client|org_internal/', $err.' '.$r->body(), $m) && ($err !== '' || str_contains($end, '/oauth/error')) ? $m[0] : (str_contains($end, '/oauth/error') ? 'error (unknown)' : 'accepted');
        echo "return address $uri: $code\n";
    } catch (Throwable $e) { echo "return address $uri: could not check (".class_basename($e).")\n"; }
}
echo "Nothing was changed.\n";
