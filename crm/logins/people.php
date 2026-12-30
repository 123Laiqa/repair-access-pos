<?php
// Owner's sign-in address and one employee's address and access. The addresses come from a private file, never from here.
// Usage: people.php <crm folder> <private json> [--check]
//  json: {"owner": {"id": 1, "email": ".."}, "employee": {"id": 21, "name": "..", "email": "..", "roles": ["google_ads_setup", "clients_only"]}}
// Stops before changing anything unless the owner is the CRM's one active owner and the employee is the person named. Sends one email: the owner's reset link.
[$_, $crm, $file] = array_pad($argv, 3, ''); $check = in_array('--check', $argv, true);
$stop = function (string $w) { echo "STOPPED: $w\n"; exit(1); };
$j = json_decode((string) @file_get_contents($file), true) ?: $stop('no private file');
[$o, $e] = [$j['owner'] ?? $stop('no owner'), $j['employee'] ?? $stop('no employee')];

// "Clients only": opens every client record, nothing else. Its own capability, because "See every client" also opens everyone's tasks and onboarding.
$edits = [
    'config/crm.php' => ['clients_only', [
        ["        'clients.view_all' => 'See every client',\n", "        'clients.open_all' => 'Open every client record',\n"],
        ["        'finance' => ['Finance', 'Finance', [", "        'clients_only' => ['Clients', 'Customer success', ['clients.open_all']],\n", true],
    ]],
    'app/Models/Client.php' => ['clients.open_all', [
        ["        if (\$user->can_('clients.view_all')) return \$q;\n", "        if (\$user->can_('clients.open_all')) return \$q;\n"],
    ]],
];
$write = [];
foreach ($edits as $f => [$mark, $list]) {
    $s = file_get_contents("$crm/$f"); if (str_contains($s, $mark)) { echo "already in: $f\n"; continue; }
    foreach ($list as $x) { if (substr_count($s, $x[0]) !== 1) $stop("$f is not as expected"); $s = str_replace($x[0], empty($x[2]) ? $x[0].$x[1] : $x[1].$x[0], $s); }
    $t = tempnam(sys_get_temp_dir(), 'crm'); file_put_contents($t, $s); exec(PHP_BINARY.' -l '.escapeshellarg($t), $out, $rc); unlink($t); if ($rc) $stop("$f would not be valid");
    $write[$f] = $s;
}
if (!$check) foreach ($write as $f => $s) if (file_put_contents("$crm/$f", $s) === false) $stop("$f not written");

require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$check) config(['crm' => require $crm.'/config/crm.php']);
use App\Models\{AuditLog, User};
use Illuminate\Support\Facades\{DB, Password};
$owners = User::where('status', 'active')->get()->filter(fn ($u) => in_array('owner', $u->roles(), true));
if ($owners->count() !== 1 || $owners->first()->id !== (int) $o['id']) $stop('the owner account is not clear');
$owner = $owners->first(); $emp = User::find((int) $e['id']);
if (!$emp || $emp->name !== $e['name'] || !$emp->isActive() || $emp->roles() !== ['google_ads_setup'] && array_diff($emp->roles(), $e['roles'])) $stop('the employee account is not as expected');
foreach ([[$owner, $o['email']], [$emp, $e['email']]] as [$u, $mail]) {
    if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) $stop('an address is not valid');
    if (User::whereRaw('lower(email) = ?', [strtolower($mail)])->where('id', '!=', $u->id)->exists()) $stop('an address belongs to someone else');
}
echo "owner: person {$owner->id}; employee: person {$emp->id} {$emp->name}\n";
if ($check) { echo "CHECK=ok\n"; exit; }
DB::transaction(function () use ($owner, $emp, $o, $e) {
    foreach ([[$owner, $o['email']], [$emp, $e['email']]] as [$u, $mail]) if ($u->email !== $mail) {
        DB::table('password_reset_tokens')->where('email', $u->email)->delete();
        $u->forceFill(['email' => $mail])->save();
        AuditLog::record('user.email_changed', $u, ['by' => 'owner request, 30 Dec 2026'], $owner);
    }
    $before = $emp->roles();
    $emp->roleRows()->whereNotIn('role', $e['roles'])->delete();
    foreach ($e['roles'] as $r) $emp->roleRows()->firstOrCreate(['role' => $r], ['granted_by' => $owner->id]);
    AuditLog::record('user.access_changed', $emp, ['before' => ['roles' => $before], 'after' => ['roles' => $e['roles']]], $owner);
});
$emp = User::find($emp->id);
echo 'employee roles: '.implode(', ', $emp->roles()).' | can: '.implode(', ', $emp->capabilities())."\n";
$s = Password::sendResetLink(['email' => $o['email']]);
echo 'owner reset link: '.($s === Password::RESET_LINK_SENT ? 'accepted by our mail server '.gmdate('H:i:s').' UTC' : "NOT SENT ($s)")."\n";
echo "PEOPLE=ok\n";
