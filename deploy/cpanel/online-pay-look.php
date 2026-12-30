<?php
// Read-only: which shops have online payment switched on. On/off only: no keys, accounts, amounts or people. Usage: php online-pay-look.php /path/to/app
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$online = app(App\Services\RaStorefrontOnlinePay::class); $mode = app(App\Services\RaPaymentMethods::class);
foreach (DB::table('ra_shops')->orderBy('id')->pluck('id') as $id) {
    $s = DB::table('ra_stripe_settings')->where('ra_shop_id', $id)->pluck('enabled', 'mode');
    $m = DB::table('ra_payment_method_settings')->where('ra_shop_id', $id)->where('enabled', 1)->get(['mode', 'method'])->map(fn ($r) => "$r->mode:$r->method")->implode(',');
    $w = DB::table('ra_workflow_payment_methods')->where('ra_shop_id', $id)->where('allowed', 1)->get(['workflow', 'method'])->map(fn ($r) => "$r->workflow:$r->method")->implode(',');
    if ($s->isEmpty() && $m === '' && $w === '') continue;
    try { $a = $online->available((int) $id) ? 'YES' : 'no'; } catch (Throwable $e) { $a = 'unknown'; }
    echo "shop $id | mode ".$mode->mode((int) $id)." | stripe ".$s->map(fn ($v, $k) => $k.'='.($v ? 'ON' : 'off'))->implode(' ')." | online checkout available: $a | methods $m | allowed $w\n";
}
