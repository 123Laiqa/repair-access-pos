<?php
// Fills the shop's own phone, email and website, and gives contacts their role, from two private files. One person at several shops becomes one shared person.
// Usage: people-load.php <crm folder> <customers json> <people json> [apply]. Prints counts and shop names only. Never changes a client it did not load.
[$_, $crm, $cf, $pf, $go] = array_pad($argv, 5, '');
require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{AuditLog, Client, Contact};
use Illuminate\Support\Facades\DB;
$rows = json_decode((string) file_get_contents($cf), true); $people = json_decode((string) file_get_contents($pf), true);
$all = Client::with('contacts')->get()->filter(fn ($c) => str_starts_with((string) $c->notes, 'Customer status:'))->keyBy(fn ($c) => $c->displayName());
$n = ['shops filled' => 0, 'roles set' => 0, 'contacts added' => 0, 'people' => 0, 'at several shops' => 0]; $bad = [];
DB::beginTransaction();
foreach ($rows as $r) if (($c = $all->get($r['shop'])) && !$c->phone && !$c->email && !$c->website) { $c->update(['phone' => $r['phone'] ?: null, 'email' => $r['email'] ?: null, 'website' => $r['website'] ?: null]); $n['shops filled']++; }
foreach ($people as $p) {
    $key = null; $n['people']++; if (count($p['shops']) > 1) $n['at several shops']++;
    foreach ($p['shops'] as $shop) {
        if (!$c = $all->get($shop)) { $bad[] = $shop; continue; }
        $k = Contact::where('client_id', $c->id)->where('name', $p['name'])->first(); $key ??= $k?->person_key ?? (string) Illuminate\Support\Str::uuid();
        // Their own email and phone, or none: the shop's are on the client itself.
        $d = ['role' => $p['role'] ?: null, 'email' => $p['email'] ?: null, 'phone' => $p['phone'] ?: null, 'job_title' => $p['about'] ?: null, 'person_key' => $key];
        if ($k) { $k->update($d); $n['roles set']++; } else { $c->contacts()->create($d + ['name' => $p['name'], 'marketing_consent' => false]); $n['contacts added']++; }
        AuditLog::record('client.contact_role', $c, ['contact' => $p['name'], 'role' => $p['role'] ?: null], null, 'System');
    }
}
if ($bad || $go !== 'apply') DB::rollBack(); else DB::commit();
echo implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($n), $n)).($bad ? ' | NOT FOUND: '.implode('; ', $bad) : '')."\n".($bad ? 'STOPPED: nothing changed' : ($go === 'apply' ? 'saved' : 'looked only'))."\nPEOPLELOAD=".($bad ? 'no' : 'ok')."\n";
