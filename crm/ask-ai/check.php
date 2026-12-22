<?php
// After installing: draws the Ask AI pages (with the CRM's own menu around them) in memory as an active administrator and as
// another colleague. Read-only; prints states, never names or messages. "on" first switches Ask AI on (owner's request, 22 Dec).
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Setting, User};
use App\Services\AskAi;
if (($argv[2] ?? '') === 'on') Setting::put('feature.ask_ai', 'on');
if (($argv[2] ?? '') === 'key') {
    if (!preg_match('/^[a-f0-9]{64}$/D', (string) getenv('FP'))) { echo "FAIL: not a fingerprint\n"; exit(1); }
    Setting::put('ask_ai.key', getenv('FP'));
    App\Models\AuditLog::record('feature.ask_ai', null, ['key_changed' => true, 'by' => 'release tool']);
}
view()->share('errors', new Illuminate\Support\ViewErrorBag());
$app->instance('request', $r = Illuminate\Http\Request::create('https://crm.phonelabsburnley.co.uk/ask-ai'));
$r->setLaravelSession($app['session']->driver('array'));
$ok = true; $seen = [];
foreach (User::where('status', 'active')->orderBy('id')->get() as $u) {
    $admin = $u->can_('admin.users') ? 'administrator' : 'colleague';
    if (isset($seen[$admin])) continue;
    $seen[$admin] = true;
    auth()->setUser($u);
    try {
        $h = view('ask-ai.index', ['chats' => collect(), 'chat' => null, 'messages' => [], 'connected' => AskAi::connected(), 'left' => 1])->render();
        if ($admin === 'administrator') $h .= view('ask-ai.admin', ['on' => true, 'saved' => false, 'connected' => false, 'notes' => AskAi::notes()])->render();
        $good = str_contains($h, 'Ideas, plans and writing help') && (str_contains($h, '>Ask AI settings</a>') === ($admin === 'administrator'));
        echo "page for $admin: ".($good ? 'ok' : 'WRONG')."\n"; $ok = $ok && $good;
    } catch (Throwable $e) { $ok = false; echo "page for $admin: FAILED ".get_class($e).': '.substr($e->getMessage(), 0, 160)."\n"; }
}
echo 'active staff: '.User::where('status', 'active')->count().'; Ask AI on: '.(AskAi::enabled() ? 'yes' : 'no').'; AI server connected: '.(AskAi::connected() ? 'yes' : 'no').'; fingerprint saved: '.(Setting::get('ask_ai.key') ? 'yes' : 'no')."\n";
echo $ok && $seen ? "CRMPAGES=ok\n" : "CRMPAGES=FAIL\n";
