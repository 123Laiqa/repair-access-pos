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
    $items=\App\Services\StorefrontCatalogue::items();
    $homeSections = \App\Services\StorefrontHomeSections::publicSections(\App\Services\StorefrontRequests::SHOP, $items);
    echo json_encode(['items' => $items, 'homeSections' => $homeSections], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e) {
    error_log('5G storefront catalogue unavailable: '.get_class($e));
    http_response_code(503); echo '{"error":"Catalogue temporarily unavailable"}';
}
