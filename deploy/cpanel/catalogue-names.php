<?php
// Read-only: the Super Admin catalogue's own names (type, brand, series, model, year, has a picture). No shop's data.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$all = Illuminate\Support\Facades\DB::table('ra_master_catalogue')->orderBy('id')->get()->keyBy('id');
foreach ($all as $n) {
    if ($n->kind !== 'model') continue;
    $path = [];
    for ($p = $all[$n->parent_id] ?? null; $p; $p = $all[$p->parent_id] ?? null) $path[$p->kind] = $p->name;
    $pic = (array) $n;
    echo implode("\t", [$path['type'] ?? '', $path['brand'] ?? '', $path['series'] ?? '', $n->name, $n->release_year, $n->published, $n->sort_order, empty($pic['image_url'] ?? $pic['image_path'] ?? $pic['image'] ?? null) ? 0 : 1]), "\n";
}
