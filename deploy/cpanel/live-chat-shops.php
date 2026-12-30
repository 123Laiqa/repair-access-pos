<?php
// Website chat for named shops: look at it, or switch ONLY the "Show the chat button" tick on or off. Eva's choice, AI replies,
// messages and hours are never written. Shop ids come from a one-line, comma-separated control file.
// Usage: php live-chat-shops.php <app> <file> [on|off]. Without on/off nothing is changed. Prints shop names, addresses and settings only.
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\{RaLiveChat, RaLiveChatEva};
use Illuminate\Support\Facades\DB;
$to = $argv[3] ?? '';
if (!in_array($to, ['', 'on', 'off'], true)) exit("FAIL: the third word is on, off or nothing\n");
$line = is_file($argv[2]) ? trim((string) file_get_contents($argv[2])) : '';
if (!preg_match('/^\d+( *, *\d+)*$/D', $line)) exit("FAIL: the control file needs one line of shop ids, for example 21,27; nothing changed\n");
$ids = array_values(array_unique(array_map('intval', explode(',', $line))));
$shops = DB::table('ra_shops')->whereIn('id', $ids)->where('status', 'approved')->pluck('name', 'id');
if ($missing = array_diff($ids, $shops->keys()->map(fn ($i) => (int) $i)->all())) exit('FAIL: not an approved shop: '.implode(',', $missing)."; nothing changed\n");
if ($to === 'on' && !RaLiveChat::enabled()) exit("FAIL: live chat is off for the whole server (RA_LIVE_CHAT_ENABLED); nothing changed\n");
$testOnly = (bool) config('ra_live_chat.test_addresses_only');
echo 'server switch: '.(RaLiveChat::enabled() ? 'on' : 'OFF').' | shown on test addresses only: '.($testOnly ? 'yes' : 'NO')."\n";
$changed = [];
foreach ($ids as $id) {
    $sites = DB::table('ra_frontend_sites')->where('ra_shop_id', $id)->where('status', 'active')->where('storefront_enabled', 1)->get(['host', 'preview_only']);
    $domains = DB::table('ra_storefront_domains')->where('ra_shop_id', $id)->pluck('domain');
    $test = $sites->filter(fn ($s) => str_starts_with($s->host, 'testweb'));
    $main = $sites->reject(fn ($s) => str_starts_with($s->host, 'testweb') || str_starts_with($s->host, 'pos.'))->pluck('host')->merge($domains->reject(fn ($d) => str_starts_with($d, 'testweb')))->unique();
    $s = RaLiveChat::settings($id); $eva = RaLiveChatEva::settings($id);
    echo "$id {$shops[$id]}\n";
    echo '   test website: '.($test->map(fn ($x) => $x->host.($x->preview_only ? ' (preview only: no chat)' : ''))->implode(', ') ?: 'NONE connected to the POS')."\n";
    echo '   main website on the POS: '.($main->implode(', ') ?: 'none').($main->isNotEmpty() && !$testOnly ? ' - CHAT WOULD SHOW THERE TOO' : '')."\n";
    echo '   chat button: '.($s->enabled ? 'on' : 'off').' | Eva replies: '.['off' => 'no', 'ask' => 'ask us first', 'auto' => 'by herself ('.implode(', ', $eva->topics).')'][$eva->mode]
        .' | AI replies: '.($s->ai_replies_enabled ? 'on' : 'off')."\n";
    if ($to === '' || $s->enabled === ($to === 'on')) continue;
    DB::transaction(function () use ($id, $to) {
        $row = DB::table('ra_live_chat_settings')->where('ra_shop_id', $id);
        if ($row->exists()) $row->update(['enabled' => $to === 'on', 'updated_at' => now()]);
        else DB::table('ra_live_chat_settings')->insert(['ra_shop_id' => $id, 'enabled' => $to === 'on', 'ai_channels' => json_encode(RaLiveChat::CHANNELS), 'created_at' => now(), 'updated_at' => now()]);
        RaLiveChat::audit($id, null, null, 'chat_switched_'.$to, ['by' => 'release tool']);
    });
    $changed[] = $id;
    echo "   now: chat button $to\n";
}
echo $to === '' ? "LOOK only; nothing changed\n" : ($changed ? "DONE. Changed: ".implode(',', $changed).'. To undo, run '.($to === 'on' ? 'off' : 'on')." with only these ids.\n" : "DONE. Nothing needed changing.\n");
