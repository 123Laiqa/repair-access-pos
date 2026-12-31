<?php
// Read-only: owner logins of the shops named in the control file, and whether the pos@ mailbox is known. No passwords, only yes/no.
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
$want = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n");
echo 'users columns: '.implode(' ', array_diff(Schema::getColumnListing('users'), ['id', 'name', 'email', 'password']))."\n";
foreach ($want as $id => $mail) {
    $s = DB::table('ra_shops')->where('id', (int) $id)->first(); if (!$s) { echo "shop $id: none\n"; continue; }
    $sites = DB::table('ra_frontend_sites')->where('ra_shop_id', $id)->pluck('host')->implode(' ');
    echo "== shop $id | $s->name | ".($s->status ?? $s->ra_status ?? '')." | sites $sites | wanted $mail | that address used by users: ".(DB::table('users')->where('email', $mail)->pluck('id')->implode(',') ?: 'none')."\n";
    foreach (DB::table('users')->where('ra_shop_id', $id)->orderBy('id')->get() as $u) echo "  user $u->id $u->ra_role $u->ra_status | $u->name | $u->email | ".implode(' ', array_map(fn ($k) => $k.'='.(is_scalar($u->$k ?? null) ? (preg_match('/secret|token|code|password|google_id/', $k) ? (preg_match('/_at$|must|change|confirmed/', $k) ? $u->$k : 'set') : $u->$k) : '-'), array_values(array_filter(array_keys((array) $u), fn ($k) => preg_match('/password_|must|mfa|two_factor|verified|last_|setup|deleted/', $k)))))."\n";
    echo '  contact email on the shop: '.($s->contact_email ?: '-').' | extra sign-in addresses: '.(DB::table('ra_login_emails')->whereIn('user_id', DB::table('users')->where('ra_shop_id', $id)->pluck('id'))->get()->map(fn ($e) => "$e->email of user $e->user_id")->implode('; ') ?: 'none')."\n";
    foreach (DB::table('users')->where('ra_shop_id', $id)->get() as $u) echo "  user $u->id made $u->created_at, last changed $u->updated_at, web sign-ins open ".DB::table('sessions')->where('user_id', $u->id)->count().', phone sign-ins '.DB::table('ra_mobile_sessions')->where('user_id', $u->id)->count().', things done in the POS '.DB::table('ra_audit_logs')->where('actor_id', $u->id)->count()."\n";
    echo '  ever signed in / set a password: '.json_encode(DB::table('ra_audit_logs')->where('ra_shop_id', $id)->where(fn ($q) => $q->where('action', 'like', '%login%')->orWhere('action', 'like', '%password%')->orWhere('action', 'like', '%signed%')->orWhere('action', 'like', '%handover%'))->selectRaw('action, count(*) n, max(created_at) last')->groupBy('action')->get())."\n";
    echo '  POS mailboxes: '.(DB::table('ra_business_mailboxes')->where('ra_shop_id', $id)->get()->map(fn ($m) => "$m->email $m->status")->implode('; ') ?: 'none').' | asked for: '.(DB::table('ra_email_provision_requests')->where('ra_shop_id', $id)->get()->map(fn ($m) => "$m->address $m->status")->implode('; ') ?: 'none')."\n";
    try { [, $d] = explode('@', $mail); $w = app(App\Services\Hosting\WhmHostingDriver::class); $acc = $w->findDomain($d); $mx = array_map(fn ($r) => $r['target'] ?? '?', @dns_get_record($d, DNS_MX) ?: []); echo '  hosting accounts with '.$d.': '.count($acc).' | '.$mail.' exists: '.(count($acc) === 1 ? (in_array($mail, $w->mailboxes((string) $acc[0]['user'], $d), true) ? 'YES' : 'no') : 'unknown').' | mail goes to '.(implode(', ', $mx) ?: 'nowhere')."\n"; } catch (Throwable $e) { echo '  hosting did not answer: '.class_basename($e)."\n"; }
}
echo "LOOK=ok\n";
