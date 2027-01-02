<?php
// Read-only: would Eva's own tables work for one shop? Every section is read as she reads it and every kind of form is opened, never saved.
// Prints counts, times, yes/no and part names (they are on the shop's public website): no prices, no customers. The switch is set for this run alone. Usage: <app> <shop>
[, $dir, $shop] = $argv; $shop = (int) $shop; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AgentChat\RaAgentTables as T; use App\Services\Spt\RaSptDashboard as Spt;
// Nothing but reading may leave this server.
Illuminate\Support\Facades\Http::globalRequestMiddleware(function ($r) { if (!in_array($r->getMethod(), ['GET', 'HEAD'], true) && !preg_match('#/(auth|login)[^?]*$#', $r->getUri()->getPath())) throw new RuntimeException('a change was stopped'); return $r; });
echo 'setting on the live POS: '.(config('ra_agent_typed.tables_shops') ?: 'off')."\n"; config(['ra_agent_typed.tables_shops' => (string) $shop]);
$u = App\Models\User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->whereNull('deleted_at')->orderBy('id')->firstOrFail();
echo 'open for the owner: '.(T::on($u) ? 'yes' : 'NO').', saving on: '.(Spt::writesEnabled() ? 'yes' : 'NO').", practice copy: ".(Spt::practice($shop) ? 'yes' : 'no')."\n"; $bad = 0;
foreach ((new ReflectionClassConstant(T::class, 'SECTIONS'))->getValue() as $n => $s) {
    $t0 = microtime(true); $r = T::view($u, ['section' => $n, 'only' => $s['only'] ?? '']); $ms = (int) (1000 * (microtime(true) - $t0)); $bad += !$r['ok'];
    echo str_pad($n, 24).($r['ok'] ? "{$r['total']} rows, ".count($r['columns']).' columns' : 'NOT READ: '.$r['error']).($r['missing'] ? ', PRICES MISSING' : '').", $ms ms";
    foreach ($r['rows'][0]['steps'] ?? [] as $step) { $f = T::form($u, $n, $r['rows'][0]['id'], $step); echo ", $step ".(isset($f['error']) ? 'NO ('.$f['error'].')' : count($f['fields']).' boxes'); }
    echo "\n";
}
foreach (['Samsung S21 Ultra screen', 's21 ultra oled', 'iphone 14 battery', 'iphone 13 pro max lcd', 'samsung a52 charging port'] as $q) {
    $r = T::tool($u, 'show_table', ['section' => 'Prices', 'search' => $q], fn () => false)['say']; $w = Spt::words($q); $p = $r['prices'] ?? [];
    echo "search \"$q\": ".($r['how_many'] ?? 'error').' found, '.count($p).' read out, '.(isset($r['note']) ? 'closest only' : 'all words fit').', with a price '.count(array_filter($p, fn ($x) => str_contains(implode(' ', $x), '£'))).', names have its number '.count(array_filter($p, fn ($x) => array_intersect(preg_grep('/\d/', $w), Spt::words($x['part'])) !== []))."\n";
}
foreach (['s21 ultra', 'iphone 14', 'a52'] as $q) { $r = app(Spt::class)->fetch('product-pricing', ['q' => $q, 'by_words' => true, 'per_page' => 50]); echo "parts for \"$q\" ({$r['total']}): ".implode(' | ', array_map(fn ($x) => implode(' / ', array_intersect_key($x['cells'], array_flip(['Item', 'Category', 'Model']))), array_slice($r['rows'], 0, 14)))."\n"; }
$all = app(Spt::class)->records('products'); $n = []; foreach ($all as $x) foreach (Spt::words((string) ($x['name'] ?? '')) as $w) $n[$w] = ($n[$w] ?? 0) + 1; arsort($n); echo 'words in names: '.implode(', ', array_map(fn ($w, $c) => "$w $c", array_keys(array_slice($n, 0, 70, true)), array_slice($n, 0, 70, true)))."\n";
$same = array_count_values(array_map(fn ($x) => mb_strtolower(trim((string) ($x['model']['name'] ?? '')).' '.trim((string) ($x['name'] ?? ''))), $all)); echo 'parts that share a model and a name: '.array_sum(array_filter($same, fn ($c) => $c > 1))."\n";
echo $bad ? "TABLES=attention\n" : "TABLES=ok\n";
