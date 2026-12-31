<?php
// Read-only: draws one customer's page with the card. Prints states only. Usage: php check.php /path/to/crm
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Client, User};
view()->share('errors', new Illuminate\Support\ViewErrorBag());
$c = Client::withoutGlobalScopes()->orderBy('id')->first(); $u = User::where('status', 'active')->orderBy('id')->get()->first(fn ($u) => $u->can_('clients.edit') && $u->can_('clients.view_all'));
$ok = false;
if ($c && $u) try {
    $app->instance('request', $r = Illuminate\Http\Request::create('/clients/'.$c->id)); $r->setLaravelSession($app['session']->driver('array')); $r->setUserResolver(fn () => $u); auth()->setUser($u);
    $h = $app->call([$app->make(App\Http\Controllers\ClientController::class), 'show'], ['client' => $c, 'r' => $r, 'request' => $r]);
    $h = $h instanceof Illuminate\View\View ? $h->render() : (string) $h; $ok = str_contains($h, 'Google and social pages') && str_contains($h, 'Save links');
} catch (Throwable $e) { echo 'page: FAILED '.get_class($e).' '.substr($e->getMessage(), 0, 160)."\n"; }
echo $ok ? "CLIENTLINKS=works\n" : "CLIENTLINKS=FAIL\n"; exit($ok ? 0 : 1);
