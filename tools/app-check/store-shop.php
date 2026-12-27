<?php
// One made-up shop for the store page pictures, on an empty throwaway database only. No phone numbers or emails: nothing can be sent.
if (DB::getDriverName() !== 'sqlite' || DB::table('ra_shops')->exists()) { exit('Only for an empty test database.'); }

$t = now();
// practice-pos.sh treats shop 1 as the look-only parts trader, so the pictures use shop 2.
RaShop::create(['name' => 'Not used', 'slug' => 'not-used', 'contact_email' => 'none@example.test', 'status' => 'approved']);
$shop = (int) RaShop::create(['name' => 'Sample Phone Shop', 'slug' => 'store-pictures', 'contact_email' => 'shop@example.test', 'status' => 'approved', 'business_mode' => 'retail'])->id;
$b = (int) DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => $t, 'updated_at' => $t]);
$u = User::forceCreate(['name' => 'Alex Sample', 'email' => 'owner@shop.example.test', 'password' => bcrypt('test-password-123456'), 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active', 'mfa_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'mfa_enabled_at' => $t]);
DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'user_id' => $u->id, 'ra_branch_id' => $b]);

$items = [];
foreach ([['CASE-13', 'Clear case for iPhone 13', 999, 9, 'Cases'], ['CASE-14', 'Clear case for iPhone 14', 999, 12, 'Cases'], ['CASE-15', 'Clear case for iPhone 15', 1299, 14, 'Cases'], ['CASE-S22', 'Clear case for Galaxy S22', 899, 6, 'Cases'],
    ['CASE-W13', 'Wallet case for iPhone 13', 1499, 2, 'Cases'], ['CASE-W15', 'Wallet case for iPhone 15', 1699, 7, 'Cases'], ['GLASS-13', 'Screen protector for iPhone 13', 799, 25, 'Screen protectors'], ['GLASS-15', 'Screen protector for iPhone 15', 899, 18, 'Screen protectors'],
    ['CABLE-C', 'USB-C cable, 2 metres', 799, 20, 'Chargers and cables'], ['PLUG-20', 'USB-C plug, 20 W', 1499, 1, 'Chargers and cables']] as [$sku, $name, $pence, $qty, $cat]) {
    $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'category' => $cat, 'price_pence' => $pence, 'cost_pence' => (int) round($pence * .35), 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => $t, 'updated_at' => $t]);
    DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'ra_product_id' => $p, 'quantity' => $qty, 'created_at' => $t, 'updated_at' => $t]);
    $items[] = [$p, $sku, $name, $pence];
}

$at = 0;
foreach ([['Lee Sample', 'Apple', 'iPad 9th gen', 'Cracked screen', 9900, 'collected', -3], ['Max Example', 'Samsung', 'Galaxy A54', 'No sound', 4000, 'diagnosing', 1], ['Chris Test', 'Google', 'Pixel 7', 'Back glass broken', 6500, 'pending', 2],
    ['Sam Example', 'Apple', 'iPhone 13', 'Cracked screen', 8900, 'in_progress', 0], ['Jo Sample', 'Samsung', 'Galaxy S22', 'Battery drains fast', 5500, 'waiting_parts', 1], ['Robin Test', 'Apple', 'iPhone 14 Pro', 'Camera is blurry', 11900, 'waiting_approval', 2],
    ['Priya Demo', 'Apple', 'iPhone 12', 'Charging port is loose', 4500, 'ready', 0], ['Dana Example', 'Apple', 'iPhone 15', 'Cracked screen', 14900, 'in_progress', 0], ['Ali Demo', 'Samsung', 'Galaxy S23', 'Cracked screen', 15900, 'ready', 0]] as [$name, $brand, $model, $fault, $pence, $status, $due]) {
    $made = now()->subDays(1)->addHours($at++);
    $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'created_at' => $made, 'updated_at' => $made]);
    DB::table('ra_repairs')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'ra_customer_id' => $c, 'created_by' => $u->id, 'assigned_to' => $u->id, 'device_brand' => $brand, 'device_model' => $model, 'fault' => $fault, 'quote_pence' => $pence, 'status' => $status,
        'due_date' => now()->addDays($due)->toDateString(), 'created_at' => $made, 'updated_at' => $made]);
}

// A month of made-up sales, so the figures and the report have something to show. The same every time.
mt_srand(7);
for ($d = 29; $d >= 0; $d--) {
    for ($n = 0, $many = $d ? 4 + mt_rand(0, 6) : 7; $n < $many; $n++) {
        $when = $d ? now()->subDays($d)->setTime(9 + mt_rand(0, 8), mt_rand(0, 59)) : now()->startOfDay()->addMinutes(1 + $n);
        $lines = []; $total = 0;
        foreach ((array) array_rand($items, mt_rand(1, 3)) as $i) { [$p, $sku, $name, $pence] = $items[$i]; $q = mt_rand(1, 2); $lines[] = [$p, $sku, $name, $pence, $q]; $total += $pence * $q; }
        $vat = (int) round($total / 6); $card = mt_rand(0, 3) ? 'card' : 'cash';
        $s = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $b, 'user_id' => $u->id, 'subtotal_pence' => $total - $vat, 'vat_pence' => $vat, 'total_pence' => $total, 'paid_pence' => $total, 'payment_method' => $card, 'status' => 'completed', 'created_at' => $when, 'updated_at' => $when]);
        foreach ($lines as [$p, $sku, $name, $pence, $q]) DB::table('ra_sale_lines')->insert(['ra_sale_id' => $s, 'ra_product_id' => $p, 'product_name' => $name, 'sku' => $sku, 'quantity' => $q, 'unit_pence' => $pence, 'line_pence' => $pence * $q, 'vat_bps' => 2000, 'vat_pence' => (int) round($pence * $q / 6), 'created_at' => $when, 'updated_at' => $when]);
        DB::table('ra_payments')->insert(['ra_sale_id' => $s, 'method' => $card, 'amount_pence' => $total, 'created_at' => $when, 'updated_at' => $when]);
    }
}
// A made-up key, so Eva's buttons show. No call can connect with it.
App\Services\RaPlatformAccounts::save('gemini', ['api_key' => 'AIza'.str_repeat('x', 35)], (int) $u->id);
echo "store shop $shop\n";
