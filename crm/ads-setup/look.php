<?php
// Read-only: is Google Ads set up in the CRM and the POS? Prints yes/no and counts only, never a key, account number or email. Usage: look.php crm|pos <folder>
[$_, $what, $dir] = $argv; require $dir.'/vendor/autoload.php';
$app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$yn = fn ($v) => $v ? 'yes' : 'no';
if ($what === 'crm') {
    $a = app(App\Services\GoogleAds::class);
    echo 'CRM: developer token '.$yn($a->developerToken()).', client ID '.$yn($a->clientId()).', client secret '.$yn($a->clientSecret()).', manager number '.$yn($a->managerId()).', Google login connected '.$yn($a->connected())
        .', clients with an ads account '.App\Models\Client::whereNotNull('google_ads_customer_id')->count().", API {$a->version()}\n";
} else {
    $c = fn ($q) => $q->count(); $t = Illuminate\Support\Facades\DB::table('ra_marketing_connections')->where('platform', 'google_ads');
    echo 'POS: Google Ads on '.$yn(App\Services\RaMarketing::adsOn()).', kind '.App\Services\RaMarketing::adsClient()->name().', shared sign-in on '.$yn(App\Services\RaGoogleConnect::on()).', ready '.$yn(App\Services\RaGoogleConnect::ready('ads'))
        .', campaign maker '.$yn(config('ra_marketing.google_ads_campaigns') ?? env('RA_GOOGLE_ADS_CAMPAIGNS')).', shops connected '.$t->clone()->where('status', 'active')->where('provider', 'google')->count().', sample '.$t->clone()->where('provider', '!=', 'google')->count()."\n";
}
