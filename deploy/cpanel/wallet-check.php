<?php
// Read-only (22 Dec): does each shop's website take card payments, and are Apple Pay and Google Pay on in its Stripe account?
// Asks Stripe for the shop's payment method settings. Changes nothing, takes no payment, prints no key.
// Usage: php wallet-check.php /path/to/app
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$mode = (string) config('ra_stripe.mode');
echo 'mode='.$mode.' website checkout='.(config('ra_stripe.website_checkout') ? 'on' : 'off')."\n";
$pay = app(App\Services\RaStorefrontOnlinePay::class); $stripe = app(App\Services\RaStripePaymentService::class);
foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $id) {
    $keys = DB::table('ra_stripe_settings')->where('ra_shop_id', $id)->where('mode', $mode)->whereNotNull('secret_key_encrypted')->exists();
    $line = "shop $id: Stripe keys=".($keys ? 'yes' : 'no').' website card payment='.($pay->available((int) $id) ? 'on' : 'off');
    if ($keys) try {
        foreach ($stripe->clientForShop((int) $id, $mode)->paymentMethodConfigurations->all(['limit' => 100])->data as $c) if ($c->is_default && !($c->application ?? null))
            foreach (['card', 'apple_pay', 'google_pay'] as $m) $line .= " $m=".($c->{$m}->display_preference->value ?? '?').(($c->{$m}->available ?? false) ? '' : ' (not available)');
    } catch (Throwable $e) { $line .= ' Stripe answer: '.class_basename($e); }
    if ($keys && !$pay->available((int) $id)) {
        $r = $stripe->localReadiness((int) $id, $mode); $m = app(App\Services\RaPaymentMethods::class);
        $line .= "\n  why off: gates checkout=".var_export((bool) config('ra_stripe.checkout_enabled'), true).' live='.var_export((bool) config('ra_stripe.live_enabled'), true).' financial='.var_export((bool) config('ra_financial.actions_enabled'), true)
            .'; shop switch='.var_export($r['shop_enabled'], true).'; blockers='.json_encode($r['activation_blockers']).'; creation available='.var_export($stripe->creationAvailable((int) $id), true)
            .'; allowed for Buy='.json_encode($m->eligible((int) $id, 'buy'));
    }
    echo $line."\n";
}
