<?php
// SPT test websites (testweb2-6.sptmanchester.co.uk): SPT's real catalogue for the design engine, as JavaScript
// (window.SPT_LIVE). Read-only: it only reads SPT's public /website/catalog endpoints, the same ones
// sptmanchester.co.uk uses, server side (no change to SPT's server). It never signs in, orders, pays or sends messages.
// The section switches (Parts, Accessories, Phones) come from the POS (SPT admin > Website designs), read from
// POS_SETTINGS; spt-sections.json in this folder is only a fallback. Rebuilt every 2 minutes in the background;
// if SPT or the POS is briefly unreachable the last good copy is used.
declare(strict_types=1);
header('Content-Type: application/javascript; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: public, max-age=120');

const SPT_API = 'https://backend.sptmanchester.co.uk/api/website/catalog/';
const POS_SETTINGS = 'https://pos.sptmanchester.co.uk/pos/spt-site/settings.json';
$cacheDir = __DIR__ . '/.spt-cache';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0700);
if (!is_file($cacheDir . '/.htaccess')) @file_put_contents($cacheDir . '/.htaccess', "Require all denied\n");

// The finished script is kept for 2 minutes. After that the old copy is sent straight away and refreshed after the
// visitor has it (SPT's catalogue can take ~15 seconds), so nobody waits on SPT unless there is no copy at all.
$out = $cacheDir . '/spt-live.js';
$swFile = __DIR__ . '/spt-sections.json';
$background = false;
$fresh = is_file($out) && filemtime($out) > time() - 120 && (!is_file($swFile) || filemtime($swFile) <= filemtime($out));
if (is_file($out)) {
    readfile($out);
    if ($fresh) exit;
    if (function_exists('litespeed_finish_request')) litespeed_finish_request();
    elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    else exit;   // cannot refresh in the background here: keep the old copy until a request that can
    $background = true;   // the visitor already has the old copy
}

function spt_get(string $path, string $cacheDir): ?array
{
    $file = $cacheDir . '/' . preg_replace('/[^a-z0-9-]/', '', $path) . '.json';
    if (is_file($file) && filemtime($file) > time() - 60) return json_decode((string) file_get_contents($file), true);
    $ch = curl_init(SPT_API . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Origin: https://sptmanchester.co.uk'], CURLOPT_USERAGENT => 'SPT-test-website/1.0']);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $j = ($body !== false && $code >= 200 && $code < 300) ? json_decode((string) $body, true) : null;
    if (is_array($j) && isset($j['data']) && is_array($j['data'])) { @file_put_contents($file, $body, LOCK_EX); return $j; }
    return is_file($file) ? json_decode((string) file_get_contents($file), true) : null;   // last good copy
}
function pos_settings(string $cacheDir): ?array
{
    $file = $cacheDir . '/pos-settings.json';
    $ch = curl_init(POS_SETTINGS);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Accept: application/json'], CURLOPT_USERAGENT => 'SPT-website/1.0']);
    $body = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $j = ($body !== false && $code === 200) ? json_decode((string) $body, true) : null;
    if (is_array($j) && isset($j['sections']) && is_array($j['sections'])) { @file_put_contents($file, $body, LOCK_EX); return $j; }
    $old = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;   // last good copy
    return is_array($old) && is_array($old['sections'] ?? null) ? $old : null;
}
function stripe_pk(): ?string
{
    $k = trim((string) @file_get_contents(dirname(__DIR__) . '/spt-site-designs/stripe-pk.txt'));
    return preg_match('/^pk_(live|test)_[A-Za-z0-9]{20,200}$/', $k) ? $k : null;
}
function slug(string $s): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-'); }
function clip(?string $s, int $n): string { $s = trim((string) $s); return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1) . '…' : $s; }

$brandsJ = spt_get('brands', $cacheDir); $modelsJ = spt_get('models', $cacheDir);
$productsJ = spt_get('products', $cacheDir); $accCatsJ = spt_get('accessory-categories', $cacheDir); $accJ = spt_get('accessories', $cacheDir);
if (!$brandsJ || !$modelsJ || !$productsJ) { if (!$background) echo "window.SPT_LIVE = null; /* SPT catalogue not reachable */\n"; exit; }

$brands = []; $brandId = [];
foreach ($brandsJ['data'] as $b) {
    if (($b['isActive'] ?? true) === false) continue;
    $id = slug((string) $b['name']); $brandId[(string) $b['_id']] = $id;
    $brands[] = ['id' => $id, 'name' => (string) $b['name'], 'order' => (int) ($b['order'] ?? 0)];
}
usort($brands, fn ($a, $b) => $a['order'] <=> $b['order']);

$models = []; $modelId = []; $taken = [];
foreach ($modelsJ['data'] as $m) {
    if (($m['isActive'] ?? true) === false) continue;
    $bid = $brandId[(string) ($m['brand']['_id'] ?? '')] ?? null;
    if (!$bid) continue;
    $id = slug((string) $m['name']); if ($bid === 'samsung' && !str_starts_with($id, 'galaxy')) $id = 'galaxy-' . $id;
    if ($bid === 'google' && !str_starts_with($id, 'pixel')) $id = 'pixel-' . $id;
    $base = $id; $i = 2; while (isset($taken[$id])) $id = $base . '-' . $i++;
    $taken[$id] = true; $modelId[(string) $m['_id']] = $id;
    $models[] = ['id' => $id, 'brand' => $bid, 'name' => (string) $m['name'], 'year' => (int) ($m['releaseYear'] ?? 0), 'order' => (int) ($m['order'] ?? 0)];
}
// Shop's own order: brands as ordered, then each brand's models as ordered in the admin.
$brandPos = array_flip(array_column($brands, 'id'));
usort($models, fn ($a, $b) => [$brandPos[$a['brand']] ?? 999, $a['order']] <=> [$brandPos[$b['brand']] ?? 999, $b['order']]);

$partCats = ['Display' => ['id' => 'screens', 'name' => 'Screens & LCDs', 'short' => 'SCR', 'icon' => 'screen'],
    'Parts' => ['id' => 'other-parts', 'name' => 'Parts', 'short' => 'PRT', 'icon' => 'tool']];
$usedCats = []; $products = []; $pid = [];
foreach ($productsJ['data'] as $p) {
    if (($p['isActive'] ?? true) === false) continue;
    if ((float) ($p['defaultWebPrice'] ?? 0) <= 0) continue;   // no price set: not for sale online
    $cat = $partCats[(string) ($p['category'] ?? '')] ?? $partCats['Parts']; $usedCats[$cat['id']] = $cat;
    $mid = $modelId[(string) ($p['model']['_id'] ?? '')] ?? null;
    $id = ($cat['id'] === 'screens' ? 'scr-' : 'prt-') . ($mid ?? slug((string) $p['sku']));
    $base = $id; $i = 2; while (isset($pid[$id])) $id = $base . '-' . $i++; $pid[$id] = true;
    $img = array_values(array_filter((array) ($p['images'] ?? []), fn ($u) => is_string($u) && str_starts_with($u, 'https://ik.imagekit.io/')));
    // SPT names a part by its grade only ("Crown Soft OLED 1:1 Size"): lead with the model so the title says what it fits.
    $pname = trim((string) $p['name']); $mname = trim((string) ($p['model']['name'] ?? ''));
    if ($mname !== '' && stripos($pname, $mname) === false) $pname = $mname . ' ' . $pname;
    $specs = [];
    foreach ((array) ($p['specifications'] ?? []) as $k => $v) if (is_scalar($v) && count($specs) < 8) $specs[clip((string) $k, 40)] = clip((string) $v, 80);
    $products[] = ['id' => $id, 'dept' => 'parts', 'category' => $cat['id'], 'models' => $mid ? [$mid] : [], 'name' => clip($pname, 120), 'sptId' => (string) ($p['_id'] ?? ''), 'itemType' => 'Product',
        'baseSku' => (string) $p['sku'], 'desc' => clip((string) ($p['description'] ?? ''), 900), 'specs' => (object) $specs, 'images' => array_slice($img, 0, 3),
        'variants' => [['sku' => (string) $p['sku'], 'grade' => 'Standard', 'basePrice' => (float) ($p['defaultWebPrice'] ?? 0), 'stock' => max(0, (int) ($p['stock'] ?? 0))]]];
}

$accCats = []; $accCatId = [];
foreach ((array) ($accCatsJ['data'] ?? []) as $c) {
    $id = slug((string) $c['name']); $accCatId[(string) $c['_id']] = $id;
    $accCats[] = ['id' => $id, 'name' => (string) $c['name'], 'icon' => 'box', 'tint' => '#8B5CF6'];
}
foreach ((array) ($accJ['data'] ?? []) as $a) {
    if (($a['isActive'] ?? true) === false) continue;
    $cid = $accCatId[(string) ($a['categoryId']['_id'] ?? $a['categoryId'] ?? '')] ?? null; if (!$cid) continue;
    $id = 'acc-' . slug((string) $a['sku']); if (isset($pid[$id])) continue; $pid[$id] = true;
    $price = (float) ($a['defaultWebPrice'] ?? $a['price']['standard'] ?? 0);
    if ($price <= 0) continue;   // no price set: not for sale online
    $products[] = ['id' => $id, 'dept' => 'accessories', 'category' => $cid, 'models' => [], 'name' => clip((string) $a['name'], 120), 'sptId' => (string) ($a['_id'] ?? ''), 'itemType' => 'Accessory', 'baseSku' => (string) $a['sku'],
        'desc' => clip((string) ($a['description'] ?? ''), 900), 'specs' => (object) [], 'images' => array_slice(array_values(array_filter((array) ($a['images'] ?? []), 'is_string')), 0, 3),
        'variants' => [['sku' => (string) $a['sku'], 'grade' => 'Standard', 'basePrice' => $price, 'stock' => max(0, (int) ($a['stock'] ?? 0))]]];
}

// Section switches from the SPT admin (POS). Until set: Parts on, Accessories on when SPT has any, Phones off (no handsets yet).
$hasAcc = count(array_filter($products, fn ($p) => $p['dept'] === 'accessories')) > 0;
$sections = ['parts' => true, 'accessories' => $hasAcc, 'phones' => false];
$pos = pos_settings($cacheDir) ?? [];
$sw = $pos['sections'] ?? @json_decode((string) @file_get_contents(__DIR__ . '/spt-sections.json'), true);
if (is_array($sw)) foreach (['parts', 'accessories', 'phones'] as $k) if (array_key_exists($k, $sw)) $sections[$k] = (bool) $sw[$k];

$live = ['data' => ['brands' => array_map(fn ($b) => ['id' => $b['id'], 'name' => $b['name']], $brands), 'models' => $models,
    'partCategories' => array_values($usedCats ?: [$partCats['Display']]), 'accessoryCategories' => $accCats, 'phoneCategories' => [], 'products' => $products],
    'sections' => $sections, 'source' => 'sptmanchester.co.uk', 'at' => gmdate('c'),
    // SPT's Stripe publishable key (public by design, the same one its current site uses), kept beside the
    // design builds in the hosting account rather than in code. Card checkout only runs on sptmanchester.co.uk.
    'stripePk' => stripe_pk(),
    // The shop's own logo and name from the POS, and who may see prices (approved | signed_in | open).
    // The SPT app logo (dark blue SPT, Smart Parts Trader pill) beside this file first (owner, 19 Dec 14:07);
    // the logo saved in the shop's POS dashboard only when that file is missing.
    'logo' => is_file(__DIR__ . '/spt-logo.png') ? 'spt-logo.png?v=' . filemtime(__DIR__ . '/spt-logo.png')
        : ((is_string($pos['logo'] ?? null) && preg_match('#^https://[^\s"<>]+$#', $pos['logo'])) ? $pos['logo'] : null),
    'shopName' => is_string($pos['shopName'] ?? null) ? clip($pos['shopName'], 80) : null,
    'priceAccess' => in_array($pos['priceAccess'] ?? null, ['approved', 'signed_in', 'open'], true) ? $pos['priceAccess'] : 'approved'];
$js = 'window.SPT_LIVE = ' . json_encode($live, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ";\n";
@file_put_contents($out . '.tmp', $js, LOCK_EX) && @rename($out . '.tmp', $out);
if (!$background) echo $js;
