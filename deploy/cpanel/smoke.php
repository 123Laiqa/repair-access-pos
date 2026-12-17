<?php

// Smoke check: boots the Laravel app in the given folder and asks it for a few pages, without going
// through the web server. Prints "<status> <host><path>" per page. Usage: php smoke.php APP_DIR host|/path ...

$base = $argv[1];
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

foreach (array_slice($argv, 2) as $target) {
    [$host, $path] = explode('|', $target, 2);
    $request = Illuminate\Http\Request::create('https://'.$host.$path, 'GET');
    try {
        $response = $kernel->handle($request);
        echo $response->getStatusCode().' '.$host.$path."\n";
        $kernel->terminate($request, $response);
    } catch (Throwable $e) {
        echo 'EXC '.$host.$path.' '.get_class($e).': '.substr($e->getMessage(), 0, 200)."\n";
    }
}
