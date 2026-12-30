<?php
// Corrects people's names on client records from a private file: [{"client": "...", "from": "...", "to": "...", "role": "manager"}]. Only the name and, when given, the role change.
// {"client": "...", "add": "...", "role": "...", "title": "...", "branch": "..."} adds a further person to a client already here.
// Usage: names.php <crm folder> <json> [apply]. Without apply it only shows the people on the clients in the file. Names stay in the private release log.
[$_, $crm, $json] = $argv; $apply = ($argv[3] ?? '') === 'apply';
require $crm.'/vendor/autoload.php'; $app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{AuditLog, Client, Contact};
use Illuminate\Support\Facades\DB;
$rows = json_decode(file_get_contents($json), true) ?: exit("FAIL: no file\n"); $n = 0;
foreach ($rows as $r) if (isset($r['role']) && !isset(Contact::ROLES[$r['role']])) exit("FAIL: unknown role\n");
$find = fn (string $c) => Client::withoutGlobalScopes()->where(fn ($q) => $q->where('legal_name', 'like', "%$c%")->orWhere('trading_name', 'like', "%$c%"))->get();
DB::beginTransaction();
foreach ($rows as $r) {
    if (isset($r['add'])) { // a further person on a client already here; never twice
        $cs = $find($r['client']); $c = $cs->count() === 1 ? $cs->first() : null;
        if (!$c || Contact::where('client_id', $c->id)->where('name', $r['add'])->exists()) { echo "== {$r['client']}: {$r['add']} not added (".($c ? 'already there' : $cs->count().' records').")\n"; continue; }
        $b = isset($r['branch']) ? DB::table('client_branches')->where('client_id', $c->id)->where('name', $r['branch'])->value('id') : null;
        echo "== {$r['client']}: + {$r['add']}, ".($r['role'] ?? '-').', '.($r['title'] ?? '-').', branch '.($b ?: '-')."\n"; $n++;
        if ($apply) { Contact::create(['client_id' => $c->id, 'client_branch_id' => $b, 'name' => $r['add'], 'role' => $r['role'] ?? null, 'job_title' => $r['title'] ?? null]); AuditLog::record('client.contact_added', $c, ['contact' => $r['add']], null, $c->legal_name); }
        continue;
    }
    $cs = $find($r['client']); echo "== {$r['client']}: {$cs->count()} record(s)\n";
    foreach ($cs as $c) {
        foreach (Contact::where('client_id', $c->id)->orderBy('id')->get() as $p) {
            $hit = isset($r['to']) && $cs->count() === 1 && $p->name === ($r['from'] ?? null);
            echo '   #'.$c->id.' '.($c->trading_name ?: $c->legal_name)." | person {$p->id} | {$p->name} | ".($p->role ?: '-').' | key '.substr((string) $p->person_key, 0, 6).($hit ? " -> {$r['to']}".(isset($r['role']) ? ", {$r['role']}" : '') : '')."\n";
            if ($hit && $apply) { $rest = $p->only(['email', 'phone', 'payment_order', 'person_key', 'client_id', 'gets_small_details']); $was = $p->role; $p->forceFill(['name' => $r['to'], 'role' => $r['role'] ?? $was])->save(); if ($p->fresh()->only(array_keys($rest)) != $rest) { DB::rollBack(); exit("FAIL: something else changed; undone\n"); } AuditLog::record('contact.name_corrected', $c, ['contact_id' => $p->id, 'from' => $r['from'], 'to' => $r['to'], 'role_from' => $was, 'role_to' => $p->role], null, $c->legal_name); }
            $n += $hit;
        }
    }
}
$apply ? DB::commit() : DB::rollBack();
echo ($apply ? 'CHANGED=' : 'WOULD_CHANGE=')."$n\n";
