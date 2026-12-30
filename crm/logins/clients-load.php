<?php
// Adds existing customers under Clients from a private file. Sends nothing, makes no leads, services, tickets or tasks. Prints names and counts, never contact details.
// Usage: clients-load.php <crm folder> <private json> check|<how many>
//  json: [{"shop","company","status","notes","branches":[{"name","address","postcode"}],"contacts":[{"name","email","phone"}],"pos_shop_id"}]
[$_, $crm, $file, $mode] = array_pad($argv, 4, 'check');
require $crm.'/vendor/autoload.php';
$app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{Activity, AuditLog, Client, PosInstallation, PosMapping};
use Illuminate\Support\Facades\DB;
$stop = function (string $w) { echo "STOPPED: $w\n"; exit(1); };
$rows = json_decode((string) @file_get_contents($file), true) ?: $stop('no customer file');
$inst = PosInstallation::where('active', true)->get(); if ($inst->count() !== 1) $stop('the POS connection is not clear'); $inst = $inst->first();
$low = fn ($s) => mb_strtolower(trim((string) $s));
$limit = $mode === 'check' ? 0 : (int) $mode; $n = ['added' => 0, 'linked' => 0, 'waiting' => 0, 'skipped' => 0];
$names = array_map(fn ($r) => $low($r['shop']), $rows); if (count($names) !== count(array_unique($names))) $stop('the same shop is in the file twice');
foreach ($rows as $r) {
    if (!in_array($r['status'], ['onboarding', 'active', 'paused'], true) || mb_strlen($r['shop']) > 190 || !$r['branches']) $stop('row not as expected: '.$r['shop']);
    foreach ($r['contacts'] as $c) if (!trim($c['name']) || mb_strlen($c['phone'] ?? '') > 40 || (($c['email'] ?? '') && !filter_var($c['email'], FILTER_VALIDATE_EMAIL))) $stop('contact not as expected: '.$r['shop']);
    // Matched on the shop's own name only: two customers may share an email, a phone or a company.
    $also = $low($r['also_known_as'] ?? $r['shop']);
    $had = Client::all()->first(fn ($c) => in_array($low($c->displayName()), [$low($r['shop']), $also], true));
    if ($had) { $n['skipped']++; echo "already in the CRM, left alone: {$r['shop']} (client {$had->id})\n"; continue; }
    if ($r['pos_shop_id'] && PosMapping::where('pos_installation_id', $inst->id)->where('pos_shop_id', $r['pos_shop_id'])->exists()) $stop("POS shop {$r['pos_shop_id']} is already linked");
    if ($n['added'] >= $limit) { $n['waiting']++; continue; }
    DB::transaction(function () use ($r, $inst, &$n) {
        $c = Client::create(['legal_name' => $r['company'] ?: $r['shop'], 'trading_name' => $r['company'] ? $r['shop'] : null, 'status' => $r['status'], 'timezone' => 'Europe/London', 'notes' => $r['notes']]);
        foreach ($r['branches'] as $b) $c->branches()->create($b);
        foreach ($r['contacts'] as $p) $c->contacts()->create(['name' => $p['name'], 'email' => $p['email'] ?: null, 'phone' => $p['phone'] ?: null, 'marketing_consent' => false]);
        // The shop's own "My Business Services" page stays shut: linking is for the office only until someone opens it.
        if ($r['pos_shop_id']) { PosMapping::create(['client_id' => $c->id, 'pos_installation_id' => $inst->id, 'pos_shop_id' => $r['pos_shop_id'], 'portal_enabled' => false]); $n['linked']++; }
        Activity::create(['client_id' => $c->id, 'type' => 'client.created', 'summary' => 'Existing customer added from the customer list', 'actor_label' => 'System']);
        AuditLog::record('client.created', $c, ['source' => 'customer list 30 Dec 2026', 'pos_shop_id' => $r['pos_shop_id']], null, 'System');
        $n['added']++;
        echo "added client {$c->id}: {$r['shop']}".($r['pos_shop_id'] ? " (POS shop {$r['pos_shop_id']})" : '')."\n";
    });
}
echo 'rows '.count($rows).' | '.implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($n), $n))."\n";
echo 'now: clients '.Client::count().', branches '.DB::table('client_branches')->count().', contacts '.DB::table('contacts')->count().', links '.PosMapping::count().', services '.DB::table('client_services')->count().', leads '.DB::table('leads')->count().', tickets '.DB::table('tickets')->count().', tasks '.DB::table('work_tasks')->count()."\n";
echo "CLIENTS=ok\n";
