<?php
// Read-only: which mailbox and theme switches are on (yes/no), the hosting accounts this reseller can see, and the POS
// shops with their website address and licence. Changes nothing. Prints no key, password, email address or customer data.
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("usage: account-check.php <app folder>\n");
chdir($argv[1]);
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$say = fn ($k, $v) => print(str_pad($k, 34).(is_bool($v) ? ($v ? 'yes' : 'no') : $v)."\n");
foreach (['ra_business_email.enabled', 'ra_business_email.management_enabled', 'ra_business_email.provisioning_enabled', 'ra_business_email.charging_enabled',
    'ra_storefront_themes.enabled', 'ra_storefront_themes.shop_enabled', 'ra_storefront_themes.store_enabled', 'ra_storefront_themes.live_payments'] as $k) $say($k, (bool) config($k));
$say('mailbox driver', (string) (config('ra_business_email.provision_driver') ?: 'none'));
$say('theme payments', (string) (config('ra_storefront_themes.gateway') ?: 'none'));
foreach (['ra_mailboxes', 'ra_business_mailboxes', 'ra_email_accounts'] as $t) if (Schema::hasTable($t)) $say('rows in '.$t, (string) DB::table($t)->count());

echo "\nPOS shops (id | name | status | website | licence)\n";
foreach (DB::table('ra_shops')->orderBy('id')->get(['id', 'name', 'status']) as $s) {
    $d = Schema::hasTable('ra_storefront_domains') ? DB::table('ra_storefront_domains')->where('ra_shop_id', $s->id)->pluck('domain')->implode(', ') : '';
    $l = Schema::hasTable('ra_website_licences') && DB::table('ra_website_licences')->where('ra_shop_id', $s->id)->exists();
    echo "$s->id | $s->name | $s->status | ".($d ?: '-').' | '.($l ? 'yes' : 'no')."\n";
}
echo "\nHosting accounts\n";
try {
    $w = new App\Services\Hosting\WhmHostingDriver;
    $call = new ReflectionMethod($w, 'whm');
    foreach ((array) ($call->invoke($w, 'listaccts', ['want' => 'user,domain,suspended,startdate'])['acct'] ?? []) as $a) {
        echo ($a['domain'] ?? '?').' | '.($a['user'] ?? '?').' | since '.($a['startdate'] ?? '?').(!empty($a['suspended']) ? ' | suspended' : '')."\n";
    }
} catch (Throwable $e) {
    echo 'could not list: '.mb_substr($e->getMessage(), 0, 160)."\n";
}
