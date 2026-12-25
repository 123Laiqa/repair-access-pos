<?php
// Read-only. Says whether the CRM can reach Eva's training in the POS, draws the page as an administrator, and says whether the
// owner has an administrator sign-in. Prints states and a shortened email only, never names, secrets or lessons.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{PosInstallation, User};
$short = fn (string $e) => preg_replace('/^(.{2}).*?(.)@(.).*(\.[a-z.]+)$/i', '$1…$2@$3…$4', $e);
$admins = User::where('status', 'active')->orderBy('id')->get()->filter(fn ($u) => $u->can_('admin.users'));
foreach ($admins as $u) echo 'administrator: '.$short($u->email).'; roles '.implode(',', $u->roles()).'; two-step '.($u->hasMfa() ? 'set up' : 'not set up').'; last sign-in '.($u->last_login_at?->toDateString() ?? 'never')."\n";
echo 'two-step: '.(config('crm.mfa.paused') ? 'paused' : (config('crm.mfa.enforce') ? 'needed' : 'not enforced'))."\n";
echo 'POS connections in use: '.PosInstallation::where('active', true)->get()->map(fn ($i) => parse_url((string) $i->base_url, PHP_URL_HOST) ?: 'no address')->implode(', ')."\n";
if (!class_exists(App\Services\EvaTraining::class)) { echo "page: not installed\n"; exit; }
$a = App\Services\EvaTraining::call('GET');
echo "POS answer: {$a['status']}; Eva connected: ".(($a['body']['connected'] ?? false) ? 'yes' : 'no').'; lessons: '.count($a['body']['lessons'] ?? [])."\n";
view()->share('errors', new Illuminate\Support\ViewErrorBag());
$app->instance('request', $r = Illuminate\Http\Request::create('https://crm.phonelabsburnley.co.uk/eva-training'));
$r->setLaravelSession($app['session']->driver('array'));
$ok = $a['status'] === 200 && $admins->isNotEmpty();
if ($ok) {
    auth()->setUser($admins->first());
    try { $h = view('eva-training.index', ['state' => $a['body']])->render(); $ok = str_contains($h, 'Paste a lesson') && str_contains($h, '>Train Eva</a>') && str_contains($h, 'window.RaEva ='); }
    catch (Throwable $e) { $ok = false; echo 'page: FAILED '.get_class($e).': '.substr($e->getMessage(), 0, 160)."\n"; }
}
echo $ok ? "EVATRAINING=works\n" : "EVATRAINING=FAIL\n";
