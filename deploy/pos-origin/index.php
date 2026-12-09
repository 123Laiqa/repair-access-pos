<?php

declare(strict_types=1);

use App\Http\Middleware\RaPortalBoundary;
use App\Support\RaDedicatedStorefront;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
if (!in_array($host, ['pos-origin.phonelabsburnley.co.uk', 'pos-origin.phonelabsburnley.co.uk:443'], true)
    || !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
    http_response_code(404);
    exit;
}

// This public entry point shares the existing authoritative application in the same hosting account.
define('LARAVEL_START', microtime(true));
$applicationRoot = '/home/phonelabs/repair-access';
if (is_file($maintenance = $applicationRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $applicationRoot.'/vendor/autoload.php';
$app = require $applicationRoot.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
if (!defined(RaPortalBoundary::class.'::STAFF_ORIGIN_REVISION')
    || RaPortalBoundary::STAFF_ORIGIN_REVISION !== 1
    || !method_exists($kernel, 'getGlobalMiddleware')
    || !in_array(RaPortalBoundary::class, $kernel->getGlobalMiddleware(), true)) {
    http_response_code(503);
    exit;
}

// The shop forwarder signs the original path; keep it before any internal rewrite.
$_SERVER['RA_SIGNED_URI'] = (string) ($_SERVER['REQUEST_URI'] ?? '');

// Existing public master images bypass Laravel on its legacy public host as well.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (is_string($path) && preg_match(
    '~^/storage/repair-access/(master/[A-Za-z0-9_-]+\.(jpg|jpeg|png|webp))$~iD',
    $path, $image
)) {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit;
    }
    $base = realpath($applicationRoot.'/storage/app/public/repair-access');
    $file = $base === false ? false : realpath($base.'/'.$image[1]);
    if (!$file || $file !== $base.'/'.$image[1] || !is_file($file) || !is_readable($file)) {
        http_response_code(404);
        exit;
    }
    $types = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'];
    $expected = $types[strtolower($image[2])];
    if ((new finfo(FILEINFO_MIME_TYPE))->file($file) !== $expected) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: '.$expected);
    header('Content-Length: '.filesize($file));
    header('X-Content-Type-Options: nosniff');
    header('X-Repair-Access-Portal: staff');
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        readfile($file);
    }
    exit;
}

// Shop-owned images are served by their authenticated POS route, including on a direct origin check.
if (is_string($path) && preg_match('~^/storage/repair-access/catalogue/([1-9][0-9]*)/([a-z0-9_-]+)/([a-z0-9_-]+\.(?:jpe?g|png|webp))$~iD', $path, $asset)) {
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $_SERVER['REQUEST_URI'] = '/pos/published-catalogue/'.$asset[1].'/'.$asset[2].'/'.$asset[3].($query === '' ? '' : '?'.$query);
}

$request = Request::capture();
$response = $kernel->handle($request);
// The Laravel boundary records its customer decision on this exact request object.
$customer = defined(RaDedicatedStorefront::class.'::CUSTOMER')
    && $request->attributes->get(RaDedicatedStorefront::CUSTOMER) === true;
if ($response->headers->get('X-Repair-Access-Portal') !== ($customer ? 'storefront' : 'staff')) {
    $status = $response->getStatusCode();
    $response = new Response('Portal unavailable.', $status >= 400 ? $status : 503, ['Cache-Control' => 'no-store']);
}
$response->send();
$kernel->terminate($request, $response);
