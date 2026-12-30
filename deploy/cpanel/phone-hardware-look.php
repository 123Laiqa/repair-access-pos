<?php
// Read-only: the phone app's own switches, and whether the POS pages that can use an AI company have one set up. Yes/no and counts;
// never a key, name or address. With a second path: how many CRM logins have two-step sign-in. Usage: php phone-hardware-look.php /path/to/pos
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
if (($argv[2] ?? '') === 'crm') {
    $u = App\Models\User::all(); $on = fn ($x) => $x->hasMfa(); $is = fn ($x) => !isset($x->is_active) || $x->is_active;
    foreach (['taswar', 'abbas'] as $n) { // anywhere in the name or address, however it is spelled together
        $t = $u->filter(fn ($x) => stripos($x->name.' '.$x->email, $n) !== false);
        echo "logins with '$n' in the name or email: ".$t->count().' | two-step on: '.($t->isEmpty() ? '-' : $t->map(fn ($x) => ($on($x) ? 'yes' : 'no').' ('.($x->role ?? $x->crm_role ?? 'role unknown').')')->implode(', '))."\n";
    }
    echo 'by role, with two-step / all: '.$u->groupBy(fn ($x) => $x->role ?? 'none')->map(fn ($g, $r) => "$r ".$g->filter($on)->count().'/'.$g->count())->implode(', ')."\n";
    exit;
}
$yes = fn ($v) => $v ? 'ON' : 'off';
foreach (['enabled', 'full_app', 'push', 'offline_sales', 'printing', 'card_payments', 'app_eva'] as $k) echo "phone app $k: ".$yes(config("ra_mobile_staff.$k"))."\n";
echo 'card readers (terminal) in the POS: '.$yes(config('ra_stripe_terminal.enabled') ?? env('RA_STRIPE_TERMINAL'))."\n";
foreach (['app_pages_shops', 'read_only_shops'] as $k) echo "$k: ".config("ra_mobile_staff.$k")."\n";
$d = (array) config('ra_marketing.design'); $say = [];
foreach ($d as $k => $v) $say[] = $k.'='.(preg_match('/key|secret|token/i', $k) ? ($v ? 'set' : 'empty') : (is_scalar($v) || $v === null ? var_export($v, true) : json_encode($v)));
echo 'banners: '.implode(' ', $say)."\n";
echo 'marketing on: '.$yes(config('ra_marketing.enabled')).' | paid AI: '.$yes(config('ra_agent_pro.paid_ai')).' | AI answers on website chat: '.$yes(App\Services\RaLiveChat::aiAvailable())."\n";
foreach (['ra_marketing_jobs', 'ra_design_jobs', 'ra_marketing_designs'] as $t) if (Schema::hasTable($t)) echo "$t rows by provider: ".json_encode(Schema::hasColumn($t, 'provider') ? DB::table($t)->selectRaw('provider, count(*) n')->groupBy('provider')->pluck('n', 'provider') : DB::table($t)->count())."\n";
foreach (['ra_ai_chat', 'ra_browser_assist', 'ra_video_maker', 'ra_shop_jobs', 'ra_ai_feature_chat'] as $c) if ($v = config($c)) echo "$c: ".json_encode(array_map(fn ($x) => is_array($x) ? count($x).' items' : $x, array_filter((array) $v, fn ($x, $k) => !preg_match('/key|secret|token|url|path/i', (string) $k), ARRAY_FILTER_USE_BOTH)))."\n";
