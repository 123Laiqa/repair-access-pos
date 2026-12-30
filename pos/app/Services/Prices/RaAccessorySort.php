<?php

namespace App\Services\Prices;

use App\Services\Prices\{RaAccessoryKinds as Kinds, RaPriceAccessories as A};
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Support\Facades\DB;

/**
 * Sorting a mixed list of accessories (30 Dec 2026). The shop looks first and presses the button itself. An item changes its category, its
 * phone models and, for a cable or charger, its line. Its name, price and stock never change, no category is deleted, and it can be undone.
 */
final class RaAccessorySort
{
    private const UNDO_DAYS = 30;

    /** The ids of the categories that are a mix: not one of the usual ones, with items of two or more usual kinds. 0 is "no category". */
    private static function mixed(array $cats, array $items): array
    {
        $roots = A::roots($cats); $kinds = [];
        foreach ($items as $x) {
            $r = $roots[$x['c'] ?? 0] ?? 0;
            if ($r && ($cats[$r]['usual'] || Kinds::computer($cats[$r]['n']))) continue;
            if ($k = Kinds::read($x['n'])) $kinds[$r][$k['cat']] = 1;
        }
        return array_keys(array_filter($kinds, fn ($k) => count($k) > 1));
    }

    /** What the Accessories tab says about sorting: ['n' items to sort, 'undo' => ['id','n','at'] or null]. Quick: it reads names only. */
    public static function offer(int $shop, array $cats, array $items): array
    {
        $roots = A::roots($cats); $mixed = array_flip(self::mixed($cats, $items));
        $last = DB::table('ra_accessory_sorts')->where('ra_shop_id', $shop)->orderByDesc('id')->first(['id', 'items', 'undone_at', 'created_at']);
        return ['n' => $mixed ? count(array_filter($items, fn ($x) => isset($mixed[$roots[$x['c'] ?? 0] ?? 0]))) : 0,
            'undo' => $last && !$last->undone_at && $last->created_at > now()->subDays(self::UNDO_DAYS)->toDateTimeString() ? ['id' => (int) $last->id, 'n' => (int) $last->items, 'at' => \Illuminate\Support\Carbon::parse($last->created_at)->format('j F')] : null];
    }

    /** One item's place by its name: ['cat', 'sub', 'form', 'models', 'box', 'ask' => what is missing: '', phone, cable, charger or place]. */
    private static function look(array $x, array $models): array
    {
        $k = Kinds::read($x['n']);
        if (!$k) return ['cat' => null, 'sub' => '', 'form' => null, 'models' => [], 'box' => [null, null], 'ask' => 'place'];
        $by = Kinds::usual()[$k['cat']]['goes'] === 'model'; $fit = $by ? ($x['models'] ?: Kinds::fits($x['n'], $models)) : [];
        $box = $k['form'] ? RaAccessoryTypes::place($k['form'], $x) : [null, null];
        return ['cat' => $k['cat'], 'sub' => $k['sub'], 'form' => $k['form'], 'models' => $fit, 'box' => $box, 'ask' => match (true) { $by && !$fit => 'phone', $k['form'] && in_array(null, $box, true) => $k['form'] === 'cable' ? 'cable' : 'charger', default => '' }];
    }

    /** @return array{found: array<int, array>, ask: array<int, array>, mark: string} item id => its place, for the check page */
    public static function plan(int $shop): array
    {
        $cats = A::categories($shop); $items = A::items($shop); $roots = A::roots($cats); $mixed = array_flip(self::mixed($cats, $items)); $models = A::modelNames($shop); $found = $ask = [];
        foreach ($items as $id => $x) {
            $r = $roots[$x['c'] ?? 0] ?? 0;
            if (isset($mixed[$r])) { $p = self::look($x, $models) + ['n' => $x['n']]; if ($p['ask'] === '') $found[$id] = $p; else $ask[$id] = $p; continue; }
            // Already in its own place, but a cable or charger from before has no length or power yet.
            $form = $r ? A::goes($cats[$r], (int) $x['c']) : '';
            if (($form === 'cable' || $form === 'power') && in_array(null, $box = RaAccessoryTypes::place($form, $x), true))
                $ask[$id] = ['cat' => 'Chargers and cables', 'sub' => $cats[$r]['subs'][$x['c']], 'form' => $form, 'models' => [], 'box' => $box, 'ask' => $form === 'cable' ? 'cable' : 'charger', 'n' => $x['n'], 'stay' => (int) $x['c']];
        }
        return ['found' => $found, 'ask' => $ask, 'mark' => hash('sha256', json_encode([array_map(fn ($p) => [$p['n'], $p['cat'], $p['sub'], $p['models'], $p['box']], $found), array_keys($ask)]))];
    }

    /** For the check page. */
    public static function page(int $shop): array
    {
        $p = self::plan($shop); $groups = [];
        foreach ($p['found'] as $x) $groups[$x['cat']][] = $x['n'];
        $usual = Kinds::usual(); $cats = A::categories($shop); $name = [];
        foreach ($cats as $c) if ($c['usual']) $name[$c['usual']] ??= $c['n'];
        $out = [];
        foreach ($usual as $n => $_) if (isset($groups[$n])) $out[] = ['n' => $name[$n] ?? $n, 'items' => $groups[$n]];
        $boxes = [];
        foreach (['cable', 'power'] as $f) {
            $col = Kinds::table($f)['columns'];
            foreach ($cats as $c) foreach ($c['forms'] ?? [] as $id => $form) if ($form === $f) { $col = array_column(array_filter(RaAccessoryTypes::boxColumns($c, $id), fn ($x) => $x['on']), 'n', 'id'); break 2; }
            foreach (Kinds::table($f)['rows'] as $row => $_) foreach ($col as $k => $n) $boxes[$f][] = ['row' => $row, 'col' => (string) $k, 'n' => $n];
        }
        return ['groups' => $out, 'found' => count($p['found']), 'mark' => $p['mark'], 'boxes' => $boxes, 'ask' => array_map(fn ($id, $x) => ['id' => $id, 'n' => $x['n'], 'cat' => $x['cat'], 'ask' => $x['ask'], 'box' => $x['box'], 'fixed' => isset($x['stay'])], array_keys($p['ask']), $p['ask']),
            'cats' => array_values(array_map(fn ($n, $u) => ['k' => $n, 'n' => $name[$n] ?? $n, 'goes' => $u['goes']], array_keys(array_filter($usual, fn ($u) => $u['when'] !== 'find')), array_filter($usual, fn ($u) => $u['when'] !== 'find'))),
            'undo' => self::offer($shop, $cats, [])['undo']];
    }

    /**
     * The press. @param array<int, array{c: string, v?: ?string}> $answers item id => its category and, where asked, its phone or its cable
     * @return int how many items were sorted
     */
    public static function go(int $shop, int $user, string $mark, array $answers): int
    {
        return DB::transaction(function () use ($shop, $user, $mark, $answers) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $p = self::plan($shop);
            if (!hash_equals($p['mark'], $mark)) A::no('Your accessories have changed since you opened this page. Check the list again. Nothing was moved.', 'items');
            $move = $p['found']; $mine = Models::models($shop)->pluck('id')->flip()->all();
            foreach ($answers as $id => $a) if ($x = self::answer($p['ask'][$id] ?? A::no('That list has changed. Refresh the page.', 'items'), $a, $mine)) $move[$id] = $x;
            if (!$move) A::no('There is nothing to sort yet.', 'items');
            $n = self::move($shop, $user, $move);
            RaPriceGrades::audit($shop, $user, 'price_page.accessories_sorted', ['items' => $n]);
            return $n;
        }, 3);
    }

    /** One answer as a place, or null when it is only half an answer: that item stays where it is. */
    private static function answer(array $x, array $a, array $mine): ?array
    {
        $cat = (string) ($a['c'] ?? ''); $v = (string) ($a['v'] ?? ''); $u = Kinds::usual()[$cat] ?? null;
        if (isset($x['stay'])) { $cat = $x['cat']; $u = Kinds::usual()[$cat]; }
        if ($cat === '') return null;
        if (!$u || $u['when'] === 'find') A::no('Choose a category from the list.', 'items');
        $sub = $cat === $x['cat'] ? $x['sub'] : ''; $out = ['cat' => $cat, 'sub' => $sub, 'form' => null, 'models' => [], 'box' => [null, null]] + $x;
        if ($u['goes'] === 'any') return $out;
        if ($v === '') return null;
        if ($u['goes'] === 'model') return ctype_digit($v) && isset($mine[(int) $v]) ? ['models' => [(int) $v]] + $out : A::no('That model is not in your catalogue any more. Refresh the page.', 'items');
        [$form, $rest] = explode(':', $v, 2) + [1 => ''];
        if ($form === 'type' && !isset($x['stay']) && in_array($rest, $u['start'], true) && Kinds::form($rest) === 'any') return ['sub' => $rest] + $out;
        [$row, $col] = explode('|', $rest, 2) + [1 => ''];
        if (!in_array($form, ['cable', 'power'], true) || isset($x['stay']) && $form !== $x['form'] || !array_key_exists($row, Kinds::table($form)['rows']) || $col === '') A::no('Choose one from the list.', 'items');
        return ['sub' => isset($x['stay']) ? $x['sub'] : ($form === 'cable' ? 'Cable' : 'Plug charger'), 'form' => $form, 'box' => [$row, $col], 'chosen' => true] + $out;
    }

    /** @param array<int, array> $move item id => place. Keeps where everything was. */
    private static function move(int $shop, int $user, array $move): int
    {
        $before = A::categories($shop); $goes = DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->pluck('goes_with', 'id')->all(); $hidden = array_merge([], ...array_column($before, 'off'));
        $ids = array_keys($move); $was = $links = [];
        foreach (array_chunk($ids, 500) as $some) {
            foreach (DB::table('ra_catalog_product_details as d')->join('ra_products as p', 'p.id', '=', 'd.product_id')->where('d.ra_shop_id', $shop)->whereIn('d.product_id', $some)->get(['d.product_id', 'd.category_id', 'd.box_row', 'd.box_col', 'p.category']) as $d) $was[(int) $d->product_id] = $d;
            foreach (DB::table('ra_accessory_model_links')->where('ra_shop_id', $shop)->whereIn('product_id', $some)->get(['product_id', 'device_id']) as $l) $links[$l->product_id][] = (int) $l->device_id;
        }
        $to = $name = $log = $left = [];
        // New categories and types are made in their usual order.
        $order = []; foreach (Kinds::usual() as $n => $u) foreach (['', ...$u['start'], ...$u['more'], ...$u['tablet']] as $t) $order["$n\0$t"] = count($order);
        uasort($move, fn ($a, $b) => ($order["$a[cat]\0$a[sub]"] ?? 999) <=> ($order["$b[cat]\0$b[sub]"] ?? 999));
        foreach ($move as $id => $x) {
            if (isset($x['stay'])) $c = $x['stay'];
            else {
                $c = $to[$x['cat']."\0".$x['sub']] ??= A::ensureColumn($shop, $x['cat'], Kinds::usual()[$x['cat']]['goes'], $x['sub'])[0];
                $left[$was[$id]->category_id ?? 0] = 1;
            }
            $name[$c] ??= (string) DB::table('ra_catalog_categories')->where('id', $c)->value('name');
            $box = !empty($x['chosen']) ? $x['box'] : [$was[$id]->box_row, $was[$id]->box_col];
            DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $id)->update(['category_id' => $c, 'box_row' => $box[0], 'box_col' => $box[1], 'updated_at' => now()]);
            if (!isset($x['stay'])) DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->update(['category' => $name[$c]]);
            $new = array_values(array_diff($x['models'], $links[$id] ?? []));
            if ($new) A::link($shop, $id, $new);
            $log[] = ['i' => $id, 'c' => $was[$id]->category_id === null ? null : (int) $was[$id]->category_id, 't' => $was[$id]->category, 'b' => [$was[$id]->box_row, $was[$id]->box_col], 'to' => $c, 'l' => $new];
        }
        // A type that gets an item has its column, also when it was unticked before.
        $shown = array_values(array_intersect($hidden, array_values($to)));
        foreach ($shown as $c) RaAccessoryTypes::show($shop, $c);
        $made = array_values(array_diff(DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->pluck('id')->map(fn ($i) => (int) $i)->all(), array_map('intval', array_keys($goes))));
        // The website follows the same groups. An old list with nothing left in it goes off the page; the category itself is kept.
        $roots = A::roots($before); $wait = array_flip(array_map(fn ($d) => $d['c'], A::drafts($shop))); $set = [];
        foreach (A::categories($shop) as $c) if (!$c['set']) $set[$c['id']] = $c['goes'];
        foreach (array_unique(array_map(fn ($c) => $roots[$c] ?? 0, array_keys($left))) as $old) {
            if (!$old || !isset($before[$old])) continue;
            $all = [$old, ...array_keys($before[$old]['subs'])];
            if (!DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->whereIn('category_id', $all)->exists() && !array_intersect_key($wait, array_flip($all))) $set[$old] = null;
        }
        $cats = [];
        foreach ($set as $c => $g) if (array_key_exists($c, $goes) && $goes[$c] !== $g) { DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $c)->update(['goes_with' => $g, 'updated_at' => now()]); $cats[] = ['id' => (int) $c, 'was' => $goes[$c], 'now' => $g]; }
        DB::table('ra_accessory_sorts')->insert(['ra_shop_id' => $shop, 'user_id' => $user, 'items' => count($log), 'was' => json_encode(['items' => $log, 'cats' => $cats, 'made' => $made, 'shown' => $shown], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
        return count($log);
    }

    /**
     * Puts every item back in its old category. One the shop has moved by hand since then stays where the shop put it.
     * @return array{back: int, kept: int}
     */
    public static function undo(int $shop, int $user, int $id): array
    {
        return DB::transaction(function () use ($shop, $user, $id) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $s = DB::table('ra_accessory_sorts')->where('ra_shop_id', $shop)->orderByDesc('id')->first();
            if (!$s || (int) $s->id !== $id || $s->undone_at) A::no('That was undone already. Refresh the page.', 'items');
            $w = json_decode($s->was, true, 64, JSON_THROW_ON_ERROR); $back = $kept = 0;
            // Old types that were put away meanwhile come back with their items.
            $old = array_values(array_unique(array_filter(array_column($w['items'], 'c'))));
            foreach (array_chunk($old, 500) as $some) DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->whereIn('id', $some)->update(['active' => 1]);
            foreach ($w['items'] as $x) {
                $q = DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $x['i']);
                if ((int) (clone $q)->value('category_id') !== $x['to']) { $kept++; continue; }
                $q->update(['category_id' => $x['c'], 'box_row' => $x['b'][0], 'box_col' => $x['b'][1], 'updated_at' => now()]);
                DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $x['i'])->update(['category' => $x['t']]);
                if ($x['l']) DB::table('ra_accessory_model_links')->where('ra_shop_id', $shop)->where('product_id', $x['i'])->whereIn('device_id', $x['l'])->delete();
                $back++;
            }
            foreach ($w['cats'] as $c) DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $c['id'])->where(fn ($q) => $c['now'] === null ? $q->whereNull('goes_with') : $q->where('goes_with', $c['now']))->update(['goes_with' => $c['was'], 'updated_at' => now()]);
            foreach ($w['shown'] as $c) DB::table('ra_accessory_columns')->where('ra_shop_id', $shop)->where('category_id', $c)->where('col_key', '')->update(['is_on' => false]);
            // What the sort added goes off the page when nothing is in it. A type first, then its category.
            $wait = array_column(A::drafts($shop), 'c');
            foreach (array_reverse($w['made']) as $c) if (!in_array($c, $wait, true) && !DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('category_id', $c)->exists()
                && !DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('parent_id', $c)->where('active', 1)->exists()) DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $c)->update(['active' => 0, 'updated_at' => now()]);
            DB::table('ra_accessory_sorts')->where('id', $s->id)->update(['undone_at' => now(), 'updated_at' => now()]);
            RaPriceGrades::audit($shop, $user, 'price_page.accessories_unsorted', ['back' => $back, 'kept' => $kept]);
            return ['back' => $back, 'kept' => $kept];
        }, 3);
    }

    /** For a shop that starts with the usual categories: puts the accessories without a category where their name says. Fills in only what is empty. */
    public static function loose(int $shop): int
    {
        $models = A::modelNames($shop); $n = 0;
        foreach (A::items($shop) as $id => $x) {
            if ($x['c'] || !($k = Kinds::read($x['n']))) continue;
            $u = Kinds::usual()[$k['cat']];
            [$c] = A::ensureColumn($shop, $k['cat'], $u['goes'], $k['sub']);
            DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $id)->whereNull('category_id')->update(['category_id' => $c, 'updated_at' => now()]);
            if ($u['goes'] === 'model' && !$x['models']) A::link($shop, $id, Kinds::fits($x['n'], $models));
            $n++;
        }
        return $n;
    }
}
