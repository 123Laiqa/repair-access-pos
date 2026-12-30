<?php
// Read-only: what the log and one shop's online bookings say about a failed payment. No names, contacts, keys or whole references. Usage: <app> <shop> <from UTC> <to UTC>
[, $dir, $shop, $from, $to] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$hide = fn ($x) => preg_replace(['/[^\s@"]+@[^\s@"]+/', '/\b[a-z]{2,4}_(?:live|test)_\w+/i', '/\b(?:cs|pi|pm|acct|price|req)_\w+/', '/\+?\d[\d ]{8,}/', '/values \(.*?\)/is'], ['(email)', '(key)', '(id)', '(number)', 'values (…)'], $x);
$t = fn ($x) => strtotime($x.' UTC'); $n = 0;
echo "log $from to $to\n";
foreach (glob($dir.'/storage/logs/laravel*.log') as $f) if (filemtime($f) >= $t($from)) foreach (new SplFileObject($f) as $l)
    if (preg_match('/^\[(\d{4}-\d\d-\d\d)[ T](\d\d:\d\d:\d\d)[^\]]*\] (\w+\.\w+): (.*)/s', $l, $m) && $t("$m[1] $m[2]") >= $t($from) && $t("$m[1] $m[2]") <= $t($to) && $n++ < 60) echo "  $m[2] $m[3] ".mb_substr($hide(trim($m[4])), 0, 420)."\n";
echo "log lines: $n\n";
echo 'stripe mode: '.config('ra_stripe.mode').', this shop: '.app(App\Services\RaPaymentMethods::class)->mode((int) $shop).', set: '.DB::table('ra_stripe_settings')->where('ra_shop_id', $shop)->get(['mode', 'enabled', 'updated_at'])->map(fn ($r) => "$r->mode ".($r->enabled ? 'ON' : 'off')." $r->updated_at")->implode(', ')."\n";
foreach (DB::table('ra_storefront_requests')->where('ra_shop_id', $shop)->where('created_at', '>=', date('Y-m-d 00:00:00', $t($from)))->orderBy('id')->get() as $r) {
    $d = json_decode($r->details, true) ?: []; echo "booking $r->id $r->kind $r->status made $r->created_at changed $r->updated_at";
    foreach ($d as $k => $v) if (is_array($v) && isset($v['status']) && (isset($v['mode']) || isset($v['checkout_style']) || isset($v['due_pence']))) echo " | $k ".json_encode(array_intersect_key($v, array_flip(['status', 'mode', 'checkout_style', 'card_only', 'due_pence', 'klarna_renewals', 'expires_at', 'preference', 'method']))).' stripe page made: '.(empty($v['session_id']) ? 'NO' : 'yes');
    // The device, repair, price and way only: nothing about the person.
    $flat = []; array_walk_recursive($d, function ($v, $k) use (&$flat) { if (in_array((string) $k, ['device', 'model', 'brand', 'repair', 'service', 'issue', 'quality', 'method', 'price_pence', 'pricePence', 'total_pence', 'total', 'price', 'title', 'fulfilment', 'paymentChoice', 'payment_choice'], true) && is_scalar($v)) $flat["$k=".mb_substr((string) $v, 0, 60)] = 1; });
    echo ' | '.$hide(implode(', ', array_keys($flat)))."\n";
}
// Web server log: when, which address, the answer number and size. No visitor addresses, no query strings.
foreach (array_merge(glob('/home/phonelabs/access-logs/*') ?: [], glob('/home/phonelabs/logs/*Dec-2026*') ?: []) as $f) {
    if (!is_file($f) || filemtime($f) < $t($from)) continue;
    $h = @gzopen($f, 'r'); if (!$h) continue; $k = 0; $x = [];
    while (($l = gzgets($h)) !== false) if (preg_match('/\[(\d\d)\/Dec\/2026:(\d\d:\d\d:\d\d) ([+-]\d{4})\] "(\w+) ([^ ?"]*)[^"]*" (\d{3}) (\S+)/', $l, $m) && ($w = strtotime("2026-12-$m[1] $m[2] $m[3]")) >= $t($from) && $w <= $t($to)) {
        $k++; if (preg_match('/shop-request/', $m[5]) && ($m[6] !== '200' || (int) $m[7] > 300)) $x[] = gmdate('H:i:s', $w)." $m[4] ".mb_substr($hide($m[5]), 0, 60)." $m[6] $m[7]";
    }
    gzclose($h); if ($k) echo 'web log '.basename($f).": $k requests\n  ".implode("\n  ", array_slice($x, -60))."\n";
}
