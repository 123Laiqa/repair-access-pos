<?php
// Read-only after a test website release: each approved test site's front, booking and shop pages, whether the shared look is on, which payment ways it offers, and errors logged since a time. Usage: <app> <UTC time>
[, $dir, $since] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$get = function (string $u) { $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_FOLLOWLOCATION => 1, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => 'Mozilla/5.0']); $b = (string) curl_exec($c); return [curl_getinfo($c, CURLINFO_HTTP_CODE), $b, curl_getinfo($c, CURLINFO_EFFECTIVE_URL)]; };
$pm = app(App\Services\RaPaymentMethods::class); $on = App\Services\RaQuickModels::enrolled();
foreach (App\Services\RaQuickModels::VERIFIED as $h => [$shop]) {
    [$s, $b] = $get("https://$h/"); $main = preg_replace('/^testweb\./', '', $h); [$ms, $mb] = $get("https://$main/");
    echo "$h | shop $shop | ".(isset($on[$h]) ? 'on' : 'off')." | page $s ".strlen($b).' | look '.(str_contains($b, 'main .wizard .pagehead h1{font-size:34px}') ? 'yes' : 'no')
        ." | error words ".(preg_match('/Server Error|Whoops|Undefined /', $b) ? 'YES' : 'no').' | main site '.$ms.' '.strlen($mb).' our code on it: '.(str_contains($mb, 'raq-bar') ? 'YES' : 'no').' | chat here '.(str_contains($b, 'live-chat') || str_contains($b, 'live_chat') ? 'YES' : 'no').' on main '.(str_contains($mb, 'storefront/live-chat') || str_contains($mb, '/live-chat') ? 'YES' : 'no').' | pay repair: '.implode(',', $pm->eligible($shop, 'repair'))."\n";
}
foreach ([26, 27] as $s) echo "shop $s new payments blocked: ".(App\Services\RaPaymentAccountHold::held($s) ? 'yes' : 'NO')."\n";
$n = []; foreach (glob($dir.'/storage/logs/laravel*.log') as $f) if (filemtime($f) > strtotime($since.' UTC')) foreach (new SplFileObject($f) as $l) if (preg_match('/^\[(\d{4}-\d\d-\d\d.\d\d:\d\d:\d\d)[^\]]*\] \w+\.(ERROR|CRITICAL|EMERGENCY): ([^{]{0,110})/', $l, $m) && strtotime(str_replace('T', ' ', $m[1]).' UTC') >= strtotime($since.' UTC')) $n[$m[3]] = ($n[$m[3]] ?? 0) + 1;
echo 'errors since release: '.(array_sum($n))."\n"; foreach ($n as $k => $c) echo "  $c x ".preg_replace('/[^\s@]+@[^\s@]+|\d{6,}/', '…', $k)."\n";
echo "AFTER=done\n";
