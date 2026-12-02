<?php
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

// Only the pilot's account endpoints enter Laravel through this storefront.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$methods = ['session' => 'GET', 'history' => 'GET', 'code' => 'POST',
            'verify' => 'POST', 'claim' => 'POST', 'settings' => 'POST', 'logout' => 'POST'];
if (!is_string($path) || !preg_match('~^/storefront/account/([a-z]+)$~D', $path, $match)
    || ($methods[$match[1]] ?? null) !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
    http_response_code(404);
    exit;
}

$root = '/home/phonelabs/repair-access';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$request = Request::capture();
$app->instance('request', $request);
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
// The customer account belongs to the shop that owns this website's domain.
if (!\App\Support\StorefrontTenant::resolveHost($_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(404);
    exit;
}
require_once $root.'/app/Http/Controllers/StorefrontAccountController.php';
\Illuminate\Support\Facades\Route::middleware('web')->group($root.'/routes/storefront-account.php');
config(['session.cookie' => 'ra_pilot_retail', 'session.domain' => null,
        'session.path' => '/storefront/account', 'session.secure' => true,
        'session.http_only' => true, 'session.same_site' => 'lax']);
$response = $kernel->handle($request);
$response->headers->set('Cache-Control', 'private, no-store');
$response->send();
$kernel->terminate($request, $response);
