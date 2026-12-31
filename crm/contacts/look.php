<?php
// Looks at several emails and "Who is contacting us?" with the CRM's switches as they are now. Everything is undone; prints counts and yes/no only, never a name or address.
$crm = $argv[1]; require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Client, Contact, User}; use Illuminate\Support\Facades\{Auth, DB};
echo 'switches: '.json_encode(array_intersect_key(config('crm_people'), array_flip(['emails', 'pos_logins', 'who', 'managers'])))."\n";
config(['session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync', 'crm.mfa.paused' => true]);
$k = $app->make(Illuminate\Contracts\Http\Kernel::class); $bad = 0; $say = function (string $w, bool $ok) use (&$bad) { echo ($ok ? 'ok    ' : 'WRONG ').$w."\n"; $bad += !$ok; };
$go = function (User $u, string $m, string $path, array $d = []) use ($app, $k) { $app['auth']->forgetGuards(); Auth::login($u);
    foreach (['ValidateCsrfToken', 'VerifyCsrfToken'] as $c) $app->bind('Illuminate\\Foundation\\Http\\Middleware\\'.$c, fn () => new class { public function handle($r, $n) { return $n($r); } }); return $k->handle(Illuminate\Http\Request::create($path, $m, $d)); };
DB::beginTransaction();
try {
    $boss = User::create(['name' => 'Check', 'email' => Illuminate\Support\Str::random(12).'@example.test', 'password' => Illuminate\Support\Str::password(20), 'status' => 'active']); $boss->roleRows()->create(['role' => 'owner']); $boss = $boss->fresh();
    $r = $go($boss, 'GET', '/who'); $say('the page opens and is in the menu', $r->getStatusCode() === 200 && substr_count($r->getContent(), 'Who is contacting us?') > 1); $say('POS logins stays off', $go($boss, 'GET', '/pos-logins')->getStatusCode() === 404);
    $n = $ok = $form = 0; foreach (Client::query()->orderBy('id')->get() as $c) { $n++; $r = $go($boss, 'GET', "/clients/{$c->id}"); $ok += $r->getStatusCode() === 200; $form += str_contains($r->getContent(), 'Add an email'); } $say("real client pages: $ok of $n open, $form offer another email", $ok === $n && $form === $n);
    $ask = fn (string $w) => $go($boss, 'POST', '/who', ['who' => $w])->getContent(); $all = Contact::whereNotNull('email')->whereNotNull('person_key')->get(); $by = ['everything' => 0, 'limited' => 0, 'other' => 0];
    foreach ($all as $c) { $h = $ask($c->email); $by[str_contains($h, 'You may discuss everything') ? 'everything' : (str_contains($h, 'Limited help only') ? 'limited' : 'other')]++; }
    echo '  real contacts with an email: '.count($all).', answers '.json_encode($by).', roles '.json_encode($all->countBy(fn ($c) => $c->role ?: 'not known'))."\n"; $say('every real contact is recognised', $by['other'] === 0);
    if ($c = $all->first()) { $new = strtolower(Illuminate\Support\Str::random(12)).'@example.test'; $go($boss, 'POST', "/clients/{$c->client_id}/emails", ['contact' => $c->id, 'email' => $new]); $h = $go($boss, 'GET', "/clients/{$c->client_id}")->getContent();
        $say('a second email shows beside the first', str_contains($h, $new) && str_contains($h, e($c->email))); $say('and the second one is recognised as the same person', str_contains($ask($new), e($c->name))); $say('the main one is unchanged', $c->fresh()->email === $c->email); }
    $say('a stranger is not recognised', str_contains($ask('nobody.here@example.test'), 'Not recognised'));
} catch (Throwable $e) { $bad++; echo 'WRONG '.class_basename($e).' '.basename($e->getFile()).':'.$e->getLine()."\n"; }
while (DB::transactionLevel()) DB::rollBack(); echo 'other emails saved: '.DB::table((new App\Models\OtherEmail)->getTable())->count()."\nLOOK=".($bad ? 'broken' : 'works')."\n";
