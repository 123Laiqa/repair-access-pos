<?php
// Read-only: the Repair Agent page at one shop's own address, as its owner gets it. Prints yes/no only. Taken back afterwards.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['cache.default' => 'array', 'session.driver' => 'array']);
use App\Models\User; use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth, DB};
$staff = (string) config('ra_portals.staff_host');
foreach ([[$staff, 24], [$staff, 44], [$staff, 3], ['pos.houseofrepairs.co.uk', 44]] as [$host, $shop]) {
    $u = User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first(); DB::beginTransaction();
    try {
        $get = function (string $path) use ($host, $u, $kernel) { Auth::guard('web')->setUser($u); $r = Request::create("https://$host$path"); $s = app('session')->driver('array'); $s->start(); $s->put('ra_mfa_passed', $u->id); $r->setLaravelSession($s); return $kernel->handle($r); };
        $x = $get('/pos/agent'); $h = (string) $x->getContent();
        $boot = preg_match('/id="ra-chat-boot">(.*?)<\/script>/s', $h, $m) ? json_decode($m[1], true) : null;
        echo "shop $shop at $host | page {$x->getStatusCode()} ".($x->headers->get('Location') ? 'to '.parse_url($x->headers->get('Location'), PHP_URL_PATH) : '').' | typed jobs '.(!empty($boot['typed']) ? 'YES' : 'no').' | trial line '.json_encode($boot['trial'] ?? null, JSON_UNESCAPED_UNICODE).' | helper loaded '.(str_contains($h, 'ra-eva-hands.js') ? 'yes' : 'no');
        $p = $get('/pos/inventory'); echo ' | Inventory '.$p->getStatusCode().' may show beside the chat: '.(in_array(strtoupper((string) $p->headers->get('X-Frame-Options')), ['', 'SAMEORIGIN'], true) && !str_contains((string) $p->headers->get('Content-Security-Policy'), "frame-ancestors 'none'") ? 'yes' : 'NO')."\n";
    } catch (Throwable $e) { echo "$host | FAILED ".get_class($e).' '.mb_substr($e->getMessage(), 0, 150)."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
}
foreach (['ra-agent.js' => 'carry(j)', 'ra-eva-hands.js' => 'booking_customer'] as $f => $w) echo "$f live: ".(str_contains((string) @file_get_contents($argv[1]."/public/js/$f"), $w) ? 'yes' : 'NO')."\n";
