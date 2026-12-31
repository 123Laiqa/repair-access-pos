<?php
// Read-only: did a website chat reach a shop's Live Chat? Control file {"shop":1,"name":"TEST","since":"2026-12-31 03:00:00"}. Prints only chats under that name; changes nothing.
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User; use App\Services\RaLiveChat; use Illuminate\Support\Facades\DB;
$d = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n"); $shop = (int) $d['shop'];
$all = DB::table('ra_live_chat_threads')->where('ra_shop_id', $shop)->where('created_at', '>=', $d['since'])->orderBy('id')->get();
echo 'chats at the shop since then: '.count($all).', at every shop: '.DB::table('ra_live_chat_threads')->where('created_at', '>=', $d['since'])->count()."\n";
foreach (DB::table('ra_live_chat_threads')->where('visitor_name', $d['name'])->where('created_at', '>=', $d['since'])->get() as $t) {
    echo "chat $t->id | shop $t->ra_shop_id branch $t->ra_branch_id | from $t->origin_host | $t->status, $t->mode, waiting $t->waiting, unread $t->staff_unread | made $t->created_at UTC\n";
    foreach (DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->orderBy('id')->get() as $m) echo "   $m->created_at $m->sender: ".($m->sender === 'visitor' ? mb_substr($m->body, 0, 60) : '('.mb_strlen($m->body).' characters)')."\n";
}
foreach (User::where('ra_shop_id', $shop)->where('ra_status', 'active')->get() as $u) echo "login $u->id $u->ra_role: may read chats ".(RaLiveChat::staff($u) ? 'yes' : 'no').', sees '.($all->isEmpty() ? '-' : (RaLiveChat::staff($u) ? app(RaLiveChat::class)->inbox($u)->where('visitor_name', $d['name'])->pluck('id')->implode(',') : '') ?: 'none').', counter '.RaLiveChat::unreadCount($u)."\n";
$s = DB::table('ra_live_chat_settings')->where('ra_shop_id', $shop)->first(); echo 'chat on for the shop: '.($s && $s->enabled ? 'yes' : 'no').", chat on at all: ".(RaLiveChat::enabled() ? 'yes' : 'no')."\nCHATFIND=ok\n";
