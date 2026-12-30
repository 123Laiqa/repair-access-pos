<?php
// Corrects people's names on client records from a private file: [{"client": "...", "from": "...", "to": "...", "role": "manager"}]. Only the name and, when given, the role change.
// {"client": "...", "add": "...", "role": "...", "title": "...", "branch": "..."} adds a further person to a client already here.
// {"new": "...", "add": "...", "role": null, "same_as": ["client", "person"]} adds a client that is not here yet, with its first person. {"client": "...", "pos_shop": 12} links a client to its POS shop, office only.
// Usage: names.php <crm folder> <json> [apply]. Without apply it only shows the people on the clients in the file. Names stay in the private release log.
[$_, $crm, $json] = $argv; $apply = ($argv[3] ?? '') === 'apply';
require $crm.'/vendor/autoload.php'; $app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{AuditLog, Client, Contact, PosInstallation, PosMapping};
use Illuminate\Support\Facades\DB;
$rows = json_decode(file_get_contents($json), true) ?: exit("FAIL: no file\n"); $n = 0;
foreach ($rows as $r) if (isset($r['role']) && !isset(Contact::ROLES[$r['role']])) exit("FAIL: unknown role\n");
$find = fn (string $c) => Client::withoutGlobalScopes()->where(fn ($q) => $q->where('legal_name', 'like', "%$c%")->orWhere('trading_name', 'like', "%$c%"))->get();
DB::beginTransaction();
foreach ($rows as $r) {
    if (isset($r['new'])) {
        if ($find($r['new'])->count()) { echo "== {$r['new']}: already here, left alone\n"; continue; }
        $key = isset($r['same_as']) && ($o = $find($r['same_as'][0]))->count() === 1 ? Contact::where('client_id', $o->first()->id)->where('name', $r['same_as'][1])->value('person_key') : null;
        echo "== {$r['new']}: NEW client + {$r['add']}, ".($r['role'] ?? 'role not given').($key ? ', same person as at '.$r['same_as'][0] : '')."\n"; $n++;
        if ($apply) {
            $c = Client::create(['legal_name' => $r['new'], 'status' => 'active', 'timezone' => 'Europe/London']);
            $p = Contact::create(['client_id' => $c->id, 'name' => $r['add'], 'role' => $r['role'] ?? null]);
            if ($key) $p->forceFill(['person_key' => $key])->save();
            AuditLog::record('client.created', $c, ['source' => 'owner, 30 Dec 2026'], null, 'System');
        }
        continue;
    }
    if (isset($r['pos_shop'])) { // the shop's own services page stays shut; nothing changes in the POS
        $cs = $find($r['client']); $c = $cs->count() === 1 ? $cs->first() : null; $i = PosInstallation::where('active', true)->get();
        if (!$c || $i->count() !== 1 || PosMapping::where('client_id', $c->id)->exists() || PosMapping::where('pos_installation_id', $i->first()->id)->where('pos_shop_id', $r['pos_shop'])->exists()) { echo "== {$r['client']}: NOT linked ({$cs->count()} records, or a link is there already)\n"; continue; }
        echo "== #{$c->id} ".$c->displayName()." ({$c->status}) -> POS shop {$r['pos_shop']}\n"; $n++;
        if ($apply) { PosMapping::create(['client_id' => $c->id, 'pos_installation_id' => $i->first()->id, 'pos_shop_id' => $r['pos_shop'], 'portal_enabled' => false]); AuditLog::record('client.pos_linked', $c, ['pos_shop_id' => $r['pos_shop']], null, 'System'); }
        continue;
    }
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
