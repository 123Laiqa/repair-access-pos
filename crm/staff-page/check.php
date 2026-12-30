<?php
// Tries the staff page on this CRM inside a transaction that is always undone. The mail server is faked and nothing is emailed. Prints yes/no only.
$crm = $argv[1]; require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{AuditLog, User};
use App\Services\SignInEmail;
use Illuminate\Support\Facades\{Auth, Cache, DB, Hash, Http, Notification};
config(['session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync', 'cache.default' => 'array', 'crm.mfa.paused' => true]);
Notification::fake(); $asked = []; $answer = 200;
Http::fake(function ($q) use (&$asked, &$answer) { $asked[] = [parse_url($q->url(), PHP_URL_PATH), $q->data()['name'], $q->hasHeader('X-RA-Signature')]; return Http::response($answer === 200 ? ['address' => 'x'] : ['message' => 'That mailbox already exists.'], $answer); });
$k = $app->make(Illuminate\Contracts\Http\Kernel::class);
foreach ([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, Illuminate\Routing\Middleware\ThrottleRequests::class] as $c) $app->bind($c, fn () => new class { public function handle($r, $n) { return $n($r); } });
$bad = 0; $say = function (string $w, bool $ok) use (&$bad) { echo ($ok ? 'ok    ' : 'WRONG ').$w."\n"; $bad += !$ok; };
$go = function (?User $u, string $m, string $path, array $d = []) use ($app, $k) { $app['session']->driver()->flush(); $app['auth']->forgetGuards(); if ($u) Auth::login($u->fresh()); return $k->handle(Illuminate\Http\Request::create($path, $m, $d)); };
$pw = fn (string $p) => ['password' => $p, 'password_confirmation' => $p];
DB::beginTransaction();
try {
    $mk = function (string $n, array $roles) { $u = User::create(['name' => $n, 'email' => 'check-'.strtolower($n).'@example.test', 'password' => 'Start-pass-12345', 'status' => 'active']); foreach ($roles as $r) $u->roleRows()->create(['role' => $r]); return $u->fresh(); };
    $boss = $mk('Boss', ['owner']); $other = $mk('Other', ['owner']); $sam = $mk('Sam', ['designer']); $S = "/admin/staff/{$sam->id}";
    foreach (['GET' => '', 'POST' => '/password'] as $m => $p) $say("staff without the right are refused $m", $go($sam, $m, $S.$p, $pw('Newer-pass-12345'))->getStatusCode() === 403);
    $h = $go($boss, 'GET', '/admin/users'); $say('the staff list opens and links to each person', $h->getStatusCode() === 200 && str_contains($h->getContent(), $S.'"') && str_contains($h->getContent(), 'Create mailbox and login'));
    $h = $go($boss, 'GET', $S); $say('a person opens', $h->getStatusCode() === 200 && str_contains($h->getContent(), 'Email a reset link') && str_contains($h->getContent(), 'Create a mailbox'));
    $go($boss, 'PUT', "/admin/users/{$sam->id}", ['roles' => ['finance']]); $say('their permissions are saved', $sam->fresh()->roles() === ['finance']);
    $go($boss, 'POST', "$S/reset-link"); $say('a reset link goes to their main address', Notification::sent($sam, Illuminate\Auth\Notifications\ResetPassword::class)->count() === 1);
    $go($boss, 'POST', "$S/password", $pw('Newer-pass-12345')); $say('a new password is saved', Hash::check('Newer-pass-12345', $sam->fresh()->password));
    $go($boss, 'POST', "$S/password", $pw('weak')); $say('a weak password is refused', Hash::check('Newer-pass-12345', $sam->fresh()->password));
    $go($boss, 'POST', "$S/emails", ['email' => 'Second-Sam@example.test']); $say('a second address is added', array_values(SignInEmail::others($sam)) === ['second-sam@example.test']);
    $go(null, 'POST', '/login', ['email' => 'second-sam@example.test', 'password' => 'Newer-pass-12345']); $say('and opens the same account', Auth::id() === $sam->id);
    $go(null, 'POST', '/login', ['email' => $sam->email, 'password' => 'Newer-pass-12345']); $say('as the main one does', Auth::id() === $sam->id);
    $go(null, 'POST', '/login', ['email' => 'second-sam@example.test', 'password' => 'Wrong-pass-12345']); $say('a wrong password opens nothing', Auth::id() === null);
    $sam->update(['status' => 'suspended']); $go(null, 'POST', '/login', ['email' => 'second-sam@example.test', 'password' => 'Newer-pass-12345']); $say('a suspended person can\'t use it', Auth::id() === null); $sam->update(['status' => 'active']);
    Notification::fake(); $app->instance('auth.password', new Illuminate\Auth\Passwords\PasswordBrokerManager($app)); DB::table('password_reset_tokens')->where('email', $sam->email)->delete(); Illuminate\Support\Facades\Password::clearResolvedInstances();
    $go(null, 'POST', '/forgot-password', ['email' => 'second-sam@example.test']); $say('a forgotten password typed with the second address reaches the main one', Notification::sent($sam, Illuminate\Auth\Notifications\ResetPassword::class)->count() === 1);
    foreach ([$boss->email, 'second-sam@example.test'] as $e) $go($boss, 'POST', "$S/emails", ['email' => $e]); $say('an address in use can\'t be added', count(SignInEmail::others($sam)) === 1);
    $go($boss, 'POST', '/admin/users', ['name' => 'Copy', 'email' => 'second-sam@example.test']); $say('nor given to a new person', !User::where('name', 'Copy')->exists());
    $go($boss, 'POST', '/admin/staff', ['name' => 'Dana', 'mailbox' => 'dana.check', 'roles' => ['designer']] + $pw('Newer-pass-12345')); $d = User::where('email', 'dana.check@repairagent.uk')->first();
    $say('a mailbox and login are made together', $d?->roles() === ['designer'] && $asked === [['/api/v1/staff-mailboxes', 'dana.check', true]]);
    $h = $go($boss, 'GET', "/admin/staff/{$d->id}")->getContent(); $say('their page shows the mailbox', str_contains($h, 'Set a new mailbox password'));
    $go($boss, 'POST', "/admin/staff/{$d->id}/mailbox", ['what' => 'password', 'mailbox' => 'dana.check'] + $pw('Newer-pass-54321')); $say('a new mailbox password is passed on', end($asked)[0] === '/api/v1/staff-mailboxes/password');
    $n = count($asked); $go($boss, 'POST', "/admin/staff/{$d->id}/mailbox", ['what' => 'password', 'mailbox' => 'someone'] + $pw('Newer-pass-54321')); $say('but never for someone else\'s mailbox', count($asked) === $n);
    $answer = 409; $go($boss, 'POST', '/admin/staff', ['name' => 'Eve', 'mailbox' => 'eve.check'] + $pw('Newer-pass-12345')); $say('no login is made when the mailbox can\'t be', !User::where('name', 'Eve')->exists()); $answer = 200;
    $go($boss, 'POST', "$S/mailbox", ['what' => 'new', 'mailbox' => 'sam.check'] + $pw('Newer-pass-12345')); $say('a mailbox for someone already here opens their CRM too', SignInEmail::main('sam.check@repairagent.uk') === $sam->email);
    $say('one owner can\'t change another\'s sign-in', $go($boss, 'POST', "/admin/staff/{$other->id}/password", $pw('Newer-pass-12345'))->getStatusCode() === 403 && $go($boss, 'POST', "/admin/staff/{$other->id}/emails", ['email' => 'q@example.test'])->getStatusCode() === 403);
    $say('no password is in the log', !AuditLog::latest('id')->limit(40)->get()->contains(fn ($a) => str_contains(json_encode($a->changes), 'pass-')));
} catch (Throwable $e) { $bad++; echo 'WRONG '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 200).' '.basename($e->getFile()).':'.$e->getLine()."\n"; }
while (DB::transactionLevel()) DB::rollBack();
echo 'STAFFPAGE='.($bad ? 'broken' : 'works')."\n";
