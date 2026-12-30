<?php
// Tries the contacts pages on this CRM inside a transaction that is always undone. Prints yes/no only.
$crm = $argv[1]; require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Client, Contact, User};
use Illuminate\Support\Facades\{DB, Auth};
config(['session.driver' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync', 'crm.mfa.paused' => true]);
$app->instance('middleware.disable', false); $k = $app->make(Illuminate\Contracts\Http\Kernel::class);
$bad = 0; $say = function (string $w, bool $ok) use (&$bad) { echo ($ok ? 'ok    ' : 'WRONG ').$w."\n"; $bad += !$ok; };
$go = function (User $u, string $m, string $path, array $d = []) use ($app, $k) {
    $app['auth']->forgetGuards(); Auth::login($u); $app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
    $app->bind(Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class, fn () => new class { public function handle($r, $n) { return $n($r); } });
    $q = Illuminate\Http\Request::create($path, $m, $d); return $k->handle($q);
};
DB::beginTransaction();
try {
    $mk = function (array $roles) { $u = User::create(['name' => 'Check', 'email' => Illuminate\Support\Str::random(12).'@example.test', 'password' => Illuminate\Support\Str::password(20), 'status' => 'active']); foreach ($roles as $r) $u->roleRows()->create(['role' => $r]); return $u->fresh(); };
    $boss = $mk(['owner']); $look = $mk([isset(config('crm.roles')['clients_only']) ? 'clients_only' : 'finance']); $none = $mk(['designer']);
    $a = Client::create(['legal_name' => 'Check Shop A', 'status' => 'active', 'timezone' => 'Europe/London', 'phone' => '01234 000111', 'notes' => "First line\nSecond line"]);
    $b = Client::create(['legal_name' => 'Check Shop B', 'status' => 'active', 'timezone' => 'Europe/London']);
    $go($boss, 'POST', "/clients/{$a->id}/people", ['name' => 'Olive Owner', 'role' => 'owner', 'phone' => '07000 000001', 'payment_order' => 1, 'marketing_consent' => 1]);
    $o = $a->contacts()->first(); $say('a contact is added with a role', $o?->role === 'owner' && $o->payment_order === 1);
    $go($boss, 'POST', "/clients/{$a->id}/people", ['name' => 'Max Manager', 'role' => 'manager', 'payment_order' => 1, 'gets_small_details' => 1]);
    $say('only one person is first for payments', $a->contacts()->where('payment_order', 1)->pluck('name')->all() === ['Max Manager']);
    $go($boss, 'PUT', "/clients/{$a->id}/people/{$o->id}", ['name' => 'Olive Owner', 'role' => 'owner', 'phone' => '07000 000001', 'payment_order' => 2]);
    foreach (['employee', 'marketing_manager', ''] as $role) $go($boss, 'POST', "/clients/{$a->id}/people", ['name' => 'Sam Staff', 'role' => $role, 'payment_order' => 3]);
    $say('shop staff can never be a payment contact', $a->contacts()->count() === 2);
    $go($boss, 'POST', "/clients/{$b->id}/people", ['same_as' => $o->id, 'role' => 'director', 'payment_order' => 1]);
    $two = $b->contacts()->first(); $say('one person at two shops, with a role at each', $two?->person_key === $o->person_key && $two->role === 'director' && $two->phone === '07000 000001');
    $go($boss, 'POST', "/clients/{$b->id}/people", ['same_as' => $o->id]); $say('the same person is not added twice', $b->contacts()->count() === 1);
    $go($boss, 'PUT', "/clients/{$b->id}/people/{$two->id}", ['name' => 'Olive Owner', 'role' => 'director', 'phone' => '07000 000009', 'payment_order' => 1]);
    $o->refresh(); $say('a new phone is saved at both shops, roles stay', $o->phone === '07000 000009' && $o->role === 'owner' && $o->payment_order === 2);
    $say('a contact of another shop can\'t be changed here', $go($boss, 'PUT', "/clients/{$a->id}/people/{$two->id}", ['name' => 'X'])->getStatusCode() === 404);
    $r = $go($look, 'GET', "/clients/{$a->id}"); $h = $r->getContent();
    $say('the client page shows who to contact, notes and phone', $r->getStatusCode() === 200 && str_contains($h, 'Who to contact') && strpos($h, '1. Max Manager') < strpos($h, '2. Olive Owner') && strpos($h, '1. Max Manager') && str_contains($h, 'Second line') && str_contains($h, '01234 000111') && str_contains($h, 'Check Shop B'));
    $say('someone who may only look sees no forms', !str_contains($h, 'Add contact') && !str_contains($h, '/people/'));
    $say('and can\'t save', $go($look, 'POST', "/clients/{$a->id}/people", ['name' => 'X'])->getStatusCode() === 403 && $a->contacts()->count() === 2);
    $say('others can\'t open the client', $go($none, 'GET', "/clients/{$a->id}")->getStatusCode() === 404);
    $h = $go($boss, 'GET', "/clients/{$b->id}")->getContent(); $say('the owner sees the forms', str_contains($h, 'Add contact') && str_contains($h, 'Add someone from another shop'));
    $go($boss, 'DELETE', "/clients/{$b->id}/people/{$two->id}"); $say('a contact can be removed from one shop only', $b->contacts()->count() === 0 && $a->contacts()->count() === 2);
    $say('the client form still saves', $go($boss, 'PUT', "/clients/{$b->id}", ['legal_name' => 'Check Shop B', 'status' => 'active', 'timezone' => 'Europe/London', 'website' => 'example.test'])->getStatusCode() === 302 && $b->fresh()->website === 'example.test');
    foreach (['/clients', '/clients/new', "/clients/{$b->id}/edit"] as $p) $say("page $p", $go($boss, 'GET', $p)->getStatusCode() === 200);
    // Several emails, POS logins, who is contacting us: first as they are when off, then switched on for this check only.
    config(['crm_people.emails' => false, 'crm_people.pos_logins' => false, 'crm_people.who' => false]);
    $h = $go($boss, 'GET', "/clients/{$a->id}")->getContent(); $say('switched off, the client page has nothing new', !str_contains($h, 'Add an email') && !str_contains($h, 'Support may discuss'));
    $say('and the new pages are not there', $go($boss, 'GET', '/who')->getStatusCode() === 404 && $go($boss, 'GET', '/pos-logins')->getStatusCode() === 404);
    config(['crm_people.emails' => true, 'crm_people.pos_logins' => true, 'crm_people.who' => true, 'crm_people.managers' => 'limited']);
    $mail = strtolower(Illuminate\Support\Str::random(12)); $o->update(['email' => "$mail@example.test"]);
    $go($boss, 'POST', "/clients/{$a->id}/emails", ['contact' => $o->id, 'email' => "$mail.two@example.test"]); $x = App\Models\OtherEmail::where('email', "$mail.two@example.test")->first();
    $go($boss, 'PUT', "/clients/{$a->id}/emails/".($x->id ?? 0), ['contact' => $o->id]); $say('a second email is added and made the main one', $o->fresh()->email === "$mail.two@example.test" && App\Models\OtherEmail::where('email', "$mail@example.test")->exists());
    $key = 'check-'.$mail; $inst = App\Models\PosInstallation::where('active', true)->first()?->replicate() ?? new App\Models\PosInstallation(); $inst->forceFill(['key' => $key, 'name' => 'Check', 'shared_secret' => $mail, 'active' => true])->save();
    App\Models\PosMapping::create(['client_id' => $a->id, 'pos_installation_id' => $inst->id, 'pos_shop_id' => 1, 'portal_enabled' => false]);
    $send = function (array $logins, int $at, ?string $secret = null) use ($app, $k, $key, $mail) {
        $app['auth']->forgetGuards(); $body = json_encode(['sent_at' => $at, 'shop' => ['id' => 1, 'name' => 'Check'], 'logins' => $logins]); $ts = (string) time();
        return $k->handle(Illuminate\Http\Request::create('/api/v1/pos-logins', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_RA_INSTALLATION' => $key, 'HTTP_X_RA_TIMESTAMP' => $ts,
            'HTTP_X_RA_SIGNATURE' => hash_hmac('sha256', "$ts\nPOST\n/api/v1/pos-logins\n".hash('sha256', $body), $secret ?? $mail)], $body))->getStatusCode();
    };
    $one = fn (int $id, string $n, string $e, string $l) => ['id' => $id, 'name' => $n, 'email' => $e, 'other_emails' => [], 'level' => $l, 'active' => true, 'all_branches' => $l === 'owner', 'branches' => []];
    $all = [$one(1, 'Olive', "$mail@example.test", 'owner'), $one(2, 'Pat Check', "$mail.pat@example.test", 'staff')]; $n = $a->contacts()->count();
    $say('a wrong signature is refused', $send($all, 1, 'wrong') === 401); $say('the POS\'s list is taken', $send($all, 2) === 200);
    $say('a known email adds nobody, a new login adds one person', $a->contacts()->count() === $n + 1 && $o->fresh()->name === 'Olive Owner');
    $ask = fn (string $w) => $go($boss, 'POST', '/who', ['who' => $w])->getContent();
    $say('an owner may discuss everything', str_contains($ask("$mail@example.test"), 'You may discuss everything')); $say('staff get limited help', str_contains($ask("$mail.pat@example.test"), 'Limited help only'));
    $say('a stranger gets nothing', str_contains($ask("$mail.no@example.test"), 'Not recognised'));
    $send([$all[0]], 3); $say('a removed login follows', str_contains($ask("$mail.pat@example.test"), 'Say nothing about'));
    foreach (["/clients/{$a->id}", '/who', '/pos-logins'] as $p) $say('page '.preg_replace('/\d+/', 'N', $p).' with everything on', $go($boss, 'GET', $p)->getStatusCode() === 200);
    if ($t = App\Models\Ticket::query()->visibleTo($boss)->first()) $say('a ticket page shows who may hear what', ($r = $go($boss, 'GET', "/tickets/{$t->id}"))->getStatusCode() === 200 && str_contains($r->getContent(), 'Who is contacting us?')); else echo "note  no ticket to look at\n";
} catch (Throwable $e) { $bad++; echo 'WRONG '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 160).' '.basename($e->getFile()).':'.$e->getLine()."\n"; }
while (DB::transactionLevel()) DB::rollBack();
echo 'CONTACTS='.($bad ? 'broken' : 'works')."\n";
