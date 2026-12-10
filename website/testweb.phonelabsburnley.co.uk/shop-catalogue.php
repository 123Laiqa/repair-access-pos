<?php
declare(strict_types=1);
use Illuminate\Support\Facades\DB;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
try {
    require '/home/phonelabs/repair-access/vendor/autoload.php';
    $app = require '/home/phonelabs/repair-access/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    // The shop is chosen by this website's domain (registered by the shop owner in the POS).
    if (!\App\Support\StorefrontTenant::resolveHost($_SERVER['HTTP_HOST'] ?? '')) {
        http_response_code(404); echo '{"error":"This website is not set up yet"}'; exit;
    }
    $items=\App\Services\StorefrontCatalogue::items(true);
    $homeSections = \App\Services\StorefrontHomeSections::publicSections(\App\Services\StorefrontRequests::shop(), $items);
    $shop = \App\Support\StorefrontTenant::publicProfile();
    echo json_encode(['items' => $items, 'homeSections' => $homeSections, 'shop' => $shop + \App\Services\WebsiteFulfilment::profile(\App\Services\StorefrontRequests::shop()) + ['newsletter' => \App\Services\RaNewsletter::enabled(), 'newsletterConsent' => (string) config('ra_newsletter.consent_text')]], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
} catch(Throwable $e) {
    error_log('5G storefront catalogue unavailable: '.get_class($e));
    http_response_code(503); echo '{"error":"Catalogue temporarily unavailable"}';
}
