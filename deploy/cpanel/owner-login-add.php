<?php
// Adds a second owner login to one shop from a private file {"shop":1,"domain":"...","keeps":"existing login","email":"...","name":"..."}. Nobody knows its first password: it is set through "Forgot your password?". Sends nothing, changes no other login.
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['mail.default' => 'array', 'cache.default' => 'array', 'session.driver' => 'array']);
use App\Http\Controllers\RaAccountController as Account; use App\Models\User; use Illuminate\Support\Facades\{DB, Hash, Mail}; use Illuminate\Support\Str;
$d = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n"); $mail = strtolower(trim($d['email'] ?? '')); $shop = (int) $d['shop'];
if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) exit("FAIL: not an email\n");
$old = User::where('ra_shop_id', $shop)->where('email', $d['keeps'])->where('ra_role', 'owner')->where('ra_status', 'active')->first();
if (!$old || !DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->where('host', 'pos.'.$d['domain'])->exists()) exit("FAIL: not that shop; nothing changed\n");
if (DB::table('ra_shop_jobs')->where('ra_shop_id', $shop)->where('enabled', true)->exists()) exit("FAIL: a set job is on here and would email the new login; nothing changed\n");
if (DB::table('users')->whereRaw('lower(email) = ?', [$mail])->exists() || DB::table('ra_login_emails')->where('email', $mail)->exists()) echo "that address is already a login; nothing added\n";
else DB::transaction(function () use ($d, $mail, $shop, $old) {
    $u = User::create(['name' => $d['name'], 'email' => $mail, 'password' => Hash::make(Str::random(60)), 'ra_role' => 'owner', 'ra_shop_id' => $shop, 'ra_status' => 'active']);
    foreach (DB::table('ra_branch_user')->where('user_id', $old->id)->get() as $b) DB::table('ra_branch_user')->insert(['ra_shop_id' => $b->ra_shop_id, 'ra_branch_id' => $b->ra_branch_id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'staff.created', 'details' => json_encode(['staff_id' => $u->id, 'role' => 'owner', 'by' => 'platform', 'reason' => 'second owner login asked for by the platform owner']), 'created_at' => now(), 'updated_at' => now()]);
});
foreach (User::where('ra_shop_id', $shop)->orderBy('id')->get() as $u) echo "user $u->id | $u->ra_role $u->ra_status | $u->email | made $u->created_at | last changed $u->updated_at\n";
// "Forgot your password?" rehearsed for both: the mail stays in this process and the link is taken back.
foreach ([$mail, $d['keeps']] as $to) { DB::beginTransaction(); try { Mail::mailer('array')->getSymfonyTransport()->flush(); $r = Illuminate\Http\Request::create('/forgot-password', 'POST', ['email' => $to]); $r->setLaravelSession(app('session')->driver('array')); $app->instance('request', $r); (new Account)->sendReset($r);
    echo "forgot password for $to: ".(Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => 'one link to '.implode(',', array_map(fn ($a) => $a->getAddress(), $m->getOriginalMessage()->getTo())))->implode('; ') ?: 'NOTHING').' | opens user '.(Account::userFor($to)?->id)."\n"; } catch (Throwable $e) { echo 'rehearsal failed: '.class_basename($e).' '.mb_substr($e->getMessage(), 0, 150)."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); } }
echo 'open reset links for these logins: '.DB::table('ra_password_resets')->whereIn('user_id', User::where('ra_shop_id', $shop)->pluck('id'))->whereNull('used_at')->count()."\nLOGINADD=ok\n";
