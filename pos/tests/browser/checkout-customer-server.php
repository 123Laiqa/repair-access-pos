<?php

/*
 * Local server for tests/browser/checkout-customer.cjs. Synthetic shop, throwaway SQLite file, nothing leaves this computer.
 * Arguments: "seed", "layout <key|none>", "stock", "serials", "phone", "return" (the last sale was returned and refunded) or "last" (the last sale, as JSON).
 */
$pos = dirname(__DIR__, 2);
if (PHP_SAPI === 'cli-server') {
    if (is_file($pos.'/public'.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) return false;
    [$_SERVER['SCRIPT_NAME'], $_SERVER['SCRIPT_FILENAME']] = ['/index.php', $pos.'/public/index.php'];
    require $pos.'/public/index.php';
    return;
}

require $pos.'/vendor/autoload.php';
$app = require $pos.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || !app()->environment('local', 'testing')) exit("Local SQLite only.\n");
$db = Illuminate\Support\Facades\DB::class; $now = ['created_at' => now(), 'updated_at' => now()]; $shop = ['ra_shop_id' => 190];
$last = fn () => $db::table('ra_sales')->orderByDesc('id')->first();
switch ($argv[1] ?? '') {
    case 'layout':
        $db::table('ra_shop_layouts')->where($shop)->delete();
        if ($argv[2] !== 'none') $db::table('ra_shop_layouts')->insert($shop + ['layout' => $argv[2], 'edition' => 2, 'menus' => '[]'] + $now);
        break;
    case 'stock': // for add-stock-camera.cjs and the phone app's test: a tracked phone with a barcode, the stock now, a phone sign-in
        $db::table('ra_products')->insert($shop + ['name' => 'Sample handset', 'sku' => 'HAND', 'barcode' => '5012345678900', 'category' => 'Phones', 'price_pence' => 20000, 'serialized' => 1, 'is_active' => 1] + $now);
        break;
    case 'serials': echo json_encode($db::table('ra_serial_units')->where($shop)->orderBy('id')->pluck('serial')); break;
    case 'units': // for scan-stock.cjs: every phone with its state, branch and second IMEI
        echo json_encode($db::table('ra_serial_units as u')->leftJoin('ra_unit_second_imeis as s', 's.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', 190)->orderBy('u.id')->get(['u.serial', 'u.status', 'u.ra_branch_id as branch', 's.imei as second'])); break;
    case 'phone':
        $u = App\Models\User::query()->where('email', 'owner@example.test')->first(); $token = 'ramob_'.Illuminate\Support\Str::random(48);
        $db::table('ra_mobile_sessions')->insert($shop + ['user_id' => $u->id, 'token_hash' => hash('sha256', $token), 'credential_stamp' => App\Services\RaMobileStaff::stamp($u), 'device_name' => 'Test phone', 'platform' => 'android', 'expires_at' => now()->addDay(), 'last_used_at' => now()] + $now);
        echo $token; break;
    case 'return': echo Tests\Support\ReturnedSale::make((int) $last()->id, 1); break;
    case 'last':
        $s = $last(); $c = $s->ra_customer_id ? $db::table('ra_customers')->find($s->ra_customer_id) : null;
        echo json_encode(['id' => $s->id, 'customer' => $c?->name, 'total' => $s->total_pence, 'method' => $s->payment_method, 'branch' => $s->ra_branch_id, 'account' => $db::table('ra_credit_invoices')->where('ra_sale_id', $s->id)->value('total_pence'), 'customers' => $db::table('ra_customers')->count(), 'more' => $c ? [$c->notes, $c->address, $c->first_source] : null,
            'optin' => $c ? $db::table('ra_customer_record_events')->where('ra_customer_id', $c->id)->whereNotNull('channel')->pluck('decision', 'channel') : []]);
        break;
    case 'seed':
        $db::table('ra_shops')->insert(['id' => 190, 'name' => 'Example Phone Shop', 'slug' => 'example-shop', 'contact_email' => 'shop@example.test', 'status' => 'approved', 'menu_style' => 'starter_retail'] + $now);
        foreach ([290 => 'High Street', 291 => 'Market'] as $id => $name) $db::table('ra_branches')->insert($shop + ['id' => $id, 'name' => $name, 'is_active' => 1] + $now);
        App\Models\User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('browser-samples'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => 190]);
        foreach (['Clear case' => ['Cases', 1200], 'Fast plug' => ['Power', 2000], 'USB-C cable' => ['Power', 800]] as $name => [$cat, $price]) {
            $p = $db::table('ra_products')->insertGetId($shop + ['name' => $name, 'sku' => strtoupper(substr($name, 0, 3)), 'category' => $cat, 'price_pence' => $price, 'serialized' => 0, 'is_active' => 1] + $now);
            foreach ([290, 291] as $b) $db::table('ra_stocks')->insert($shop + ['ra_branch_id' => $b, 'ra_product_id' => $p, 'quantity' => 90] + $now);
        }
        $list = $db::table('ra_price_lists')->insertGetId($shop + ['name' => 'Trade list', 'basis' => 'retail', 'adjust_bps' => -5000] + $now);
        $trade = $db::table('ra_customers')->insertGetId($shop + ['name' => 'Tess Trade', 'phone' => '07700 900111', 'email' => 'tess@example.test', 'price_list_id' => $list] + $now);
        $db::table('ra_credit_accounts')->insert($shop + ['ra_customer_id' => $trade] + $now);
        $db::table('ra_customers')->insert($shop + ['name' => 'Sam Sample', 'phone' => '07700 900222'] + $now);
        foreach (range(1, 420) as $i) $db::table('ra_customers')->insert($shop + ['name' => sprintf('Bulk %03d', $i)] + $now);
        foreach (['trade-credit', 'till-extras'] as $f) $db::table('ra_feature_preferences')->insert($shop + ['feature' => $f, 'enabled' => 1]);
        $db::table('ra_card_terminals')->insert($shop + ['provider' => 'dojo', 'name' => 'Counter terminal', 'encrypted_settings' => 'none', 'webhook_token' => 'sample', 'active' => 1] + $now);
        echo 'Seeded.';
}
