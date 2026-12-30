<?php
// Fills empty company details on client records from a private file; never overwrites. [{"id":5,"shop":"...","company":"...","number":"...","director":"...","phone":"","email":"","website":"","address":"","postcode":""}]
// The shop's name stays the shown name. Company number and registered director go in as lines on the client's notes, beside the people already there.
// Usage: company-fill.php <crm folder> <json> [apply]. Without apply everything is done and then undone. Prints no phone or email.
[$_, $crm, $json] = $argv; $apply = ($argv[3] ?? '') === 'apply';
require $crm.'/vendor/autoload.php'; $app = require $crm.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{AuditLog, Client};
use Illuminate\Support\Facades\DB;
$rows = json_decode((string) file_get_contents($json), true) ?: exit("FAIL: no file\n"); $n = $left = 0;
$norm = fn ($s) => preg_replace('/limited/', 'ltd', preg_replace('/[^a-z0-9]/', '', strtolower((string) $s)));
DB::beginTransaction();
foreach ($rows as $r) {
    $c = Client::withoutGlobalScopes()->find($r['id']);
    if (!$c || $c->displayName() !== $r['shop']) { echo "== {$r['shop']}: NOT FOUND under that number, skipped\n"; $left++; continue; }
    $did = $kept = []; $notes = (string) $c->notes;
    if (!empty($r['company'])) {
        if (!$c->trading_name || $norm($c->trading_name) === $norm($c->legal_name)) { $c->trading_name = $r['shop']; $c->legal_name = $r['company']; $did[] = 'company'; }
        elseif ($norm($c->legal_name) !== $norm($r['company'])) $kept[] = "company is \"{$c->legal_name}\", list says \"{$r['company']}\"";
    }
    foreach (['number' => 'Company number', 'director' => 'Registered director'] as $k => $label) {
        if (empty($r[$k])) continue;
        if (preg_match('/^'.$label.': (.*)$/m', $notes, $m)) { if (trim($m[1]) !== $r[$k]) $kept[] = "$label is \"$m[1]\", list says \"$r[$k]\""; continue; }
        $notes = rtrim($notes)."\n$label: $r[$k]"; $did[] = strtolower($label);
    }
    if (ltrim($notes) !== (string) $c->notes) $c->notes = ltrim($notes);
    foreach (['phone', 'email', 'website'] as $k) if (!empty($r[$k])) { if (!$c->$k) { $c->$k = $r[$k]; $did[] = $k; } elseif ($norm($c->$k) !== $norm($r[$k])) $kept[] = "$k already holds something else"; }
    if (!empty($r['address'])) {
        if (!$c->branches()->exists()) { $c->branches()->create(['name' => 'Main', 'address' => $r['address'], 'postcode' => $r['postcode']]); $did[] = 'address'; }
        else $kept[] = 'an address is already there';
    }
    if ($did) { $c->save(); AuditLog::record('client.company_details_filled', $c, ['fields' => $did, 'source' => 'owner, 30 Dec 2026'], null, 'System'); $n++; }
    $left += count($kept); echo "== #$c->id {$r['shop']}: ".($did ? 'filled '.implode(', ', $did) : 'nothing to fill').($kept ? ' | LEFT: '.implode('; ', $kept) : '')."\n";
}
$apply ? DB::commit() : DB::rollBack();
echo ($apply ? 'FILLED=' : 'WOULD_FILL=')."$n LEFT=$left\n";
