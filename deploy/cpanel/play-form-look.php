<?php
// Read-only: counts behind the Google Play questions (wallet, pay later, card readers, card pages, crash reports, AI pages). No names, amounts or keys.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Route, Schema}; use App\Services\AgentPro\EvaVoice;
$yes = fn ($v) => $v ? 'ON' : 'off'; $n = fn ($t, $f = null) => Schema::hasTable($t) ? ($f ? $f(DB::table($t)) : DB::table($t)->count()) : 'no table';
echo 'wallet: '.$yes(App\Services\RaWallet::walletOn()).' | invites: '.$yes(App\Services\RaWallet::invitesOn()).' | wallet entries: '.$n('ra_wallet_entries').', connected accounts: '.$n('ra_wallet_accounts')."\n";
foreach (['klarna', 'clearpay'] as $p) echo "$p own account: ".$yes(App\Services\RepairPay\PayLaterSettings::on($p)).' | shops with it saved: '.$n('ra_pay_later_settings', fn ($q) => $q->where('provider', $p)->count())."\n";
echo 'Stripe account rows: '.$n('ra_stripe_settings').' | phone app card payments: '.$yes(config('ra_mobile_staff.card_payments')).' | Stripe terminal switch: '.$yes(config('ra_stripe_terminal.enabled'))."\n";
echo 'card reader rows by shop and maker: '.json_encode($n('ra_card_terminals', fn ($q) => $q->select('ra_shop_id', 'provider', DB::raw('count(*) c'))->groupBy('ra_shop_id', 'provider')->get()))."\n";
echo 'card reader payments ever: '.$n('ra_terminal_payments')."\n";
foreach (['ra_repair_payment_methods', 'ra_payment_methods', 'ra_website_payment_methods', 'ra_shop_payment_methods'] as $t) if (Schema::hasTable($t)) echo "$t columns: ".implode(',', Schema::getColumnListing($t))."\n";
echo 'server log channel: '.config('logging.default').' | Slack log address set: '.$yes(config('logging.channels.slack.url'))."\n";
echo 'video maker shops: '.config('ra_videos.shops').' | designs: '.$yes(config('ra_marketing.design.enabled')).' | paid AI: '.$yes(config('ra_agent_pro.paid_ai'))."\n";
echo 'marketing designs open: '.$yes(App\Services\RaMarketing::designOn()).' | social posts open: '.$yes(App\Services\RaMarketing::socialOn()).' | marketing studio chat open: '.$yes(App\Services\RaMarketingPlans::chatOn())
    .' | week plan and post ideas shops: '.config('ra_social_screens.shops').' | Ask about sales shops: '.config('ra_phone_trade.shops')."\n";
foreach (App\Models\User::whereIn('ra_shop_id', [25, 24, 23, 3])->whereIn('ra_role', ['owner', 'manager'])->where('ra_status', 'active')->orderByRaw("ra_role='owner' desc")->get()->unique('ra_shop_id') as $u) {
    $p = array_column(App\Services\RaAppWeb::pages($u), 'path');
    echo "shop $u->ra_shop_id app list has: ".implode(' ', array_values(array_filter($p, fn ($x) => preg_match('~video|design|/marketing|/ask|/marketing|ai-|wallet|payment|terminal|stripe|paypal|klarna|clearpay|social|jobs~', $x))))."\n";
}
