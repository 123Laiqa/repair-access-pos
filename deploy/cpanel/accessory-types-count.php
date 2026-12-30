<?php
// Part of accessory-market-prices.php, mode "count": how many lines of the approved list each shop's Accessories tab shows without and with
// the new types (RA_ACCESSORY_TYPES_SHOPS), what one more tick would show, after "Sort them" for a shop with a mixed list, and once a shop without categories starts them. For a test copy
// of the database. Everything runs inside the caller's transaction, which is rolled back. No item names are printed.
use App\Services\Prices\{RaAccessoryKinds as Kinds, RaAccessorySort as Sort, RaAccessoryTypes as Types};
use App\Services\Prices\{RaAccessorySuggest as Suggest, RaPriceAccessories as Page};
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use Illuminate\Support\Facades\{DB, Schema};
if (!class_exists(Types::class) || !Schema::hasTable('ra_accessory_columns')) exit("STOPPED: this copy does not have the new accessory types yet.\n");
$own_of = (array) config('ra_price_page.accessory_types.suggested_as');
$lines_of = function (int $s, bool $on) use ($models, $from, $own_of): array {
    config(['ra_price_page.accessory_types.shops' => $on ? (string) $s : '0']);
    $by = $models[$s]->keyBy('id'); $out = [];
    foreach (Types::offered($s, $models[$s]) as $part => $lines) {
        $out[$part] = [];
        foreach (Suggest::market($lines, $models[$s], $on) as $k => $_) {
            [$item, $model, $plug] = $lines[$k]; $m = $model ? $by[$model] : null; $at = ($m ? mb_strtolower($m->brand) : '')."\0".($m ? Sheet::modelKey($m->brand, $m->model) : '')."\0"; $item = $plug === null ? $item : trim($item.' '.mb_strtolower($plug));
            $i = $from[$at.$item] ?? $from[$at.($own_of[$item] ?? '')] ?? null; if ($i !== null) $out[$part][$i] = true;
        }
    }
    return $out;
};
$sum = ['before' => [], 'after' => [], 'sorted' => [], 'tick' => []];
foreach ($shops as $s) {
    $was = $lines_of($s, false); $now = $lines_of($s, true); $cats = Page::categories($s); $mixed = $cats ? Sort::offer($s, $cats, Page::items($s))['n'] : 0; $end = $now; $say = '';
    if (!$cats) {
        // No categories started yet: what the shop shows once it presses "Use these categories".
        DB::beginTransaction(); Page::start($s, (int) DB::table('users')->where('ra_shop_id', $s)->min('id')); $end = $lines_of($s, true); $say = ', '.count($end['page']).' once it starts the usual categories'; DB::rollBack();
    }
    if ($mixed) {
        $facts = fn () => hash('sha256', DB::table('ra_products')->where('ra_shop_id', $s)->orderBy('id')->get(['id', 'name', 'price_pence', 'trade_price_pence', 'website_price_pence', 'publish_website', 'is_active'])->toJson().DB::table('ra_stocks')->where('ra_shop_id', $s)->orderBy('id')->get()->toJson());
        $f = $facts(); $plan = Sort::plan($s);
        DB::beginTransaction();
        if ($plan['found']) { $n = Sort::go($s, (int) DB::table('users')->where('ra_shop_id', $s)->min('id'), $plan['mark'], []); $end = $lines_of($s, true); $say = ', '.count($end['page']).' after "Sort them" ('.$n.' of '.$mixed.' items by name, '.count($plan['ask']).' to ask; names, prices and stock '.($facts() === $f ? 'the same' : 'CHANGED').')'; }
        DB::rollBack();
    }
    echo "count shop $s: ".$models[$s]->count().' models, '.count($cats).' categories: before '.count($was['page']).' of '.LINES.', after '.count($now['page']).$say.', and '.count(array_diff_key($end['tick'], $end['page']))." more when types and categories are ticked\n";
    $sum['before'] += $was['page']; $sum['after'] += $now['page']; $sum['sorted'] += $end['page']; $sum['tick'] += $end['page'] + $end['tick'];
}
config(['ra_price_page.accessory_types.shops' => '0']);
echo 'count all shops together: before '.count($sum['before']).', after '.count($sum['after']).', with the usual categories started and the mixed lists sorted '.count($sum['sorted']).', with everything ticked '.count($sum['tick']).' of '.LINES."\n";
$no = []; foreach ($list as $i => $r) if (!isset($sum['tick'][$i])) $no[$r['accessory'].': '.$r['type'].($r['model'] === 'Any phone' ? '' : ' / '.$r['brand'].' '.$r['model'])] = 1;
$w = []; foreach ($no as $k => $_) $w[preg_replace('~^.* / ~', '', $k)][] = $k;
uasort($w, fn ($a, $b) => count($b) <=> count($a));
echo 'count not shown in any shop: '.array_sum(array_map('count', $w)).' ('.implode('; ', array_map(fn ($k, $x) => $k.' '.count($x), array_keys($w), $w)).")\n";
