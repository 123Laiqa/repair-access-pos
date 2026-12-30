<?php

/*
 * Local server for tests/browser/test-samples.cjs. Synthetic shop, throwaway SQLite file, nothing leaves this computer.
 * The first call with "seed" fills the database; as a "php -S" router it is the signed forwarder and the POS in one.
 */
$pos = dirname(__DIR__, 2);
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (str_starts_with($path, '/assets/') && is_file($pos.'/public'.$path)) return false;
    [$_SERVER['HTTPS'], $_SERVER['SERVER_PORT'], $_SERVER['SCRIPT_NAME'], $_SERVER['SCRIPT_FILENAME']] = ['on', '443', '/index.php', $pos.'/public/index.php'];
    if ($site = getenv('SAMPLE_SITE') ? ($_SERVER['HTTP_X_SAMPLE_SITE'] ?? '') : '') {
        $base = require_once $pos.'/vendor/autoload.php';
        $ts = (string) time(); $ip = '203.0.113.9';
        $_SERVER['HTTP_HOST'] = 'pos-origin.phonelabsburnley.co.uk';
        [$_SERVER['HTTP_X_RA_SITE'], $_SERVER['HTTP_X_RA_TS'], $_SERVER['HTTP_X_RA_CLIENT_IP']] = [$site, $ts, $ip];
        $_SERVER['HTTP_X_RA_SIG'] = hash_hmac('sha256', App\Support\RaFrontendSites::signatureBase($ts, $site, $_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI'], $ip), 'browser-samples');
    }
    require $pos.'/public/index.php';
    return;
}

require $pos.'/vendor/autoload.php';
$app = require $pos.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || !app()->environment('local', 'testing')) exit("Local SQLite only.\n");
$db = Illuminate\Support\Facades\DB::class; $now = ['created_at' => now(), 'updated_at' => now()];
$db::table('ra_shops')->insert(['id' => 190, 'name' => 'Example Phone Shop', 'slug' => 'example-shop', 'contact_email' => 'shop@example.test', 'status' => 'approved'] + $now);
$db::table('ra_branches')->insert(['id' => 290, 'ra_shop_id' => 190, 'name' => 'High Street', 'address' => '1 Example Street, Exampletown', 'phone' => '01632 960000', 'is_active' => true] + $now);
foreach (['testweb.example-shop.example', 'example-shop.example'] as $host) {
    $db::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => str_replace('.', '-', $host), 'ra_shop_id' => 190, 'default_branch_id' => 290, 'secret' => Illuminate\Support\Facades\Crypt::encryptString('browser-samples'),
        'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false] + $now);
}
App\Models\User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('browser-samples'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => 190]);
echo "Seeded.\n";
