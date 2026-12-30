<?php
// Read-only: owner logins of the shops named in the control file, and whether the pos@ mailbox is known. No passwords, only yes/no.
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
$want = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n");
echo 'users columns: '.implode(' ', array_diff(Schema::getColumnListing('users'), ['id', 'name', 'email', 'password']))."\n";
foreach ($want as $id => $mail) {
    $s = DB::table('ra_shops')->where('id', (int) $id)->first(); if (!$s) { echo "shop $id: none\n"; continue; }
    $sites = DB::table('ra_frontend_sites')->where('ra_shop_id', $id)->pluck('hostname')->implode(' ');
    echo "== shop $id | $s->name | ".($s->status ?? $s->ra_status ?? '')." | sites $sites | wanted $mail | that address used by users: ".(DB::table('users')->where('email', $mail)->pluck('id')->implode(',') ?: 'none')."\n";
    foreach (DB::table('users')->where('ra_shop_id', $id)->orderBy('id')->get() as $u) echo "  user $u->id $u->ra_role $u->ra_status | $u->name | $u->email | ".implode(' ', array_map(fn ($k) => $k.'='.(is_scalar($u->$k ?? null) ? (preg_match('/secret|token|code|password|google_id/', $k) ? (preg_match('/_at$|must|change|confirmed/', $k) ? $u->$k : 'set') : $u->$k) : '-'), array_values(array_filter(array_keys((array) $u), fn ($k) => preg_match('/password_|must|mfa|two_factor|verified|last_|setup|deleted/', $k)))))."\n";
    foreach (['ra_mailboxes', 'ra_business_email_mailboxes', 'ra_email_accounts', 'ra_shop_mailboxes'] as $t) if (Schema::hasTable($t)) echo "  $t: ".DB::table($t)->where('ra_shop_id', $id)->get()->map(fn ($m) => ($m->email ?? $m->address ?? '?').' '.($m->status ?? ''))->implode('; ')."\n";
}
echo "LOOK=ok\n";
