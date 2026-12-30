<?php
// Read-only: who booked in the newest repairs of one shop, which shop their account belongs to, and whether two shops' records are mixed.
// Staff names only; no customer names, emails or phone numbers. Usage: wrong-name-check.php <pos folder> <shop> <other shop>
[$_, $dir, $shop, $other] = $argv; require $dir.'/vendor/autoload.php';
$app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Schema;
foreach ([$shop, $other] as $s) { echo "shop $s ".DB::table('ra_shops')->where('id', $s)->value('name')."\n";
    foreach (DB::table('users')->where('ra_shop_id', $s)->orderBy('id')->get() as $u) echo "  user {$u->id} \"{$u->name}\" role {$u->ra_role} {$u->ra_status} made ".substr($u->created_at, 0, 10).' name changed? '.substr($u->updated_at, 0, 16)."\n"; }
echo "branches: ".DB::table('ra_branches')->whereIn('ra_shop_id', [$shop, $other])->pluck('ra_shop_id', 'id')->map(fn ($s, $b) => "$b=>$s")->implode(', ')."\n";
$rows = DB::table('ra_repair_events as e')->join('ra_repairs as r', 'r.id', '=', 'e.ra_repair_id')->join('ra_branches as b', 'b.id', '=', 'r.ra_branch_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
    ->whereIn('b.ra_shop_id', [$shop, $other])->selectRaw('b.ra_shop_id shop, u.id uid, u.name, u.ra_shop_id ushop, u.ra_role, count(*) n, count(distinct r.id) repairs, max(e.created_at) last')->groupBy('b.ra_shop_id', 'u.id', 'u.name', 'u.ra_shop_id', 'u.ra_role')->get();
foreach ($rows as $r) echo "repairs of shop {$r->shop}: {$r->n} events on {$r->repairs} repairs by user ".($r->uid ?? 'none').' "'.$r->name."\" of shop ".($r->ushop ?? '-').($r->uid && (int) $r->ushop !== (int) $r->shop ? '  <<< OTHER SHOP' : '').", last {$r->last}\n";
foreach (['ra_repairs', 'ra_sales', 'ra_customers'] as $t) { if (!Schema::hasTable($t)) continue;
    if ($t !== 'ra_customers' && Schema::hasColumn($t, 'ra_customer_id') && Schema::hasColumn('ra_customers', 'ra_shop_id')) echo "$t with a customer of a different shop: ".DB::table("$t as x")->join('ra_branches as b', 'b.id', '=', 'x.ra_branch_id')->join('ra_customers as c', 'c.id', '=', 'x.ra_customer_id')->whereIn('b.ra_shop_id', [$shop, $other])->whereColumn('c.ra_shop_id', '!=', 'b.ra_shop_id')->count()."\n"; }
$shared = fn ($c) => DB::table('ra_customers as a')->join('ra_customers as z', "a.$c", '=', "z.$c")->where('a.ra_shop_id', $shop)->where('z.ra_shop_id', $other)->whereNotNull("a.$c")->where("a.$c", '!=', '')->count();
if (Schema::hasColumn('ra_customers', 'ra_shop_id')) foreach (['phone', 'email'] as $c) if (Schema::hasColumn('ra_customers', $c)) echo "customers in both shops by $c: ".$shared($c)."\n";
foreach (['ra_shop_user', 'ra_user_branches', 'ra_branch_user'] as $t) if (Schema::hasTable($t)) echo "$t rows: ".DB::table($t)->whereIn('user_id', DB::table('users')->whereIn('ra_shop_id', [$shop, $other])->pluck('id'))->count()."\n";
if (Schema::hasTable('ra_audit_logs')) foreach (DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where(fn ($q) => $q->where('action', 'like', '%profile%')->orWhere('action', 'like', '%user%')->orWhere('action', 'like', '%name%')->orWhere('action', 'like', '%staff%'))->orderByDesc('id')->limit(12)->get() as $a) echo "log {$a->created_at} {$a->action} by user {$a->actor_id}\n";
// Whose login is each of the shop's owner accounts? Emails are shown masked.
$mask = fn ($e) => $e ? substr($e, 0, 2).'…'.substr(strstr($e, '@', true), -2).strstr($e, '@') : '-';
$sh = DB::table('ra_shops')->whereIn('id', [$shop, $other])->get()->keyBy('id');
foreach ($sh as $s) echo "shop {$s->id} contact ".$mask($s->contact_email ?? '').' contact name "'.($s->contact_name ?? $s->owner_name ?? '-')."\" made ".substr($s->created_at, 0, 16)."\n";
foreach (DB::table('users')->whereIn('ra_shop_id', [$shop, $other])->orderBy('id')->get() as $u) {
    $x = []; foreach (['last_login_at', 'ra_last_login_at', 'last_seen_at'] as $c) if (isset($u->$c)) $x[] = "$c {$u->$c}";
    if (Schema::hasTable('sessions') && ($n = DB::table('sessions')->where('user_id', $u->id)->max('last_activity'))) $x[] = 'web session last used '.date('Y-m-d H:i', $n);
    if (Schema::hasTable('ra_mobile_tokens')) $x[] = 'phone sign-ins '.DB::table('ra_mobile_tokens')->where('user_id', $u->id)->count();
    if (Schema::hasTable('ra_audit_logs')) $x[] = 'log entries '.DB::table('ra_audit_logs')->where('actor_id', $u->id)->count().', first '.DB::table('ra_audit_logs')->where('actor_id', $u->id)->min('created_at').', last '.DB::table('ra_audit_logs')->where('actor_id', $u->id)->max('created_at');
    echo "  user {$u->id} login ".$mask($u->email).' same as shop contact? '.(strcasecmp($u->email, $sh[$u->ra_shop_id]->contact_email ?? '') === 0 ? 'yes' : 'no').'; '.implode('; ', $x)."\n"; }
foreach (DB::table('ra_audit_logs')->where('actor_id', DB::table('users')->where('ra_shop_id', $shop)->orderBy('id')->value('id'))->selectRaw('ra_shop_id, action, count(*) n, max(created_at) last')->groupBy('ra_shop_id', 'action')->orderByDesc('last')->limit(15)->get() as $a) echo "    first owner did {$a->action} x{$a->n} in shop {$a->ra_shop_id}, last {$a->last}\n";
