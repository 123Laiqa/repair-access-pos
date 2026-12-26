<?php
// Writes src/full/layouts.data.js from the web POS's own layouts, so a layout has the same buttons and colours in both.
// php scripts/pos-layouts.php > src/full/layouts.data.js      (run again when pos/config/ra_layouts*.php changes)
function env($k, $d = null) { return $d; }
$dir = __DIR__.'/../../../pos/config'; $one = require "$dir/ra_layouts.php"; $two = require "$dir/ra_layouts2.php"; $out = [];
foreach ($one['list'] as $key => $l) {
    if (in_array($key, $two['gated'], true)) continue; // only for shops named in the server settings
    $m = $two['list'][$key] ?? [];
    $home = array_map(fn ($b) => explode(':', $b)[0], array_merge(...($m['home'] ?? [[]])));
    $out[] = ['key' => $key, 'n' => $l['name'], 's' => $l['for'], 'type' => $l['type'] ?? 'any', 'look' => explode(' ', $m['look'] ?? ''), 'menu' => $m['menu'] ?? $l['menu'], 'start' => $m['start'] ?? 'overview', 'home' => array_values(array_unique($home))];
}
echo "// Made by scripts/pos-layouts.php from pos/config/ra_layouts*.php. Don't edit by hand.\nexport default [\n";
foreach ($out as $l) echo '  ', json_encode($l, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ",\n";
echo "];\n";
