<?php
// Signs in as the new owner login from the private file, with a password that exists only inside one database step, presses "Set up later" at each sign-in, and takes everything back. Sends nothing; prints yes/no only.
[$_, $dir, $json] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class); $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['mail.default' => 'array', 'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'null']);
use App\Models\User; use App\Services\RaMfaSkips; use Illuminate\Support\Facades\{Auth, DB, Http, Mail}; Http::fake(fn () => Http::response('', 503)); Mail::fake();
$d = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no file\n"); $mail = strtolower(trim($d['email'])); $host = (string) config('ra_portals.staff_host') ?: 'localhost';
$u = User::where('email', $mail)->where('ra_shop_id', (int) $d['shop'])->where('ra_role', 'owner')->first() ?: exit("FAIL: no such login\n"); $skips = app(RaMfaSkips::class);
$was = fn () => [DB::table('users')->where('ra_shop_id', $u->ra_shop_id)->orderBy('id')->get(['id', 'password', 'updated_at'])->toJson(), DB::table('ra_mfa_skips')->count(), DB::table('ra_audit_logs')->where('ra_shop_id', $u->ra_shop_id)->where('actor_id', $u->id)->count()]; $before = $was();
echo "skips left now: ".$skips->left($u).', two-step asked for on this system: '.(config('ra_identity.mfa_enforce') ? 'yes' : 'NO').', for this login: '.($u->mfaRequired() ? 'yes' : 'NO').', set-up window: '.(app(App\Services\RaMfaDeferral::class)->active($u) ? 'yes' : 'no').', exempt: '.(App\Services\RaSignInMemory::stagingExempt($u) ? 'YES' : 'no')."\n"; $pw = bin2hex(random_bytes(12)); $bad = 0;
DB::beginTransaction();
try {
    DB::table('users')->where('id', $u->id)->update(['password' => bcrypt($pw)]); $s = app('session')->driver('array');
    $go = function (string $m, string $p, array $f = []) use ($kernel, $app, $host, $s) { $app['auth']->forgetGuards(); $s->setId(null); if (!$s->isStarted()) $s->start();
        $r = Illuminate\Http\Request::create("https://$host$p", $m, $f + ($m === 'POST' ? ['_token' => $s->token()] : [])); $x = $kernel->handle($r); return [$x->getStatusCode(), (string) parse_url((string) $x->headers->get('Location'), PHP_URL_PATH), (string) $x->getContent()]; };
    for ($i = 1; $i <= 4; $i++) {
        $s->flush(); $s->setId(null); $s->start(); if ($s->has(Auth::guard("web")->getName())) throw new RuntimeException("not a fresh sign-in"); [$c, $to] = $go('POST', '/login', ['email' => $mail, 'password' => $pw]); $in = $s->has(Auth::guard('web')->getName());
        [$c2, $to2, $h1] = $go('GET', '/pos'); [$c3, , $h] = $go('GET', route('ra.mfa.setup', [], false)); $left = $skips->left($u->fresh());
        $post = $left ? $go('POST', route($argv[3] ?? 'ra.mfa.later', [], false)) : null; [$c4, $to4, $h4] = $go('GET', '/pos'); $ti = fn ($h) => preg_match('/<title>([^<]*)/', $h, $t) ? trim(explode('|', html_entity_decode($t[1]))[0]) : '-';
        echo "sign-in $i: password ".($in ? 'accepted' : 'REFUSED').", first page $c2 $to2, set-up page $c3, skips left before $left".($post ? ", skip pressed {$post[0]} {$post[1]}" : ', no skip to press').", POS then $c4 $to4, titles: ".$ti($h1).' / '.$ti($h).' / '.$ti($h4)."\n"; if (!$in) $bad++;
    }
} catch (Throwable $e) { $bad++; echo 'stopped: '.class_basename($e).' '.mb_substr($e->getMessage(), 0, 160).' '.basename($e->getFile()).':'.$e->getLine()."\n"; } finally { while (DB::transactionLevel()) DB::rollBack(); }
echo 'everything as before: '.($was() === $before ? 'yes' : 'NO').', skips left now: '.$skips->left($u->fresh())."\nLOGINTRY=".($bad ? 'look' : 'ok')."\n";
