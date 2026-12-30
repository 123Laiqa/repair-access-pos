<?php
// Read-only. Says whether the CRM can reach the bank payments in the POS, how many people may answer them, and draws the page.
// Prints states and counts only: no shop, name, amount or reference. Usage: php check.php /path/to/crm
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
if (!class_exists(App\Services\BankPayments::class)) { echo "page: not installed\n"; exit(1); }
$may = User::where('status', 'active')->orderBy('id')->get()->filter(fn ($u) => $u->can_('finance.manage') || $u->can_('finance.authorise'));
echo 'people who can answer payments: '.$may->count()."\n";
$a = App\Services\BankPayments::call('GET');
echo 'POS answer: '.($a?->status() ?? 'none').'; waiting: '.count($a?->json('waiting') ?? [])."\n"; // 404: RA_BANK_TRANSFER_CRM is off in the POS
view()->share('errors', new Illuminate\Support\ViewErrorBag());
$app->instance('request', $r = Illuminate\Http\Request::create('/bank-payments'));
$r->setLaravelSession($app['session']->driver('array'));
$ok = $a?->status() === 200 && $may->isNotEmpty();
if ($ok) {
    auth()->setUser($may->first());
    try { $h = view('bank-payments.index', ['data' => $a->json(), 'done' => false])->render(); $ok = str_contains($h, '>Bank payments</a>') && str_contains($h, 'Answered'); }
    catch (Throwable $e) { $ok = false; echo 'page: FAILED '.get_class($e)."\n"; }
}
echo $ok ? "BANKPAYMENTS=works\n" : "BANKPAYMENTS=FAIL\n";
exit($ok ? 0 : 1);
