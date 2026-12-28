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
if (($argv[2] ?? '') === 'answer') {
    // A made-up how-to answer for the ZZ test shop, through the live code. Everything is rolled back; the real chat worker's key is not used or read.
    $u = App\Models\User::query()->where('ra_shop_id', 24)->where('ra_role', 'owner')->where('ra_status', 'active')->first();
    if (!$u || !str_starts_with((string) DB::table('ra_shops')->where('id', 24)->value('name'), 'ZZ')) { echo "FAIL: shop 24 is not the ZZ test shop\n"; exit(1); }
    $C = App\Http\Controllers\RaAiFeatureChatController::class; $c = app($C); $prefs = app(App\Services\RaFeaturePreferences::class);
    $on = DB::table('ra_shops')->where('status', 'approved')->pluck('id'); echo 'shops that have this chat: '.$on->filter(fn ($i) => $C::isEnrolled((int) $i))->count().' of '.$on->count()."\n";
    $was = [DB::table('ra_ai_feature_requests')->count(), json_encode(App\Support\RaShopFeatures::states(24))];
    config(['ra_ai_feature_chat.shops' => '24', 'ra_ai_feature_chat.worker_verifier' => hash('sha256', $key = bin2hex(random_bytes(16)))]);
    $bad = 0; $say = function (string $what, bool $ok) use (&$bad) { echo ($ok ? 'ok   ' : 'FAIL ').$what."\n"; $bad += $ok ? 0 : 1; };
    $req = function (array $d) use ($u, $key) { $r = Illuminate\Http\Request::create('/', 'POST', $d); $r->headers->set('Accept', 'application/json'); $r->headers->set('Authorization', 'Bearer '.$key); $r->setUserResolver(fn () => $u); return $r; };
    $no = function (callable $f) { try { $f(); return 0; } catch (Illuminate\Validation\ValidationException $e) { return 422; } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); } };
    DB::beginTransaction();
    try {
        auth()->setUser($u); $run = (string) Illuminate\Support\Str::uuid(); $text = "Open Book Repair.\nPick the <b>model</b>.";
        $id = $c->submit($req(['message' => 'How do I book a repair?']))->getData(true)['id'];
        $say('a question is taken and handed over', ($c->claim($req(['run_id' => $run]))->getData(true)['id'] ?? '') === $id);
        $say('an answer that carries a feature change is refused', $no(fn () => $c->finish($req(['run_id' => $run, 'intent' => 'answer', 'text' => 'x', 'features' => [['key' => array_key_first(App\Support\RaShopFeatures::DEFINITIONS), 'enabled' => true]]]), $id, $prefs)) === 422);
        $say('an answer with no words is refused', $no(fn () => $c->finish($req(['run_id' => $run, 'intent' => 'answer', 'features' => []]), $id, $prefs)) === 422);
        $c->finish($req(['run_id' => $run, 'intent' => 'answer', 'text' => $text, 'features' => []]), $id, $prefs);
        $say('the owner gets the answer in plain words', $c->status($req([]), $id)->getData(true) === ['status' => 'answer', 'text' => $text]);
        $say('an answer can not be applied', $no(fn () => $c->apply($req([]), $id, $prefs)) === 409);
        $page = (string) file_get_contents(resource_path('views/ra/features/ai-chat.blade.php'));
        $say('the live page shows answers and the new label', str_contains($page, "data.status === 'answer'") && str_contains($page, 'Ask how to do something'));
    } finally { DB::rollBack(); }
    $say('nothing left behind, features unchanged', $was === [DB::table('ra_ai_feature_requests')->count(), json_encode(App\Support\RaShopFeatures::states(24))]);
    echo $bad ? "NOT ALL OK\n" : "ALL OK\n"; exit($bad ? 1 : 0);
}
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
