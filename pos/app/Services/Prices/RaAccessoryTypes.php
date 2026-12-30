<?php

namespace App\Services\Prices;

use App\Services\Prices\{RaAccessoryKinds as Kinds, RaPriceAccessories as A};
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * The types a shop sells (30 Dec 2026): ticking one gives it a column, unticking only takes it out of the table. Also the two tables that do
 * not go by model: cables by length and plug chargers by power. Items, prices and stock are never changed here.
 */
final class RaAccessoryTypes
{
    /** @return array<int, array<string, object>> category id => column key => what the shop chose */
    public static function own(int $shop): array
    {
        $out = [];
        foreach (DB::table('ra_accessory_columns')->where('ra_shop_id', $shop)->orderBy('id')->get() as $x) $out[(int) $x->category_id][$x->col_key] = $x;
        return $out;
    }

    /** What RaPriceAccessories::categories() adds for one category. */
    public static function about(array $cat, Collection $subs, array $own): array
    {
        $forms = [];
        if ($cat['goes'] === 'plug') { foreach ($subs as $s) $forms[(int) $s->id] = $s->goes_with ?: Kinds::form($s->name); $forms[$cat['id']] = 'any'; }
        $off = $tab = [];
        foreach ([$cat['id'], ...array_keys($cat['subs'])] as $id) if ($x = $own[$id][''] ?? null) { if (!$x->is_on) $off[] = $id; if ($x->for_tablets) $tab[] = $id; }
        return ['types' => true, 'usual' => Kinds::which($cat['n']), 'forms' => $forms, 'off' => $off, 'tab' => $tab, 'own' => array_intersect_key($own, $forms)];
    }

    // ---------------------------------------------------------------- "Chargers and cables": one type at a time

    /** @return list<array{string, int}> each type with its layout; the category's own items last */
    public static function parts(array $cat, int $sub): array
    {
        if ($sub && isset($cat['forms'][$sub])) return [[$cat['forms'][$sub], $sub]];
        return array_map(fn ($id, $f) => [$f, $id], array_keys($cat['forms']), $cat['forms']);
    }

    /** The line and column of an item or a waiting price: [line or null, column or null]. The shop's own choice first, then its name. */
    public static function place(string $form, array $x): array
    {
        if (isset($x['draft'])) return ($x['g'] ?? '') === $form && str_contains($x['r'], '|') ? explode('|', $x['r'], 2) : [null, null];
        [$row, $col] = $x['bx'] ?? [null, null];
        if ($row !== null && $col !== null) return [$row, $col];
        [$r, $c] = Kinds::box($form, $x['n']);
        return [$row ?? $r, $col ?? $c];
    }

    /** Where a seller's cable or plug charger belongs, or null when its name leaves something out. */
    public static function lineOf(string $name): ?string
    {
        $form = Kinds::read($name)['form'] ?? null;
        if (!$form) return null;
        [$row, $col] = Kinds::box($form, $name);
        return $row !== null && $col !== null ? Kinds::boxKey($form, $row, $col) : null;
    }

    /** The columns of one table: [['id' key, 'n' name, 'on']], the usual ones first. */
    public static function boxColumns(array $cat, int $c): array
    {
        $own = $cat['own'][$c] ?? []; unset($own['']);
        $out = [];
        foreach (Kinds::table($cat['forms'][$c])['columns'] as $k => $n) { $x = $own[$k] ?? null; $out[] = ['id' => (string) $k, 'n' => $x->name ?? $n, 'on' => !$x || $x->is_on]; unset($own[$k]); }
        foreach ($own as $k => $x) $out[] = ['id' => (string) $k, 'n' => (string) $x->name, 'on' => (bool) $x->is_on];
        return $out;
    }

    /** A cable or charger table: [columns, rows, the items and waiting prices whose name does not say where they go]. */
    public static function boxes(array $cat, int $c, array $items, array $drafts): array
    {
        $form = $cat['forms'][$c]; $all = self::boxColumns($cat, $c); $known = array_column($all, 'on', 'id'); $rows = []; $lost = [];
        foreach (Kinds::table($form)['rows'] as $n => $note) $rows[RaPriceGrades::fold($n)] = ['k' => $n, 'n' => $n, 'note' => $note, 'cells' => []];
        foreach ($items + $drafts as $k => $x) {
            if ($x['c'] !== $c) continue;
            [$row, $col] = self::place($form, $x);
            if ($row === null || $col === null || !isset($known[$col])) { $lost[] = $k; continue; }
            $f = RaPriceGrades::fold($row); $rows[$f] ??= ['k' => $row, 'n' => $row, 'note' => null, 'cells' => []];
            // An item stands before a price that waits for the same box.
            if (isset($x['draft']) && isset($rows[$f]['cells'][$col])) continue;
            $rows[$f]['cells'][$col][] = $k;
        }
        return [array_values(array_map(fn ($x) => ['id' => $x['id'], 'n' => $x['n'], 'c' => $c, 'f' => $form], array_filter($all, fn ($x) => $x['on']))), array_values($rows), $lost];
    }

    /** The key of an empty box: "c12|34", or with its column for these tables. */
    public static function mark(array $row, array $col): string
    {
        return 'c'.($col['c'] ?? $col['id']).'|'.$row['k'].(isset($col['f']) ? '|'.$col['id'] : '');
    }

    /** Checks a typed box "line|column" and gives it in the table's own spelling. */
    public static function boxRow(array $root, int $c, string $r, array $drafts): string
    {
        if (!str_contains($r, '|')) {
            // A price that was typed for a plug before: it may still be changed or taken away.
            foreach ($drafts as $d) if ($d['c'] === $c && RaPriceGrades::fold($d['r']) === RaPriceGrades::fold($r)) return $d['r'];
            A::no('This table has changed. Refresh the page.', 'value');
        }
        [$row, $col] = explode('|', $r, 2);
        $x = self::boxOf($root, $c, $row, $col);
        return $x['box_row'].'|'.$x['box_col'];
    }

    /** What to keep on an item for its line and column. Empty means: go by the name. */
    public static function boxOf(array $root, int $c, string $row, string $col): array
    {
        if ($col !== '' && !in_array($col, array_column(self::boxColumns($root, $c), 'id'), true)) A::no('That column is not in the table any more. Refresh the page.', 'value');
        if ($row !== '') {
            $row = str_replace('|', ' ', A::clean($row, 60, 'a line'));
            foreach (Kinds::table($root['forms'][$c])['rows'] as $n => $_) if (RaPriceGrades::fold($n) === RaPriceGrades::fold($row)) $row = $n;
        }
        return ['box_row' => $row === '' ? null : $row, 'box_col' => $col === '' ? null : $col];
    }

    public static function boxName(?array $root, int $c, string $form, string $r): string
    {
        [$row, $col] = explode('|', $r, 2) + [1 => ''];
        $n = $root && isset($root['forms'][$c]) && in_array($root['forms'][$c], ['cable', 'power'], true) ? array_column(self::boxColumns($root, $c), 'n', 'id')[$col] ?? $col : $col;
        return Kinds::boxName($form, $row, $col, $n);
    }

    /** Wireless and car chargers are short lists: the usual ones stand there with an empty box, unless unticked in Find accessories. */
    public static function withUsual(array $cat, int $c, array $picks, array $list): array
    {
        if (($cat['forms'][$c] ?? '') !== 'any' || !isset($cat['subs'][$c]) || !$cat['usual']) return $list;
        $have = [];
        foreach ($list as $x) if ($x['c'] === $c) $have[RaFindAccessories::rowKey('any', $x['n'] ?? $x['r'], true)] = 1;
        foreach (Kinds::items($cat['usual']) as $t => $items) if (Kinds::base($t) === Kinds::base($cat['subs'][$c])) foreach ($items as $i) {
            $k = RaFindAccessories::rowKey('any', $i, true);
            if (!isset($have[$k]) && RaFindAccessories::on($picks, $c, $k)) $list[A::draftKey(['c' => $c, 'r' => $i])] = self::blank($c, $i);
        }
        return $list;
    }

    private static function blank(int $c, string $r): array
    {
        return ['draft' => true, 'c' => $c, 'r' => $r, 'p' => null, 'lp' => null, 'q' => false, 'h' => false, 'ch' => false, 'ok' => false, 'new' => false, 'st' => false, 'g' => 'any'];
    }

    // ---------------------------------------------------------------- types that go by model

    /** Is this type for tablets? By its name, or because the shop added it while looking at tablets. */
    private static function tablet(array $cat, int $id, string $n): bool
    {
        return in_array($id, $cat['tab'], true) || str_starts_with(Kinds::base($n), 'tablet ');
    }

    /**
     * The columns for phones or for tablets, without the types the shop unticked. A type with an item for one of these models always has its
     * column. For tablets a usual type the shop has no column for yet is there too, and is made when its first price is typed.
     */
    public static function columns(array $cat, array $columns, Collection $models, array $items, array $drafts, bool $tablets, int $sub = 0): array
    {
        if ($sub) return $columns;
        $mine = $models->filter(fn ($m) => ($m->type === 'tablet') === $tablets)->pluck('id')->flip()->all(); $used = [];
        foreach ($items as $x) foreach ($x['models'] as $m) if (isset($mine[$m])) $used[$x['c'] ?? 0] = 1;
        foreach ($drafts as $d) if (ctype_digit((string) $d['r']) && isset($mine[(int) $d['r']])) $used[$d['c']] = 1;
        $out = array_values(array_filter($columns, fn ($c) => !in_array($c['id'], $cat['off'], true) && (isset($used[$c['id']]) || ($c['id'] === $cat['id'] ? !$tablets || !$cat['usual'] : self::tablet($cat, $c['id'], $c['n']) === $tablets))));
        if ($tablets && $cat['usual']) {
            $have = array_map(Kinds::base(...), $cat['subs']);
            foreach (Kinds::usual()[$cat['usual']]['tablet'] as $t) if (!in_array(Kinds::base($t), $have, true)) $out[] = ['id' => '~'.$cat['usual'].'/'.$t, 'n' => $t];
        }
        return $out;
    }

    /** "Types you sell": [['id' or null, 'n', 'on']]. @param array $shown the ids of the columns there are now */
    public static function ticks(array $cat, array $shown, bool $tablets): array
    {
        $out = []; $done = []; $u = $cat['usual'] ? Kinds::usual()[$cat['usual']] : null;
        $by = []; foreach ($cat['subs'] as $id => $n) $by[Kinds::base($n)] ??= $id;
        foreach ($u ? ($tablets ? $u['tablet'] : [...$u['start'], ...$u['more']]) : [] as $t) {
            $id = $by[Kinds::base($t)] ?? null; $done[$id ?? 0] = 1;
            $out[] = ['id' => $id, 'n' => $id ? $cat['subs'][$id] : $t, 'on' => in_array($id ?? '~'.$cat['usual'].'/'.$t, $shown, true)];
        }
        foreach ($cat['subs'] as $id => $n) if (!isset($done[$id]) && (self::tablet($cat, $id, $n) === $tablets || in_array($id, $shown, true))) $out[] = ['id' => $id, 'n' => $n, 'on' => in_array($id, $shown, true)];
        return $out;
    }

    /**
     * Ticks, unticks, names or renames one type or one column of a cable or charger table.
     * @param array{cat: int, sub?: ?int, id?: ?string, name?: ?string, on: bool, tablets?: bool} $d
     */
    public static function save(int $shop, int $user, array $d): void
    {
        DB::transaction(function () use ($shop, $user, $d) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $cat = A::categories($shop)[$d['cat']] ?? A::no('That category is not on the page any more. Refresh the page.');
            $sub = (int) ($d['sub'] ?? 0); $id = (string) ($d['id'] ?? ''); $name = isset($d['name']) ? A::clean($d['name'], 60) : null; $on = (bool) $d['on'];
            if (in_array($cat['forms'][$sub] ?? '', ['cable', 'power'], true)) {
                $cols = self::boxColumns($cat, $sub);
                if ($id !== '' && !in_array($id, array_column($cols, 'id'), true)) A::no('That column is not in the table any more. Refresh the page.');
                if ($name !== null) foreach ($cols as $c) if ($c['id'] !== $id && RaPriceGrades::fold($c['n']) === RaPriceGrades::fold($name)) A::no("You already have $name.");
                if ($id === '') { if ($name === null) A::no('Write a name.'); if (count($cols) >= 12) A::no('A table can have up to 12 columns.'); $id = 'own'.(1 + count($cols)); while (in_array($id, array_column($cols, 'id'), true)) $id .= 'a'; }
                self::put($shop, $sub, $id, ['is_on' => $on] + ($name !== null ? ['name' => $name] : []));
            } else {
                if ($cat['goes'] === 'plug') A::no('This list has no columns.');
                if ($id !== '' && !isset($cat['subs'][(int) $id])) A::no('That type is not in the table any more. Refresh the page.');
                if ($id === '') {
                    if ($name === null) A::no('Write a name.');
                    foreach ($cat['subs'] as $s => $n) if (RaPriceGrades::fold($n) === RaPriceGrades::fold($name)) $id = (string) $s;
                    if ($id === '') { $id = (string) A::ensure($shop, $cat['id'], $name); A::last($shop, $cat['id'], (int) $id); }
                    $usual = $cat['usual'] ? Kinds::usual()[$cat['usual']] : ['start' => [], 'more' => [], 'tablet' => []];
                    self::put($shop, (int) $id, '', ['is_on' => $on, 'for_tablets' => !empty($d['tablets']) && !in_array($name, [...$usual['start'], ...$usual['more']], true)]);
                } else {
                    // Ticked again: also when it was unticked in Find accessories.
                    if ($on && !in_array((int) $id, $cat['off'], true) && RaFindAccessories::ready()) DB::table('ra_accessory_picks')->where('ra_shop_id', $shop)->where('category_id', (int) $id)->where('is_on', 0)->delete();
                    $was = $cat['subs'][(int) $id]; $set = ['is_on' => $on];
                    if ($name !== null && $name !== $was) {
                        foreach ($cat['subs'] as $s => $n) if ($s !== (int) $id && RaPriceGrades::fold($n) === RaPriceGrades::fold($name)) A::no("You already have $name.");
                        // A tablet type stays one under its new name.
                        if (self::tablet($cat, (int) $id, $was)) $set['for_tablets'] = true;
                        A::rename($shop, (int) $id, $name);
                    }
                    self::put($shop, (int) $id, '', $set);
                }
            }
            RaPriceGrades::audit($shop, $user, 'price_page.accessory_type', ['category' => $cat['id'], 'sub' => $sub, 'column' => $id, 'name' => $name, 'on' => $on]);
        }, 3);
    }

    private static function put(int $shop, int $c, string $key, array $set): void
    {
        DB::table('ra_accessory_columns')->updateOrInsert(['ra_shop_id' => $shop, 'category_id' => $c, 'col_key' => $key], $set + ['updated_at' => now(), 'created_at' => now()]);
    }

    /** Shows a type again, when the shop ticks it in Find accessories. */
    public static function show(int $shop, int $c): void
    {
        DB::table('ra_accessory_columns')->where('ra_shop_id', $shop)->where('category_id', $c)->where('col_key', '')->update(['is_on' => true, 'updated_at' => now()]);
    }

    // ---------------------------------------------------------------- categories and types a shop does not have yet

    /** The categories under "You can add". */
    public static function canAdd(array $cats): array
    {
        $have = array_column($cats, 'usual');
        return array_values(array_filter(array_keys(Kinds::usual()), fn ($n) => Kinds::usual()[$n]['when'] === 'add' && !in_array($n, $have, true)));
    }

    /** The page of a category the shop has not used yet: its usual items with empty boxes. */
    public static function fresh(string $name): array
    {
        $out = [];
        foreach (Kinds::items($name) as $items) foreach ($items as $i) $out["c~$name/|$i"] = ['v' => $name, 'c' => 0] + self::blank(0, $i);
        return $out;
    }

    /** Makes the place "Category/Type" with its first price. Only for our own usual ones. */
    public static function make(int $shop, string $place): int
    {
        [$cat, $sub] = explode('/', $place, 2) + [1 => '']; $u = Kinds::usual()[$cat] ?? null;
        if (!$u || $u['when'] === 'find' || $sub !== '' && !in_array($sub, [...$u['start'], ...$u['more'], ...$u['tablet']], true)) A::no('That list has changed. Refresh the page.', 'value');
        $new = $sub === '' && !in_array($cat, array_column(A::categories($shop), 'usual'), true);
        [$c] = A::ensureColumn($shop, $cat, $u['goes'], $sub);
        // Its usual items stay on the page beside the one that was priced.
        if ($new && RaFindAccessories::ready()) DB::table('ra_accessory_picks')->insertOrIgnore(array_map(fn ($i) => ['ra_shop_id' => $shop, 'category_id' => $c, 'row_key' => RaFindAccessories::rowKey('any', $i, true), 'name' => $i, 'is_on' => 1, 'created_at' => now(), 'updated_at' => now()], array_merge(...array_values(Kinds::items($cat) ?: [[]]))));
        return $c;
    }

    // ---------------------------------------------------------------- counting

    /**
     * Every box on a shop's Accessories pages that could show a suggested price: [key => line]. Used to count what shows; reads only.
     * 'page' is what the shop sees now; 'tick' is what one more tick or tap would add.
     * @return array{page: array<string, array>, tick: array<string, array>}
     */
    public static function offered(int $shop, Collection $models): array
    {
        $types = Kinds::on($shop); $cats = A::categories($shop); $items = A::items($shop); $drafts = A::drafts($shop); $picks = RaFindAccessories::picks($shop); $page = $tick = [];
        foreach ($cats as $cat) foreach ($types && $cat['goes'] === 'plug' ? self::parts($cat, 0) : [[$cat['goes'], 0]] as [$goes, $part]) {
            if ($goes === 'any') {
                $in = $part ? [$part] : [$cat['id'], ...array_keys($cat['subs'])];
                $list = RaFindAccessories::list($shop, $picks, $in, array_filter($items + $drafts, fn ($x) => in_array($x['c'], $in, true)));
                if ($types) $list = self::withUsual($cat, $part, $picks, $list);
                $page += A::lines('any', $cats, [], [], $list, $types);
                if ($types && $cat['usual'] && !$part) foreach (Kinds::items($cat['usual']) as $some) foreach ($some as $i) $tick["t{$cat['id']}|$i"] = RaAccessorySuggest::line('any', $i, '', true);
                continue;
            }
            foreach ($goes === 'model' && $types ? $models->partition(fn ($m) => $m->type !== 'tablet') : [$models] as $n => $some) {
                if ($goes === 'cable' || $goes === 'power') [$columns, $rows] = self::boxes($cat, $part, $items, $drafts);
                else [$columns, $rows] = A::table($cat, $items, $drafts, $goes === 'model' ? $some->values() : null, $part);
                if ($types && $goes === 'model') {
                    $columns = self::columns($cat, $columns, $models, $items, $drafts, $n === 1);
                    foreach (self::ticks($cat, array_column($columns, 'id'), $n === 1) as $t) if (!$t['on']) foreach ($some as $m) $tick["t{$cat['id']}|{$t['n']}|$m->id"] = RaAccessorySuggest::line('model', $t['n'], (string) $m->id, true);
                }
                [$columns, $rows] = RaFindAccessories::trim($picks, $columns, $rows, $items + $drafts);
                $page += A::lines($goes, $cats, $columns, $rows, [], $types);
            }
        }
        if ($types && $cats) foreach (self::canAdd($cats) as $n) foreach (self::fresh($n) as $k => $x) $tick[$k] = RaAccessorySuggest::line('any', $x['r'], '', true);
        return ['page' => $page, 'tick' => $tick];
    }
}
