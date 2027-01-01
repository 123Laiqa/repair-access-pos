<?php

use App\Services\BrowserAssist\EvaLedger;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || ! is_file($argv[1])) {
    exit(2);
}
config(['database.default' => 'race', 'database.connections.race' => ['driver' => 'sqlite', 'database' => $argv[1], 'busy_timeout' => 5000],
    'eva_browser.global' => EvaLedger::HOLD + 100, 'eva_browser.crm' => 100, 'eva_browser.ms' => 60000]);
$lane = $argv[3] ?? 'browser';
if ($lane !== 'browser') {
    config(['eva_browser.global' => 2 * EvaLedger::HOLD, 'eva_browser.crm' => EvaLedger::HOLD]);
}
DB::purge('race');
if ($argv[2] === 'init') {
    (require database_path('migrations/2027_01_01_130000_create_eva_browser_ledger.php'))->up();
    foreach ([1, 2] as $id) {
        $crm = $lane === 'crm' || ($lane === 'shared-shop' && $id === 2);
        EvaLedger::rows()->insert(['session_id' => $id, 'owner_id' => $id, 'ra_shop_id' => $lane === 'shared-shop' ? 1 : $id, 'approval' => Str::uuid(),
            'mode' => $crm ? 'crm' : ($id === 1 ? 'tab' : 'cloud'), 'target' => $crm ? 'tickets' : 'https://inventory.test/demo',
            'kind' => $crm ? 'summary' : 'read_page', 'phase' => 'approved']);
    }
    exit(0);
}
if ($argv[2] === 'audit') {
    echo EvaLedger::rows()->where('phase', 'reserved')->count().'/'.EvaLedger::rows()->sum('micro_usd');
    exit(0);
}
try {
    EvaLedger::locked(function () use ($argv) {
        usleep(150000);
        EvaLedger::reserve(EvaLedger::rows()->where('session_id', (int) $argv[2])->first(), ['budget' => EvaLedger::HOLD, 'ms' => 30000]);
    });
    echo 'reserved';
} catch (HttpExceptionInterface $e) {
    echo $e->getStatusCode();
}
