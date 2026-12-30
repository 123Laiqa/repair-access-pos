<?php

namespace App\Services\Prices;

use App\Services\AccessoryPrices\RaAccessoryPriceSheet as Names;
use App\Services\Prices\RaAccessoryKinds as Kinds;
use App\Services\RepairPrices\{RaPartSellers, RaRepairPriceSheet as Models};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * The Accessories tab of the one price page. The shop's own categories and subcategories; each category goes with phone models,
 * with a plug, or with any phone. A price belongs to an item, so one item that fits two models has one price. Typed prices wait
 * in ra_price_changes like the other tabs. An empty box is a draft: the item is made when Accessories goes live.
 */
final class RaPriceAccessories
{
    public const TAB = 'accessories';
    public const GOES = ['model' => 'Phone models', 'plug' => 'Plug type', 'any' => 'Any phone'];
    public const PLUGS = ['USB-C' => 'iPhone 15 and newer, most Android phones', 'Lightning' => 'iPhone 14 and older', 'Micro USB' => 'Older Android phones'];

    public static function on(int $shop): bool
    {
        return RaPriceGrades::on($shop) && Schema::hasColumn('ra_catalog_categories', 'goes_with');
    }

    public static function no(string $why, string $field = 'name'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    public static function clean(?string $s, int $max, string $what = 'a name'): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $s) ?? '');
        if (mb_strlen($s) < 2 || mb_strlen($s) > $max || preg_match('/[\p{Cc}\p{Cf}]/u', $s)) self::no("Write $what of 2 to $max letters.");
        return $s;
    }

    // ---------------------------------------------------------------- categories

    public static function live(int $shop)
    {
        return DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('active', 1)
            ->when(Schema::hasTable('ra_category_junk'), fn ($q) => $q->whereNotIn('id', DB::table('ra_category_junk')->where('ra_shop_id', $shop)->select('category_id')));
    }

    public static function guess(string $name): string
    {
        return preg_match('/\b(cases?|covers?|protectors?|protection|glass|skins?)\b/i', $name) ? 'model' : (preg_match('/\b(chargers?|charging|cables?|leads?|plugs?)\b/i', $name) ? 'plug' : 'any');
    }

    /** The shop's accessory categories in its own order: [root id => ['id','n','goes','set','shared','subs' => [id => name]]]. */
    public static function categories(int $shop): array
    {
        $all = self::live($shop)->orderByRaw('page_sort IS NULL')->orderBy('page_sort')->orderBy('name')->orderBy('id')->get(['id', 'parent_id', 'name', 'goes_with']);
        $use = DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->whereNotNull('category_id')->groupBy('category_id')
            ->selectRaw("category_id, SUM(CASE WHEN channel = 'accessories' THEN 1 ELSE 0 END) as a, SUM(CASE WHEN channel = 'accessories' THEN 0 ELSE 1 END) as b")->get()->keyBy('category_id');
        $out = []; $types = Kinds::on($shop); $own = $types ? RaAccessoryTypes::own($shop) : [];
        foreach ($all->whereNull('parent_id') as $c) {
            $subs = $all->where('parent_id', $c->id);
            $ids = [$c->id, ...$subs->pluck('id')];
            $sum = fn (string $k) => array_sum(array_map(fn ($i) => (int) ($use[$i]->$k ?? 0), $ids));
            if (!$c->goes_with && !$sum('a')) continue;
            $out[(int) $c->id] = ['id' => (int) $c->id, 'n' => $c->name, 'goes' => isset(self::GOES[$c->goes_with]) ? $c->goes_with : self::guess($c->name), 'set' => (bool) $c->goes_with, 'common' => RaAccessorySuggest::common($c->name, ...$subs->pluck('name')), 'shared' => $sum('b') > 0,
                'subs' => $subs->mapWithKeys(fn ($s) => [(int) $s->id => $s->name])->all()];
            if ($types) $out[(int) $c->id] += RaAccessoryTypes::about($out[(int) $c->id], $subs, $own);
        }
        return $out;
    }

    /** What the items of one column or subcategory go with. In "Chargers and cables" each type has its own layout. */
    public static function goes(array $root, int $c): string
    {
        return $root['forms'][$c] ?? $root['goes'];
    }

    /** [category id => its root id] */
    public static function roots(array $cats): array
    {
        $out = [];
        foreach ($cats as $id => $c) { $out[$id] = $id; foreach ($c['subs'] as $s => $n) $out[$s] = $id; }
        return $out;
    }

    /** The usual categories, for a shop that has none. Its accessories without a category are sorted in by their names. */
    public static function start(int $shop, int $user): int
    {
        return DB::transaction(function () use ($shop, $user) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            if (self::categories($shop)) return 0;
            $list = config('ra_price_page.accessories');
            if (Kinds::on($shop)) { $tab = Models::models($shop)->contains('type', 'tablet'); $list = array_values(array_filter(array_map(fn ($n, $c) => $c['when'] === 'start' ? [$n, $c['goes'], [...$c['start'], ...($tab ? $c['tablet'] : [])]] : null, array_keys(Kinds::usual()), Kinds::usual()))); }
            foreach ($list as $i => [$name, $goes, $subs]) {
                $id = self::ensure($shop, null, $name);
                DB::table('ra_catalog_categories')->where('id', $id)->update(['goes_with' => $goes, 'page_sort' => $i + 1]);
                foreach ($subs as $j => $s) DB::table('ra_catalog_categories')->where('id', self::ensure($shop, $id, $s))->update(['page_sort' => $j + 1]);
            }
            $n = self::sort($shop);
            RaPriceGrades::audit($shop, $user, 'price_page.accessory_categories_started', ['sorted' => $n]);
            return $n;
        }, 3);
    }

    public static function ensure(int $shop, ?int $parent, string $name): int
    {
        $id = self::live($shop)->where('parent_id', $parent)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
        return (int) ($id ?? DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop, 'parent_id' => $parent, 'name' => $name, 'channel' => 'accessories', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]));
    }

    /** A new type stands after the ones there are, when the shop has them in an order. */
    public static function last(int $shop, int $parent, int $id): void
    {
        $q = self::live($shop)->where('parent_id', $parent)->where('id', '!=', $id); $max = (int) (clone $q)->max('page_sort');
        if ($max || !$q->exists()) DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $id)->whereNull('page_sort')->update(['page_sort' => $max + 1]);
    }

    /** The column for this kind of accessory, made when the shop has none: [column id, what its category goes with]. */
    public static function ensureColumn(int $shop, string $name, string $goes, string $sub): array
    {
        $cats = self::categories($shop); $root = null;
        foreach ($cats as $c) if (RaPriceGrades::fold($c['n']) === RaPriceGrades::fold($name)) $root = $c;
        if (!$root && Kinds::on($shop)) foreach ($cats as $c) if (Kinds::which($c['n']) === $name) { $root = $c; break; }
        if (!$root) {
            $id = self::ensure($shop, null, $name);
            DB::table('ra_catalog_categories')->where('id', $id)->update(['goes_with' => $goes, 'page_sort' => 1 + (int) self::live($shop)->whereNull('parent_id')->max('page_sort')]);
            $root = ['id' => $id, 'goes' => $goes];
        }
        if ($sub === '') return [$root['id'], $root['goes']];
        // The shop may have this type under its own spelling.
        if (Kinds::on($shop)) foreach ($root['subs'] ?? [] as $id => $n) if (Kinds::base($n) === Kinds::base($sub)) return [$id, self::goes($root, $id)];
        $id = self::ensure($shop, $root['id'], $sub);
        if (Kinds::on($shop)) self::last($shop, $root['id'], $id);
        return [$id, Kinds::on($shop) && $root['goes'] === 'plug' ? Kinds::form($sub) : $root['goes']];
    }

    /** Puts accessories without a category where their name says, and links cases to the models they name. Only fills in what is empty. */
    public static function sort(int $shop): int
    {
        if (Kinds::on($shop)) return RaAccessorySort::loose($shop);
        $at = [];
        foreach (self::categories($shop) as $c) { $at[RaPriceGrades::fold($c['n'])] = [$c['id'], $c['goes']]; foreach ($c['subs'] as $id => $n) $at[RaPriceGrades::fold($n)] ??= [$id, $c['goes']]; }
        $same = config('ra_price_page.accessory_words');
        $models = self::modelNames($shop);
        $n = 0;
        foreach (self::items($shop) as $x) {
            if ($x['c']) continue;
            $kind = Names::kind($x['n'], $models)[1] ?? null;
            if (!$kind) foreach ($same as $to => $words) if (is_string($words) && preg_match('/\b(?:'.$words.')\b/i', $x['n'])) { $kind = $to; break; }
            $to = $kind ? ($at[RaPriceGrades::fold($same['is'][$kind] ?? $kind)] ?? null) : null;
            if (!$to) continue;
            DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $x['id'])->whereNull('category_id')->update(['category_id' => $to[0], 'updated_at' => now()]);
            if ($to[1] === 'model' && !$x['models']) self::link($shop, $x['id'], RaPartSellers::fits($x['n'], $models));
            $n++;
        }
        return $n;
    }

    public static function modelNames(int $shop): array
    {
        return Models::models($shop)->mapWithKeys(fn ($m) => [$m->id => trim(preg_replace('/[^a-z0-9.+]+/', ' ', mb_strtolower(Models::modelKey($m->brand, $m->model))))])->filter()->all();
    }

    public static function link(int $shop, int $product, array $models): void
    {
        DB::table('ra_accessory_model_links')->insertOrIgnore(array_map(fn ($d) => ['ra_shop_id' => $shop, 'product_id' => $product, 'device_id' => (int) $d, 'created_at' => now(), 'updated_at' => now()], array_values(array_unique($models))));
    }

    /**
     * Saves one category as the box shows it. Subcategories left out are hidden, and only when nothing is in them.
     * @param list<array{id?: ?int, n: string}> $subs in order
     */
    public static function saveCategory(int $shop, int $user, ?int $id, string $name, string $goes, array $subs): int
    {
        if (!isset(self::GOES[$goes])) self::no('Choose what it goes with.', 'goes');
        $name = self::clean($name, 60);
        $subs = array_map(fn ($s) => ['id' => (int) ($s['id'] ?? 0), 'n' => self::clean($s['n'] ?? '', 60, 'a subcategory name')], $subs);
        if (count(array_unique(array_map(fn ($s) => RaPriceGrades::fold($s['n']), $subs))) !== count($subs)) self::no('Two subcategories have the same name.');
        return DB::transaction(function () use ($shop, $user, $id, $name, $goes, $subs) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $cats = self::categories($shop);
            if ($id && !isset($cats[$id])) self::no('That category is not on the page any more. Refresh the page.');
            if (self::live($shop)->whereNull('parent_id')->where('id', '!=', (int) $id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) self::no("You already have $name.");
            $was = $id ? $cats[$id] : ['n' => null, 'subs' => [], 'goes' => $goes];
            if (!$id) {
                $id = self::ensure($shop, null, $name);
                DB::table('ra_catalog_categories')->where('id', $id)->update(['page_sort' => 1 + (int) self::live($shop)->whereNull('parent_id')->max('page_sort')]);
            } elseif ($was['n'] !== $name) self::rename($shop, $id, $name);
            DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $id)->update(['goes_with' => $goes, 'updated_at' => now()]);
            foreach (array_diff_key($was['subs'], array_flip(array_column($subs, 'id'))) as $gone => $n) {
                $some = DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('category_id', $gone)->count();
                if ($some) self::no("$n has $some ".($some === 1 ? 'item' : 'items').' in it. Move '.($some === 1 ? 'it' : 'them').' first.');
                DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $gone)->update(['active' => 0, 'updated_at' => now()]);
                foreach (self::changes($shop) as $x) if (($x->cell['c'] ?? 0) === $gone) DB::table('ra_price_changes')->where('id', $x->id)->delete();
            }
            foreach ($subs as $i => $s) {
                if ($s['id'] && !isset($was['subs'][$s['id']])) self::no('A subcategory is not on the page any more. Refresh the page.');
                $sid = $s['id'] ?: self::ensure($shop, $id, $s['n']);
                if ($s['id'] && $was['subs'][$sid] !== $s['n']) {
                    self::rename($shop, $sid, $s['n']);
                    // A new name does not change how its prices are laid out.
                    if (isset($was['forms'][$sid])) DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $sid)->update(['goes_with' => $was['forms'][$sid]]);
                }
                DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $sid)->update(['page_sort' => $i + 1]);
            }
            // A waiting price for a box that is no longer there would come back somewhere else.
            if ($was['goes'] !== $goes) foreach (self::changes($shop) as $x) if (isset($x->cell['c']) && ($x->cell['c'] === $id || isset($was['subs'][$x->cell['c']]))) DB::table('ra_price_changes')->where('id', $x->id)->delete();
            RaPriceGrades::audit($shop, $user, 'price_page.accessory_category', ['id' => $id, 'name' => $name, 'goes' => $goes, 'subs' => array_column($subs, 'n')]);
            return $id;
        }, 3);
    }

    public static function rename(int $shop, int $id, string $name): void
    {
        DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $id)->update(['name' => $name, 'updated_at' => now()]);
        DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('category_id', $id)->select('product_id'))->update(['category' => $name, 'updated_at' => now()]);
    }

    /** One place up in the list. */
    public static function up(int $shop, int $user, int $id): void
    {
        $cats = self::categories($shop); $ids = array_keys($cats);
        $at = array_search($id, $ids, true);
        if ($at === false) self::no('That category is not on the page any more. Refresh the page.');
        // Common and More are two lists: it moves past the one above it in its own list.
        for ($to = $at - 1; $to >= 0 && $cats[$ids[$to]]['common'] !== $cats[$id]['common'];) $to--;
        if ($to >= 0) { array_splice($ids, $at, 1); array_splice($ids, $to, 0, [$id]); }
        self::keepOrder($shop, $ids);
        RaPriceGrades::audit($shop, $user, 'price_page.accessory_order', ['ids' => $ids]);
    }

    private static function keepOrder(int $shop, array $ids): void
    {
        foreach ($ids as $i => $x) DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $x)->update(['page_sort' => $i + 1]);
    }

    // ---------------------------------------------------------------- items

    /** @return array<int, object> what is not live yet */
    public static function changes(int $shop): array
    {
        return DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', self::TAB)->orderBy('id')->get()->map(function ($x) {
            $x->cell = json_decode($x->cell, true);
            $x->price_pence = $x->price_pence === null ? null : (int) $x->price_pence;
            return $x;
        })->all();
    }

    private static function key(array $cell): string
    {
        return hash('sha256', isset($cell['i']) ? 'item'.$cell['i'] : 'new'.$cell['c']."\0".RaPriceGrades::fold($cell['r']));
    }

    public static function plug(?string $connector, string $name = ''): string
    {
        foreach ([(string) $connector, $name] as $i => $t) {
            if (preg_match('/micro[\s-]?usb|usb[\s-]?micro/i', $t)) return 'Micro USB';
            if (preg_match('/lightning|\b8[\s-]?pin\b/i', $t)) return 'Lightning';
            if (preg_match('/(usb|type)[\s-]*c\b/i', $t)) return 'USB-C';
            if (!$i && trim($t) !== '') return trim($t);
        }
        return '';
    }

    private static function products(int $shop)
    {
        return DB::table('ra_products as p')->join('ra_catalog_product_details as d', fn ($j) => $j->on('d.product_id', '=', 'p.id')->on('d.ra_shop_id', '=', 'p.ra_shop_id'))
            ->where('p.ra_shop_id', $shop)->where('d.channel', 'accessories')->where('p.is_active', 1)->where('p.serialized', 0)
            ->when(Schema::hasTable('ra_accessory_junk'), fn ($q) => $q->whereNotIn('p.id', DB::table('ra_accessory_junk')->where('ra_shop_id', $shop)->select('product_id')));
    }

    public static function fresh(int $shop): bool
    {
        return !self::products($shop)->where('p.publish_website', 1)->exists();
    }

    /**
     * Every accessory with the price as the page shows it: id, n name, c category id, models, plug, p price, lp live price, q quote, h hidden, ch waiting, new, st in stock.
     * @param ?list<int> $only
     */
    public static function items(int $shop, ?array $only = null, ?bool $fresh = null): array
    {
        $fresh ??= self::fresh($shop);
        $rows = self::products($shop)->when($only !== null, fn ($q) => $q->whereIn('p.id', $only))->orderBy('p.name')->orderBy('p.id')
            ->get(['p.id', 'p.name', 'p.price_pence', 'p.publish_website', 'p.ask_quote', 'd.category_id', 'd.connector', ...(($types = Kinds::on($shop)) ? ['d.box_row', 'd.box_col'] : [])]);
        $wait = [];
        foreach (self::changes($shop) as $x) if (isset($x->cell['i'])) $wait[$x->cell['i']] = $x;
        $links = []; $stock = [];
        foreach ($rows->pluck('id')->chunk(500) as $some) {
            foreach (DB::table('ra_accessory_model_links')->where('ra_shop_id', $shop)->whereIn('product_id', $some->all())->get(['product_id', 'device_id']) as $l) $links[$l->product_id][] = (int) $l->device_id;
            foreach (DB::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $some->all())->where('quantity', '>', 0)->distinct()->pluck('ra_product_id') as $i) $stock[$i] = true;
        }
        $out = [];
        foreach ($rows as $p) {
            $w = $wait[$p->id] ?? null;
            $has = $p->price_pence > 0;
            $out[(int) $p->id] = ['id' => (int) $p->id, 'n' => $p->name, 'c' => $p->category_id ? (int) $p->category_id : null, 'models' => $links[$p->id] ?? [], 'plug' => self::plug($p->connector, $p->name),
                'p' => $w ? $w->price_pence : ((int) $p->price_pence ?: null), 'lp' => (int) $p->price_pence ?: null, 'q' => $w ? (bool) $w->ask_quote : (bool) $p->ask_quote, 'h' => $w ? (bool) $w->hidden : $has && !$p->publish_website && !$fresh,
                'ch' => (bool) $w, 'ok' => $w && $w->checked, 'new' => !$w && $has && !$p->publish_website && $fresh, 'st' => isset($stock[$p->id])] + ($types ? ['bx' => [$p->box_row, $p->box_col]] : []);
        }
        return $out;
    }

    /** Prices typed in empty boxes: ["c{category}|{row}" => state], where row is a model id, a plug, or a name. */
    public static function drafts(int $shop): array
    {
        $out = []; $types = Kinds::on($shop);
        foreach (self::changes($shop) as $x) if (isset($x->cell['c'])) $out[self::draftKey($x->cell)] = ['draft' => true, 'c' => (int) $x->cell['c'], 'r' => $x->cell['r'], 'p' => $x->price_pence, 'lp' => null, 'q' => (bool) $x->ask_quote, 'h' => (bool) $x->hidden, 'ch' => true, 'ok' => (bool) $x->checked, 'new' => false, 'st' => false] + ($types ? ['g' => $x->cell['g'] ?? null] : []);
        return $out;
    }

    public static function draftKey(array $cell): string
    {
        return 'c'.$cell['c'].'|'.$cell['r'];
    }

    /** The rows of one category, as [columns, rows]. Rows: [['k','n','note','cells' => [category id => list of item ids or draft keys]]] */
    public static function table(array $cat, array $items, array $drafts, ?Collection $models, int $sub = 0): array
    {
        $in = array_filter($items, fn ($x) => $x['c'] === $cat['id'] || isset($cat['subs'][$x['c'] ?? 0]));
        $cols = $sub && isset($cat['subs'][$sub]) ? [$sub => $cat['subs'][$sub]] : $cat['subs'];
        // Items kept in the category itself have their own column.
        if (!$sub && (!$cat['subs'] || array_filter($in, fn ($x) => $x['c'] === $cat['id']))) $cols[$cat['id']] = $cat['subs'] ? 'Other' : $cat['n'];
        $rows = [];
        if ($cat['goes'] === 'model') foreach ($models ?? [] as $m) $rows[$m->id] = ['k' => (string) $m->id, 'n' => $m->model, 'note' => null, 'cells' => []];
        else {
            foreach (self::PLUGS as $p => $note) $rows[$p] = ['k' => $p, 'n' => "$p phones", 'note' => $note, 'cells' => []];
            foreach ([...array_column($in, 'plug'), ...array_map(fn ($d) => isset($cols[$d['c']]) ? (string) $d['r'] : '', $drafts)] as $p) if ($p !== '') $rows[$p] ??= ['k' => $p, 'n' => $p, 'note' => null, 'cells' => []];
            if (array_filter($in, fn ($x) => $x['plug'] === '')) $rows[''] = ['k' => '', 'n' => 'Plug not set', 'note' => 'Choose the plug with the pencil', 'cells' => []];
        }
        foreach ($in as $x) if (isset($cols[$x['c']])) foreach ($cat['goes'] === 'model' ? $x['models'] : [$x['plug']] as $r) if (isset($rows[$r])) $rows[$r]['cells'][$x['c']][] = $x['id'];
        foreach ($drafts as $k => $d) if (isset($cols[$d['c']], $rows[$d['r']])) $rows[$d['r']]['cells'][$d['c']] ??= [$k];
        return [array_map(fn ($id, $n) => ['id' => $id, 'n' => $n], array_keys($cols), $cols), array_values($rows)];
    }

    // ---------------------------------------------------------------- suggested and trade prices

    /** What each box is matched by: "c{column}|{row}" for a table, the item's own key for a list. */
    public static function lines(string $mode, array $cats, array $columns, array $rows, array $list, bool $types = false): array
    {
        $out = [];
        foreach ($rows as $r) foreach ($columns as $c) if ($r['k'] !== '' && !in_array($c['id'], $r['off'] ?? [], true)) {
            if (isset($c['f'])) $out[RaAccessoryTypes::mark($r, $c)] = [Kinds::boxKey($c['f'], (string) $r['k'], $c['id']), null, null];
            else $out["c{$c['id']}|{$r['k']}"] = RaAccessorySuggest::line($mode, $c['n'], (string) $r['k'], $types);
        }
        $roots = self::roots($cats);
        foreach ($list as $k => $x) {
            $root = $cats[$roots[$x['c'] ?? 0] ?? 0] ?? null; $sub = $root ? $root['subs'][$x['c']] ?? $root['n'] : '';
            $goes = $root ? self::goes($root, (int) $x['c']) : (isset($x['v']) ? 'any' : null);
            // An item for several models has no one price to compare with.
            if ($goes === 'model') { if (count($x['models'] ?? []) === 1) $out[$k] = RaAccessorySuggest::line('model', $sub, (string) $x['models'][0], $types); }
            elseif ($goes === 'plug') { if (($x['plug'] ?? $x['r'] ?? '') !== '') $out[$k] = RaAccessorySuggest::line('plug', $sub, $x['plug'] ?? $x['r'], $types); }
            elseif ($goes === 'cable' || $goes === 'power') { [$row, $col] = RaAccessoryTypes::place($goes, $x); if ($row !== null && $col !== null) $out[$k] = [Kinds::boxKey($goes, $row, $col), null, null]; }
            elseif ($goes) $out[$k] = RaAccessorySuggest::line('any', $x['n'] ?? $x['r'], '', $types);
        }
        return $out;
    }

    /** Low, medium and high for these lines: from the shop's own websites when it has its own price search, or else ours. */
    public static function suggested(int $shop, array $lines, Collection $models): array
    {
        $own = RaPriceSearch::prices($shop, self::TAB);
        if ($own === null) return RaAccessorySuggest::market($lines, $models, Kinds::on($shop));
        return array_filter(array_map(fn ($l) => $own[RaPriceSearch::lineKey($l)] ?? null, $lines));
    }

    /** Empty boxes with the suggested price. They wait for Go live like any other. @param array<int, array> $cats the categories to fill */
    public static function fill(int $shop, int $user, array $cats, int $sub, Collection $models, string $level, bool $go): int
    {
        $at = ['low' => 0, 'medium' => 1, 'high' => 2][$level]; $new = [];
        $items = self::items($shop); $drafts = self::drafts($shop); $picks = RaFindAccessories::picks($shop); $all = self::categories($shop);
        $types = Kinds::on($shop);
        foreach ($cats as $cat) foreach ($types && $cat['goes'] === 'plug' ? RaAccessoryTypes::parts($cat, $sub) : [[$cat['goes'], $sub]] as [$goes, $part]) {
            if ($goes === 'any') {
                $in = $part && (isset($cat['subs'][$part]) || isset($cat['forms'][$part])) ? [$part] : [$cat['id'], ...array_keys($cat['subs'])];
                $list = RaFindAccessories::list($shop, $picks, $in, array_filter($items + $drafts, fn ($x) => in_array($x['c'], $in, true)));
                if ($types) $list = RaAccessoryTypes::withUsual($cat, $part, $picks, $list);
                foreach (self::suggested($shop, self::lines('any', $all, [], [], $list, $types), $models) as $k => $m) if (!$list[$k]['p'] && $m[$at]) $new[$k] = [isset($list[$k]['draft']) ? ['c' => $list[$k]['c'], 'r' => $list[$k]['r'], 'g' => 'any'] : ['i' => (int) $k], $m[$at]];
                continue;
            }
            // Phones and tablets have their own types.
            foreach ($goes === 'model' && $types ? $models->partition(fn ($m) => $m->type !== 'tablet') : [$models] as $n => $some) {
                if ($types && $goes === 'model' && $some->isEmpty()) continue;
                if ($goes === 'cable' || $goes === 'power') [$columns, $rows] = RaAccessoryTypes::boxes($cat, $part, $items, $drafts);
                else [$columns, $rows] = self::table($cat, $items, $drafts, $goes === 'model' ? $some->values() : null, $part);
                if ($types && $goes === 'model') $columns = RaAccessoryTypes::columns($cat, $columns, $models, $items, $drafts, $n === 1, $part);
                [$columns, $rows] = RaFindAccessories::trim($picks, $columns, $rows, $items + $drafts);
                $m = self::suggested($shop, self::lines($goes, $all, $columns, $rows, [], $types), $models);
                foreach ($rows as $r) foreach ($columns as $c) {
                    $mark = RaAccessoryTypes::mark($r, $c); $price = $m[$mark][$at] ?? null; $has = $r['cells'][$c['id']] ?? [];
                    if (!$price || array_filter($has, fn ($k) => ($items[$k] ?? $drafts[$k])['p'])) continue;
                    if ($has) foreach ($has as $k) $new[$k] ??= [['i' => (int) $k], $price];
                    else $new[$mark] = [['c' => $c['c'] ?? $c['id'], 'r' => isset($c['f']) ? $r['k'].'|'.$c['id'] : (string) $r['k'], 'g' => $goes], $price];
                }
            }
        }
        // A type the shop had no column for yet gets one with its first price.
        if ($go) foreach ($new as $k => [$cell]) if (is_string($cell['c'] ?? 0)) $new[$k][0]['c'] = RaAccessoryTypes::make($shop, substr($cell['c'], 1));
        if ($go && $new) {
            foreach (array_chunk($new, 300) as $part) DB::table('ra_price_changes')->insertOrIgnore(array_map(fn ($x) => ['ra_shop_id' => $shop, 'tab' => self::TAB, 'cell_key' => self::key($x[0]), 'cell' => json_encode($x[0]), 'price_pence' => $x[1],
                'ask_quote' => 0, 'hidden' => 0, 'checked' => 0, 'user_id' => $user, 'created_at' => now(), 'updated_at' => now()], $part));
            RaPriceGrades::audit($shop, $user, 'price_page.filled', ['tab' => self::TAB, 'level' => $level, 'count' => count($new)]);
        }
        return count($new);
    }

    // ---------------------------------------------------------------- changing prices, not live yet

    /**
     * Keeps a change. $at is ['ids' => [...]] for items there are, or ['c' => category, 'r' => row] for an empty box.
     * @return array the items and drafts as they are now; a draft that is gone comes back as null
     */
    public static function change(int $shop, int $user, array $at, array $do): array
    {
        $price = array_key_exists('price', $do) ? (trim((string) $do['price']) === '' ? null : RaPricePage::money((string) $do['price'])) : false;
        return DB::transaction(function () use ($shop, $user, $at, $do, $price) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            if (empty($at['ids'])) return self::changeDraft($shop, $user, $at, $do, $price);
            $ids = array_values(array_unique(array_map('intval', $at['ids'])));
            $items = self::items($shop, $ids);
            if (count($items) !== count($ids)) self::no('An accessory is not on your list any more. Refresh the page.', 'value');
            $live = DB::table('ra_products')->whereIn('id', $ids)->get(['id', 'price_pence', 'ask_quote', 'publish_website'])->keyBy('id');
            $fresh = self::fresh($shop);
            foreach ($items as $id => $x) {
                $cell = ['i' => $id];
                if ($price === null) { self::drop($shop, $cell); continue; }
                $s = ['p' => $x['p'], 'q' => $x['q'], 'h' => $x['h'], 'ok' => $x['ok']];
                if ($price !== false) $s = ['p' => $price, 'q' => false, 'h' => $x['h'], 'ok' => false];
                $s = self::flags($s, $do);
                $l = $live[$id];
                $same = $s['p'] === ((int) $l->price_pence ?: null) && $s['q'] === (bool) $l->ask_quote && $s['h'] === ($l->price_pence > 0 && !$l->publish_website && !$fresh);
                $same && !$s['ok'] ? self::drop($shop, $cell) : self::put($shop, $user, $cell, $s);
            }
            return self::items($shop, $ids, $fresh);
        }, 3);
    }

    private static function flags(array $s, array $do): array
    {
        if (isset($do['quote'])) { $s['q'] = (bool) $do['quote']; if ($s['q']) $s['h'] = false; }
        if (isset($do['hidden'])) $s['h'] = (bool) $do['hidden'];
        if (isset($do['checked'])) $s['ok'] = (bool) $do['checked'];
        if (!$s['p']) self::no($s['q'] ? 'Type a price first. Your till needs it; customers will see "Ask for quote".' : 'Type a price first.', 'value');
        return $s;
    }

    private static function changeDraft(int $shop, int $user, array $at, array $do, int|null|false $price): array
    {
        if (!empty($at['place']) && Kinds::on($shop)) {
            if ($price === null) return [];
            $at['c'] = RaAccessoryTypes::make($shop, (string) $at['place']);
        }
        $cats = self::categories($shop);
        $c = (int) ($at['c'] ?? 0);
        $root = $cats[self::roots($cats)[$c] ?? 0] ?? self::no('That category is not on the page any more. Refresh the page.', 'value');
        $r = trim((string) ($at['r'] ?? '')); $goes = self::goes($root, $c);
        if ($goes === 'cable' || $goes === 'power') $r = RaAccessoryTypes::boxRow($root, $c, $r, self::drafts($shop));
        elseif ($goes === 'model') {
            if (!ctype_digit($r) || !Models::models($shop)->contains('id', (int) $r)) self::no('That model is not in your catalogue any more. Refresh the page.', 'value');
            $r = (string) (int) $r;
        } else $r = self::clean($r, $goes === 'plug' ? 40 : 120);
        $cell = ['c' => $c, 'r' => $r, 'g' => $goes];
        $key = self::draftKey($cell);
        if ($price === null) { self::drop($shop, $cell); return [$key => null]; }
        if ($goes === 'any' && !empty($at['new'])) foreach (self::items($shop) as $x) if ($x['c'] === $c && RaPriceGrades::fold($x['n']) === RaPriceGrades::fold($r)) self::no("You already have $r.");
        $old = null;
        foreach (self::drafts($shop) as $k => $d) if (self::key($d) === self::key($cell)) { $old = $d; $cell['r'] = $d['r']; $cell['g'] = $d['g'] ?? $cell['g']; $key = $k; }
        $s = $price !== false ? ['p' => $price, 'q' => false, 'h' => $old['h'] ?? false, 'ok' => false] : ['p' => $old['p'] ?? null, 'q' => $old['q'] ?? false, 'h' => $old['h'] ?? false, 'ok' => $old['ok'] ?? false];
        self::put($shop, $user, $cell, self::flags($s, $do));
        return [$key => self::drafts($shop)[$key]];
    }

    private static function put(int $shop, int $user, array $cell, array $s): void
    {
        DB::table('ra_price_changes')->updateOrInsert(['ra_shop_id' => $shop, 'tab' => self::TAB, 'cell_key' => self::key($cell)],
            ['cell' => json_encode($cell), 'price_pence' => $s['p'], 'ask_quote' => $s['q'], 'hidden' => $s['h'], 'checked' => $s['ok'], 'user_id' => $user, 'updated_at' => now(), 'created_at' => now()]);
    }

    private static function drop(int $shop, array $cell): void
    {
        DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', self::TAB)->where('cell_key', self::key($cell))->delete();
    }

    public static function waiting(int $shop): int
    {
        return DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', self::TAB)->count();
    }

    /** An item's name, place, models and plug. Saved at once: only prices wait. */
    public static function saveItem(int $shop, int $user, int $id, array $d): void
    {
        DB::transaction(function () use ($shop, $user, $id, $d) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $x = self::items($shop, [$id])[$id] ?? self::no('That accessory is not on your list any more. Refresh the page.');
            $cats = self::categories($shop);
            $root = $cats[self::roots($cats)[(int) $d['c']] ?? 0] ?? self::no('Choose a category.', 'c');
            $name = self::clean($d['name'], 180);
            $cat = $root['subs'][(int) $d['c']] ?? $root['n'];
            DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->update(['name' => $name, 'category' => $cat, 'updated_at' => now()]);
            $goes = self::goes($root, (int) $d['c']);
            $more = $goes === 'plug' && isset($d['plug']) ? ['connector' => trim($d['plug']) === '' ? null : self::clean($d['plug'], 40, 'a plug')] : [];
            if (Kinds::on($shop)) $more += $goes !== 'cable' && $goes !== 'power' ? ['box_row' => null, 'box_col' => null] : (isset($d['row']) || isset($d['col']) ? RaAccessoryTypes::boxOf($root, (int) $d['c'], (string) ($d['row'] ?? ''), (string) ($d['col'] ?? '')) : []);
            DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('product_id', $id)->update(['category_id' => (int) $d['c'], 'updated_at' => now()] + $more);
            if ($root['goes'] === 'model' && isset($d['models'])) {
                $mine = Models::models($shop)->pluck('id')->map(fn ($i) => (int) $i)->all();
                $want = array_values(array_unique(array_map('intval', $d['models'])));
                if (array_diff($want, $mine)) self::no('A model is not in your catalogue any more. Refresh the page.', 'models');
                // Links to models hidden from this page are kept.
                DB::table('ra_accessory_model_links')->where('ra_shop_id', $shop)->where('product_id', $id)->whereIn('device_id', array_diff($mine, $want))->delete();
                self::link($shop, $id, $want);
            }
            RaPriceGrades::audit($shop, $user, 'price_page.accessory', ['product_id' => $id, 'from' => $x['n'], 'to' => $name, 'category' => $cat]);
        }, 3);
    }

    // ---------------------------------------------------------------- the check, and going live

    public static function draftName(array $cell, array $cats, Collection $models): string
    {
        $root = $cats[self::roots($cats)[$cell['c']] ?? 0] ?? null;
        $sub = $root['subs'][$cell['c']] ?? $root['n'] ?? 'Accessory';
        return match ($cell['g'] ?? $root['goes'] ?? 'any') { 'cable', 'power' => RaAccessoryTypes::boxName($root, (int) $cell['c'], $cell['g'], (string) $cell['r']), 'model' => $sub.', '.($models[(int) $cell['r']]->model ?? 'model'), 'plug' => $sub.', '.$cell['r'], default => (string) $cell['r'] };
    }

    /** The same shape as the check of the other tabs. */
    public static function check(int $shop): array
    {
        $fresh = self::fresh($shop); $cats = self::categories($shop); $roots = self::roots($cats); $models = Models::models($shop)->keyBy('id');
        $all = []; $group = [];
        foreach (self::items($shop, null, $fresh) as $x) $all[] = $x + ['at' => ['ids' => [$x['id']]]];
        foreach (self::drafts($shop) as $d) if (isset($roots[$d['c']])) $all[] = ['n' => self::draftName($d + ['g' => self::goes($cats[$roots[$d['c']]], $d['c'])], $cats, $models), 'at' => ['c' => $d['c'], 'r' => $d['r']]] + $d;
        foreach ($all as $x) if ($x['p'] && $x['c']) $group[$x['c']][] = $x['p'];
        $mid = [];
        foreach ($group as $c => $p) if (count($p) >= 4) { sort($p); $mid[$c] = $p[intdiv(count($p), 2)]; }
        $times = max(1.2, (float) config('ra_price_page.odd_times'));
        $url = fn ($x) => route('ra.prices.accessories', ['q' => $x['n']]);
        $odd = $none = $hidden = $stock = $lost = $sample = []; $ready = 0; $new = 0;
        foreach ($all as $x) {
            if ($x['ch'] || $x['new']) $new++;
            if ($x['p'] && ($x['ch'] || $x['new']) && !$x['ok'] && ($m = $mid[$x['c']] ?? null) && ($x['p'] > $m * $times || $x['p'] < $m / $times))
                $odd[] = ['n' => $x['n'], 'why' => 'Much '.($x['p'] > $m ? 'higher' : 'lower').' than your other '.($cats[$roots[$x['c']]]['subs'][$x['c']] ?? $cats[$roots[$x['c']]]['n'] ?? '').' prices', 'p' => $x['p'], 'at' => $x['at']];
            if (!$x['p']) { $none[] = ['n' => $x['n'], 'id' => 0, 'url' => $url($x)]; continue; }
            if ($x['h']) { $hidden[] = ['n' => $x['n'], 'at' => $x['at']]; continue; }
            if (!$x['c'] || !isset($roots[$x['c']])) { $lost[] = ['n' => $x['n']]; continue; }
            if (!$x['st']) { $stock[] = ['n' => $x['n']]; continue; }
            $ready++;
            if (count($sample) < 7) $sample[] = [$x['n'], $x['q'] ? null : $x['p']];
        }
        return ['ready' => $ready, 'online' => $ready, 'waiting' => $new, 'fresh' => $fresh, 'odd' => array_slice($odd, 0, 30), 'odds' => count($odd), 'noPrice' => array_slice($none, 0, 5), 'noPrices' => count($none), 'hidden' => array_slice($hidden, 0, 5), 'hiddens' => count($hidden),
            'noStock' => array_slice($stock, 0, 5), 'noStocks' => count($stock), 'lost' => array_slice($lost, 0, 5), 'losts' => count($lost), 'sample' => $sample ? ['name' => 'Accessories', 'rows' => $sample] : null];
    }

    /** The first Go live takes the shop's own prices along, and fixes the categories and their order for the website. */
    public static function prepare(int $shop, int $user): int
    {
        if (self::fresh($shop)) foreach (array_chunk(array_filter(self::items($shop, null, true), fn ($x) => $x['new']), 300) as $some)
            DB::table('ra_price_changes')->insertOrIgnore(array_map(fn ($x) => ['ra_shop_id' => $shop, 'tab' => self::TAB, 'cell_key' => self::key(['i' => $x['id']]), 'cell' => json_encode(['i' => $x['id']]), 'price_pence' => $x['p'], 'ask_quote' => $x['q'], 'hidden' => false, 'checked' => false, 'user_id' => $user, 'created_at' => now(), 'updated_at' => now()], $some));
        $cats = self::categories($shop);
        self::keepOrder($shop, array_keys($cats));
        foreach ($cats as $c) if (!$c['set']) DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('id', $c['id'])->update(['goes_with' => $c['goes']]);
        return self::waiting($shop);
    }

    public static function step(int $shop, int $user, int $after, int $many = 20): array
    {
        $some = DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', self::TAB)->where('id', '>', $after)->orderBy('id')->limit($many)->get();
        $done = 0; $failed = []; $cats = null; $models = null;
        foreach ($some as $x) {
            $after = (int) $x->id;
            $cell = json_decode($x->cell, true);
            try {
                DB::transaction(function () use ($shop, $user, $x, $cell) {
                    self::apply($shop, $cell, (int) $x->price_pence, (bool) $x->ask_quote, (bool) $x->hidden);
                    // Typed again while this ran: that newer one stays, waiting.
                    DB::table('ra_price_changes')->where('id', $x->id)->where('price_pence', $x->price_pence)->where('ask_quote', $x->ask_quote)->where('hidden', $x->hidden)->delete();
                }, 3);
                $done++;
            } catch (ValidationException $e) {
                $cats ??= self::categories($shop); $models ??= Models::models($shop)->keyBy('id');
                $failed[] = ['n' => isset($cell['i']) ? (string) DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $cell['i'])->value('name') : self::draftName($cell, $cats, $models), 'why' => collect($e->errors())->flatten()->first()];
            }
        }
        $left = DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', self::TAB)->where('id', '>', $after)->count();
        if ($done) RaPriceGrades::audit($shop, $user, 'price_page.live', ['tab' => self::TAB, 'count' => $done]);
        return ['done' => $done, 'failed' => $failed, 'after' => $after, 'left' => $left];
    }

    private static function apply(int $shop, array $cell, int $price, bool $quote, bool $hidden): void
    {
        DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
        if ($price < 1) self::no('It has no price.', 'value');
        if (isset($cell['i'])) $ids = self::products($shop)->where('p.id', $cell['i'])->pluck('p.id')->all() ?: self::no('It is not on your accessories list any more.', 'value');
        else {
            $cats = self::categories($shop);
            $root = $cats[self::roots($cats)[$cell['c']] ?? 0] ?? self::no('Its category is gone.', 'value');
            $models = Models::models($shop)->keyBy('id');
            $goes = self::goes($root, (int) $cell['c']); $name = self::draftName(['g' => $goes] + $cell, $cats, $models);
            // A price typed for a plug before cables had lengths becomes an item of its own, with no length guessed.
            if (($cell['g'] ?? '') === 'plug' && $goes !== 'plug') { $goes = 'old'; $name = self::draftName($cell, $cats, $models); }
            if ($goes === 'model' && !isset($models[(int) $cell['r']])) self::no('Its model is not in your catalogue any more.', 'value');
            // Added on another screen meanwhile: price that one, never make a second.
            $ids = [];
            foreach (self::items($shop) as $x) if ($x['c'] === $cell['c'] && match ($goes) { 'model' => in_array((int) $cell['r'], $x['models'], true), 'plug' => $x['plug'] === $cell['r'], 'cable', 'power' => implode('|', RaAccessoryTypes::place($goes, $x)) === $cell['r'], default => RaPriceGrades::fold($x['n']) === RaPriceGrades::fold($goes === 'old' ? $name : $cell['r']) }) $ids[] = $x['id'];
            $ids = $ids ?: [self::create($shop, $root, $goes, $cell, $name, $price)];
        }
        $q = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids);
        (clone $q)->update(['price_pence' => $price, 'ask_quote' => $quote, 'publish_website' => !$hidden, 'updated_at' => now()]);
        // A separate website price would keep the old one online.
        (clone $q)->whereNotNull('website_price_pence')->update(['website_price_pence' => DB::raw('price_pence')]);
    }

    private static function create(int $shop, array $root, string $goes, array $cell, string $name, int $price): int
    {
        $base = mb_substr('ACC-'.(strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-')) ?: 'ITEM'), 0, 90);
        for ($sku = $base, $n = 2; DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists();) $sku = $base.'-'.$n++;
        $vat = (int) (self::products($shop)->groupBy('p.vat_bps')->orderByRaw('COUNT(*) DESC')->value('p.vat_bps') ?? 2000);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $sub = $root['subs'][$cell['c']] ?? $root['n'];
        $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => mb_substr($name, 0, 180), 'sku' => $sku, 'category' => $sub, 'barcode' => null, 'price_pence' => $price, 'cost_pence' => 0, 'vat_bps' => $vat, 'serialized' => 0, 'is_active' => 1, 'publish_website' => 0] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'accessories', 'category_id' => $cell['c'], 'accessory_type' => mb_substr($sub, 0, 80), 'connector' => match ($goes) { 'plug', 'old' => $cell['r'], 'cable' => Kinds::end(explode('|', $cell['r'])[0]), default => null }]
            + ($goes === 'cable' || $goes === 'power' ? array_combine(['box_row', 'box_col'], explode('|', $cell['r'], 2)) : []) + $now);
        if ($goes === 'model') self::link($shop, $id, [(int) $cell['r']]);
        return $id;
    }

    // ---------------------------------------------------------------- the website

    /** What the website needs, once the shop has set its categories up here: [category id => ['n','sub','goes','at']] and the list for its filters. */
    public static function forWebsite(int $shop): ?array
    {
        if (!self::on($shop)) return null;
        $cats = array_filter(self::categories($shop), fn ($c) => $c['set']);
        if (!$cats) return null;
        $by = []; $list = [];
        foreach ($cats as $c) {
            $by[$c['id']] = ['n' => $c['n'], 'sub' => '', 'goes' => $c['goes'], 'at' => count($by)];
            foreach ($c['subs'] as $id => $n) $by[$id] = ['n' => $c['n'], 'sub' => $n, 'goes' => $c['goes'], 'at' => count($by)];
            $list[] = ['n' => $c['n'], 'goes' => $c['goes'], 'subs' => array_values($c['subs'])];
        }
        return ['by' => $by, 'list' => $list];
    }
}
