<?php
// New typed chat code from a private copy ($argv[1]), as the test shop's owner (shop 24), with Google for real. Every change is taken back.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User; use App\Services\AgentChat\{RaAgentChat as Chat, RaAgentTyped as Typed}; use Illuminate\Support\Facades\{Auth, DB};
config(['cache.default' => 'array', 'ra_agent_typed.shops' => '24']);
$u = User::where('ra_shop_id', 24)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first(); Auth::login($u);
$last = fn ($t) => DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->orderByDesc('id')->first();
$cable = DB::table('ra_products')->where('ra_shop_id', 24)->where('is_active', 1)->where('serialized', 0)->where('sku', 'not like', 'RA-%')->where('name', 'like', '%cable%')->orderBy('id')->value('name');
echo 'cable in the test shop: '.($cable ? 'yes' : 'no')."\n";
foreach ([['i want to add iphone 15 and 15 pro lcd repair prices and stock', '15 is 120 and pro 180, got 5 of each', 'yes'], [$cable ? "sell a $cable cash" : 'sell a usb c cable cash']] as $talk) {
    echo "\n"; $id = null; DB::beginTransaction();
    try {
        foreach ($talk as $say) {
            $at = microtime(true); [$t, $go, $do] = Chat::send($u, $id, $say, bin2hex(random_bytes(12))) + [2 => null]; $id = $t->id; $m = $last($t);
            echo "> $say\n  page: ".($go ?? '-').' | next: '.mb_substr(json_encode(array_map(fn ($c) => [$c['n'], $c['a']], $do['calls'] ?? []), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 0, 300)."\n  says: ".($m && $m->sender !== 'shop' ? mb_substr($m->body, 0, 600) : '(waits for the page)').' | '.round(microtime(true) - $at, 1)."s\n";
        }
        if (count($talk) > 1) foreach (DB::table('ra_audit_logs')->where('ra_shop_id', 24)->orderByDesc('id')->limit(4)->pluck('action') as $x) echo "  written down: $x\n";
    } catch (Throwable $e) { echo '  FAILED '.get_class($e).' '.mb_substr($e->getMessage(), 0, 200)."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
}
