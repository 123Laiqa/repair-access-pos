<?php
// Shows the chosen theme on the testweb addresses the owner named (26 Dec 2026). Control file lines: <shop id>=<theme>|<testweb host>.
// A theme the shop already chose or installed is kept. The main website is never touched. Usage: testweb-theme.php <app> <file> [apply|undo]
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\{RaStorefrontThemes, RaThemeStore, RaWebsiteLive};
use Illuminate\Support\Facades\DB;
$do = $argv[3] ?? '';
$see = fn (string $host, string $slug) => str_contains((string) @file_get_contents("https://$host/", false, stream_context_create(['http' => ['timeout' => 15]])), RaWebsiteLive::mark($slug));
foreach (is_file($argv[2]) ? file($argv[2], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
    if (!preg_match('/^(\d+)=([a-z0-9-]+)\|(testweb\.[a-z0-9.-]+)$/', trim($line), $m)) { echo "a line was not understood\n"; continue; }
    [$shop, $slug, $host] = [(int) $m[1], $m[2], $m[3]];
    $name = DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->value('name');
    if (!$name) { echo "$shop | shop not found\n"; continue; }
    if ($do === 'undo') { echo "$shop | $name | ".(RaWebsiteLive::restorePreview($shop) ? 'old testweb site put back' : 'nothing to put back')."\n"; continue; }
    $has = RaWebsiteLive::state($shop)['theme'];
    $t = $has ?? RaStorefrontThemes::find($slug, '1.0.0');
    if (!$t || !RaStorefrontThemes::allowed($t, $shop)) { echo "$shop | $name | that theme cannot be used here\n"; continue; }
    echo "$shop | $name | $host | theme {$t['slug']}".($has ? ' (already chosen by the shop)' : '');
    if ($do !== 'apply') { echo ' | shows it now: '.($see($host, $t['slug']) ? 'yes' : 'no')."\n"; continue; }
    try {
        if (!$has) {
            DB::table('ra_shop_themes')->updateOrInsert(['ra_shop_id' => $shop], ['draft_theme' => $t['slug'], 'draft_version' => $t['version'], 'updated_at' => now(), 'created_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'themes.chosen', 'details' => json_encode(['theme' => $t['slug'], 'version' => $t['version'],
                'note' => 'Shown on testweb. Owner request, 26 Dec 2026.']), 'created_at' => now(), 'updated_at' => now()]);
        }
        echo $see($host, $t['slug']) ? " | shows it\n" : ' | '.RaWebsiteLive::connectPreview($shop, null, $host)."\n";
    } catch (Throwable $e) { echo ' | STOPPED: '.mb_substr($e->getMessage(), 0, 200)."\n"; }
}
echo $do === '' ? "PREVIEW only; nothing saved\n" : "DONE\n";
