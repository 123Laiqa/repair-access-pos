<?php
// Adds one contact with an email to one client, from a private file {"client":1,"website":"...","keeps":"existing email","name":"...","email":"...","about":"..."}. Overwrites and deletes nothing, sends nothing. Usage: one-email-add.php <crm folder> <json>
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{AuditLog, Client, Contact}; use Illuminate\Support\Facades\DB;
$d = json_decode((string) @file_get_contents($argv[2]), true) ?: exit("FAIL: no file\n");
DB::transaction(function () use ($d) {
    $c = Client::withoutGlobalScopes()->lockForUpdate()->find((int) $d['client']);
    if (!$c || $c->website !== $d['website'] || $c->email !== $d['keeps']) exit("FAIL: not that client; nothing changed\n");
    if (Contact::where('client_id', $c->id)->where('email', $d['email'])->exists()) exit("EMAIL=already there\n");
    $n = $c->contacts()->create(['name' => $d['name'], 'email' => $d['email'], 'job_title' => $d['about'], 'marketing_consent' => false, 'person_key' => (string) Illuminate\Support\Str::uuid()]);
    AuditLog::record('client.contact_added', $c, ['contact' => $d['name']], null, 'System'); echo "contact #$n->id added\n";
});
$c = Client::withoutGlobalScopes()->find((int) $d['client']); echo "client #$c->id $c->legal_name | main email $c->email\n"; foreach (Contact::where('client_id', $c->id)->get() as $p) echo "  #$p->id $p->name | $p->email | ".($p->job_title ?: '-')."\n"; echo "EMAIL=ok\n";
