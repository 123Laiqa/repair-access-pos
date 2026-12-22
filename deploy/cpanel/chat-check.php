<?php
// Read-only unless "test" is given: who answers the Repair Agent chat, and has the AI worker on the VPS ever collected anything?
// Prints counts, times and states; never a message or a key. "test" sends two messages as the ZZ test shop only, then closes them.
// Usage: php chat-check.php /path/to/app [test]
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaSupportChat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$yn = fn ($b) => $b ? 'yes' : 'no';
echo 'support chat on: '.$yn(RaSupportChat::enabled()).'; team online now: '.$yn(RaSupportChat::teamOnline())."\n";
foreach (DB::table('ra_support_chat_threads as t')->join('ra_shops as s', 's.id', '=', 't.ra_shop_id')->orderBy('t.id')->get(['t.id', 's.id as shop', 't.status', 't.support_unread', 't.created_at', 't.last_message_at']) as $t) {
    $by = DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->selectRaw('sender, count(*) n')->groupBy('sender')->pluck('n', 'sender')->all();
    echo "  thread {$t->id} shop {$t->shop} {$t->status} unread by support {$t->support_unread} last {$t->last_message_at} ".json_encode($by)."\n";
}
echo 'AI feature chat: shops '.preg_replace('/[^0-9,*]/', '', (string) config('ra_ai_feature_chat.shops')).'; worker key set: '.$yn(preg_match('/^[a-f0-9]{64}$/', (string) config('ra_ai_feature_chat.worker_verifier')))."\n";
if (Schema::hasTable('ra_ai_feature_requests')) foreach (DB::table('ra_ai_feature_requests')->orderByDesc('created_at')->limit(15)->get(['ra_shop_id', 'status', 'run_id', 'created_at', 'updated_at', 'expires_at']) as $j) {
    echo "  request shop {$j->ra_shop_id} {$j->status} collected by worker: ".$yn($j->run_id)." asked {$j->created_at} last change {$j->updated_at}\n";
}
echo 'website chat AI allowed: '.$yn(config('ra_live_chat.ai_available')).'; worker key set: '.$yn(strlen((string) config('ra_live_chat.ai_worker_token')) >= 32)."\n";
if (($argv[2] ?? '') !== 'test') { echo "Nothing was changed.\n"; exit; }

$u = App\Models\User::query()->where('ra_shop_id', 24)->where('ra_role', 'owner')->where('ra_status', 'active')->first();
$shop = DB::table('ra_shops')->where('id', 24)->value('name');
if (!$u || !str_starts_with((string) $shop, 'ZZ')) { echo "FAIL: shop 24 is not the ZZ test shop; nothing sent\n"; exit(1); }
$chat = app(RaSupportChat::class);
if ($chat->current($u)) { echo "FAIL: the test shop already has an open chat; nothing sent\n"; exit(1); }
foreach (['hi', 'How do I book a repair?'] as $q) {
    $from = microtime(true);
    [$t] = $chat->shopMessage($u, $q, bin2hex(random_bytes(16)));
    $m = $chat->messages($t); $last = end($m);
    echo "asked: $q\nanswered in ".round((microtime(true) - $from) * 1000)." ms by {$last['label']}: {$last['body']}\n---\n";
}
$chat->close(null, (int) $t->id);
echo "test chat closed\n";
