<?php
// The typed Repair Agent chat with Google for real, as the test shop's owner (shop 24). Everything is taken back in the same step; the live switch is not touched.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User; use App\Services\AgentChat\{RaAgentChat as Chat, RaAgentTyped as Typed}; use Illuminate\Support\Facades\{Auth, DB};
echo 'live switch: ['.config('ra_agent_typed.shops')."]\n";
foreach ([44, 24, 3, 19, 23] as $id) if ($o = User::where('ra_shop_id', $id)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first())
    echo "shop $id: typed jobs ".(Typed::on($o) ? 'ON' : 'off').', Eva works pages '.(App\Services\AgentPro\EvaHands::on($o) ? 'yes' : 'no').', AI chat page '.(Chat::for($o) ? 'yes' : 'no')."\n";
if (($argv[2] ?? '') !== 'ask') exit;
config(['cache.default' => 'array', 'ra_agent_typed.shops' => '24']);
$u = User::where('ra_shop_id', 24)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->first(); Auth::login($u);
foreach (['open inventory', 'hw much is iphone 13 scren', 'book a repair for iphone 13 screen, walk in', 'add nokia 3310 battery repair at 25 and 4 in stock'] as $say) {
    DB::beginTransaction(); $at = microtime(true);
    try {
        [$t, $go, $do] = Chat::send($u, null, $say, bin2hex(random_bytes(12))) + [2 => null];
        $last = DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->orderByDesc('id')->first();
        echo "\n> $say\n  page: ".($go ?? '-').' | next: '.mb_substr(json_encode(array_map(fn ($c) => [$c['n'], $c['a']], $do['calls'] ?? []), JSON_UNESCAPED_SLASHES), 0, 300)."\n  says: ".($last && $last->sender !== 'shop' ? mb_substr($last->body, 0, 400) : '(waits for the page)').' | '.round(microtime(true) - $at, 1)."s\n";
    } catch (Throwable $e) { echo "\n> $say\n  FAILED ".get_class($e).' '.mb_substr($e->getMessage(), 0, 200)."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
}
