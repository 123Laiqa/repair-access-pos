<?php
// Loads customers' links from a private list into the CRM. Usage: php load.php <crm> <file> look|apply. Adds, replaces a different one, deletes nothing. Prints no link.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{AuditLog, Client, ClientLink}; use Illuminate\Support\Facades\DB;
$list = json_decode((string) @file_get_contents($argv[2]), true) ?: exit("FAIL: no list\n"); $go = ($argv[3] ?? '') === 'apply'; $bad = 0; $n = ['new' => 0, 'same' => 0, 'changed' => 0];
DB::transaction(function () use ($list, $go, &$bad, &$n) {
    foreach ($list as $x) {
        $c = Client::withoutGlobalScopes()->find($x['client']); $line = [];
        if (!$c) { echo "#{$x['client']} MISSING\n"; $bad++; continue; }
        foreach ($x['links'] as $kind => $url) {
            if (!ClientLink::fits($kind, $url)) { $line[] = "$kind REFUSED"; $bad++; continue; }
            $was = ClientLink::where('client_id', $c->id)->where('kind', $kind)->value('url'); $s = $was === null ? 'new' : ($was === $url ? 'same' : 'changed'); $n[$s]++; $line[] = "$kind $s";
            if (!$go || $s === 'same') continue;
            ClientLink::updateOrCreate(['client_id' => $c->id, 'kind' => $kind], ['url' => $url]);
            AuditLog::record('client.link_saved', $c, ['kind' => $kind, 'before' => $was, 'after' => $url], null, 'Loaded from the checked list');
        }
        echo "#$c->id {$c->displayName()} <- {$x['name']}: ".(implode(', ', $line) ?: 'nothing in the list')."\n";
    }
    if ($bad && $go) throw new RuntimeException('something was refused, so nothing was saved');
});
echo json_encode($n + ['refused' => $bad, 'saved in all' => ClientLink::count()])."\n".($bad ? 'LINKS=FAIL' : ($go ? 'LINKS=loaded' : 'LINKS=ok'))."\n";
