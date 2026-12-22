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
echo "Nothing was changed.\n";
