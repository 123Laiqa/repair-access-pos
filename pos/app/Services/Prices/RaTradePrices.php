<?php

namespace App\Services\Prices;

use App\Http\Controllers\RaPriceGridController;
use App\Services\RaPriceLists;
use App\Services\RaTradeInvites;
use App\Services\RaTradeLines;
use App\Support\RaBrandOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * A trader's own Trade prices page (27 Dec 2026): a column for each of the price lists it already has, and one for its website.
 * The lists stay in RaPriceLists: this page only shows and fills them. A connected shop gets its own level's price through
 * RaTradeBuying and never the name or price of another; nothing here is sent to a shop, a website or a customer.
 */
final class RaTradePrices
{
    public const TABS = ['parts' => ['part', 'Parts'], 'phones' => ['device', 'Phones'], 'accessories' => ['accessory', 'Accessories']];
    public const PER_PAGE = 50;

    public static function on(?object $u): bool
    {
        return $u && $u->ra_status === 'active' && in_array($u->ra_role, RaPriceLists::MANAGERS, true) && $u->ra_shop_id
            && RaPriceGrades::on((int) $u->ra_shop_id) && RaPriceLists::available() && Schema::hasTable('ra_catalog_product_details') && RaTradeInvites::isTrader((int) $u->ra_shop_id);
    }

    /** Shops whose prices are kept in their own app: shown here, changed there. */
    public static function lookOnly(int $shop): bool
    {
        return in_array($shop, array_map('intval', (array) config('ra_spt.shop_ids', [])), true) || \App\Services\AgentPro\EvaVoice::named((string) config('ra_mobile_staff.read_only_shops', '0'), $shop);
    }

    /** The shops that buy from this trader, with the level picked for each. */
    public static function shops(int $trader): Collection
    {
        if (!Schema::hasTable('ra_trade_shop_links')) return collect();
        $lists = RaPriceLists::lists($trader)->keyBy('id');
        return DB::table('ra_trade_shop_links as l')->join('ra_shops as s', 's.id', '=', 'l.ra_shop_id')->where('l.trader_shop_id', $trader)->orderBy('s.name')
            ->get(['l.ra_shop_id as id', 's.name', 'l.price_list_id'])->each(fn ($x) => $x->level = $lists->has($x->price_list_id) ? (int) $x->price_list_id : null);
    }

    /** @return list<array{k: string, n: string, by: string, web: bool}> the columns, the shop's own customers last */
    public static function columns(int $shop, bool $app, bool $both): array
    {
        $on = self::shops($shop)->countBy('level');
        $people = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNotNull('price_list_id')->groupBy('price_list_id')->selectRaw('price_list_id, COUNT(*) as n')->pluck('n', 'price_list_id');
        $say = fn (int $n, string $one) => $n.' '.$one.($n === 1 ? '' : 's');
        $out = RaPriceLists::lists($shop)->sortBy('id')->filter(fn ($l) => !$both || ($l->basis === 'app') === $app)
            ->map(fn ($l) => ['k' => 'l'.$l->id, 'n' => $l->name, 'by' => ($n = (int) ($on[$l->id] ?? 0)) || !($p = (int) ($people[$l->id] ?? 0)) ? $say($n, 'shop') : $say($p, 'customer'), 'web' => false])->values()->all();
        return array_merge($out, [['k' => $app ? 'app' : 'web', 'n' => $app ? 'App' : 'Website', 'by' => 'Your own customers', 'web' => true]]);
    }

    public static function both(int $shop): bool
    {
        return RaPriceLists::lists($shop)->contains('basis', 'app') || DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNotNull('app_price_pence')->exists();
    }

    /** Every product of one tab with its device: [id, model id, model, type, brand, part name]. */
    private static function products(int $shop, string $tab): Collection
    {
        $all = DB::table('ra_products as p')->leftJoin('ra_catalog_product_details as d', fn ($j) => $j->on('d.product_id', '=', 'p.id')->on('d.ra_shop_id', '=', 'p.ra_shop_id'))
            ->leftJoin('ra_catalog_devices as m', fn ($j) => $j->on('m.id', '=', 'd.device_id')->on('m.ra_shop_id', '=', 'p.ra_shop_id'))
            ->leftJoin('ra_device_brands as b', fn ($j) => $j->on('b.id', '=', 'm.device_brand_id')->on('b.ra_shop_id', '=', 'm.ra_shop_id'))
            ->leftJoin('ra_device_types as t', fn ($j) => $j->on('t.id', '=', 'm.device_type_id')->on('t.ra_shop_id', '=', 'm.ra_shop_id'))
            ->where('p.ra_shop_id', $shop)->where('p.is_active', 1)
            ->get(['p.*', 'd.channel', 'd.brand as own_brand', 'm.id as model_id', 'm.model', 'm.device_type', 'b.name as brand', 't.name as type']);
        return $all->filter(fn ($p) => (RaTradeLines::lineOf($p, $p->channel) ?? 'part') === self::TABS[$tab][0])->each(function ($p) {
            $p->model = trim((string) $p->model);
            $p->brand = trim((string) ($p->brand ?: $p->own_brand));
            $p->type = trim((string) ($p->type ?: $p->device_type));
            $p->part = RaPriceGridController::partName($p->name, $p->model, $p->category);
        });
    }

    /** One page of rows. A level with no price of its own for a part shows, greyed, what its shops pay now. */
    public static function page(int $shop, string $tab, array $in): array
    {
        $all = self::products($shop, $tab); $f = fn (string $k) => mb_strtolower(trim((string) ($in[$k] ?? ''))); $q = $f('q');
        $opts = fn (Collection $x) => $x->reject(fn ($n) => $n === '')->countBy(fn ($n) => mb_strtolower($n))->map(fn ($n, $k) => $x->first(fn ($v) => mb_strtolower($v) === $k));
        $types = $opts($all->pluck('type')); $type = isset($types[$f('type')]) ? $f('type') : '';
        $rows = $type === '' ? $all : $all->filter(fn ($p) => mb_strtolower($p->type) === $type);
        $brands = $opts($rows->pluck('brand'))->sortBy(fn ($n) => [RaBrandOrder::rank($n), mb_strtolower($n)]); $brand = isset($brands[$f('brand')]) ? $f('brand') : '';
        if ($brand !== '') $rows = $rows->filter(fn ($p) => mb_strtolower($p->brand) === $brand);
        $order = \App\Services\RepairPrices\RaRepairPriceSheet::models($shop)->pluck('id')->flip();
        $rows = $rows->sort(fn ($a, $b) => [$order[$a->model_id] ?? 1e9, RaBrandOrder::rank($a->brand)] <=> [$order[$b->model_id] ?? 1e9, RaBrandOrder::rank($b->brand)] ?: strnatcasecmp($b->model, $a->model) ?: strnatcasecmp($a->part, $b->part) ?: $a->id <=> $b->id);
        $models = $opts($rows->pluck('model')); $model = isset($models[$f('model')]) ? $f('model') : '';
        if ($model !== '') $rows = $rows->filter(fn ($p) => mb_strtolower($p->model) === $model);
        if ($q !== '') $rows = $all->filter(fn ($p) => collect(preg_split('/\s+/', $q))->every(fn ($w) => str_contains(mb_strtolower($p->name.' '.$p->model.' '.$p->sku), $w)));
        $pages = max(1, (int) ceil($rows->count() / self::PER_PAGE)); $page = min($pages, max(1, (int) ($in['page'] ?? 1)));
        $both = self::both($shop); $app = $both && ($in['prices'] ?? '') === 'app'; $cols = self::columns($shop, $app, $both);
        $shown = $rows->forPage($page, self::PER_PAGE)->values(); $lists = RaPriceLists::lists($shop)->keyBy('id'); $cells = [];
        foreach ($cols as $c) {
            if ($c['web']) {
                foreach ($shown as $p) $cells[$p->id][$c['k']] = $app ? [$p->app_price_pence, $p->website_price_pence ?? $p->price_pence] : [$p->website_price_pence, $p->price_pence];
                continue;
            }
            $l = $lists[(int) substr($c['k'], 1)]; $now = RaPriceLists::prices($shop, $l, $shown);
            $own = DB::table('ra_price_list_items')->where('ra_shop_id', $shop)->where('price_list_id', $l->id)->whereIn('ra_product_id', $shown->pluck('id'))->pluck('price_pence', 'ra_product_id');
            foreach ($shown as $p) $cells[$p->id][$c['k']] = [$own[$p->id] ?? null, $now[$p->id]];
        }
        return ['rows' => $shown->map(fn ($p) => ['id' => (int) $p->id, 'model' => $p->model, 'part' => $p->part, 'sku' => (string) $p->sku, 'cells' => $cells[$p->id] ?? []])->all(), 'columns' => $cols,
            'types' => $types->all(), 'brands' => $brands->all(), 'models' => $models->all(), 'type' => $type, 'brand' => $brand, 'model' => $model, 'q' => $q, 'page' => $page, 'pages' => $pages, 'both' => $both, 'app' => $app];
    }

    private static function no(string $say, string $field = 'value'): never { throw ValidationException::withMessages([$field => $say]); }

    private static function product(int $shop, int $id): object
    {
        return DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->where('is_active', 1)->lockForUpdate()->first() ?? self::no('This is not on your list any more. Refresh the page.');
    }

    private static function pence(string $v, bool $blank = false): ?int
    {
        $v = str_replace([',', '£', ' '], '', $v);
        if ($v === '' && $blank) return null;
        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $v) || ($p = (int) round((float) $v * 100)) < 1) self::no('Enter a price like 49.99.');
        return $p;
    }

    /** One price. Empty takes the level's own price away, so its rule applies again. @return array{0: ?int, 1: int} its own price and the one in use */
    public static function save(int $shop, int $user, int $product, string $column, string $value): array
    {
        $pence = self::pence($value, true);
        return DB::transaction(function () use ($shop, $user, $product, $column, $pence) {
            $p = self::product($shop, $product);
            if ($column === 'web' || $column === 'app') {
                $col = $column === 'web' ? 'website_price_pence' : 'app_price_pence'; $was = $p->{$col};
                DB::table('ra_products')->where('id', $p->id)->update([$col => $pence, 'updated_at' => now()]);
                $now = $pence ?? ($column === 'app' ? $p->website_price_pence : null) ?? $p->price_pence;
            } else {
                $l = RaPriceLists::find($shop, (int) substr($column, 1)) ?? self::no('This price level is not in use any more. Refresh the page.');
                $at = ['price_list_id' => $l->id, 'ra_product_id' => $p->id, 'ra_shop_id' => $shop]; $was = DB::table('ra_price_list_items')->where($at)->value('price_pence');
                if ($pence === null) DB::table('ra_price_list_items')->where($at)->delete();
                else DB::table('ra_price_list_items')->upsert([$at + ['price_pence' => $pence, 'created_at' => now(), 'updated_at' => now()]], ['price_list_id', 'ra_product_id'], ['price_pence', 'updated_at']);
                $now = RaPriceLists::prices($shop, $l, [$p])[$p->id];
            }
            RaPriceGrades::audit($shop, $user, 'trade_prices.changed', ['product_id' => (int) $p->id, 'column' => $column, 'before' => $was === null ? null : (int) $was, 'price_pence' => $pence]);
            return [$pence, (int) $now];
        });
    }

    /** A new name for one part. The model stays in front of it. */
    public static function rename(int $shop, int $user, int $product, string $part): string
    {
        $part = trim(preg_replace('/\s+/', ' ', $part));
        if (mb_strlen($part) < 2 || mb_strlen($part) > 60) self::no('Type a name of 2 to 60 letters.', 'part');
        return DB::transaction(function () use ($shop, $user, $product, $part) {
            $p = self::product($shop, $product);
            $d = DB::table('ra_catalog_product_details as d')->leftJoin('ra_catalog_devices as m', fn ($j) => $j->on('m.id', '=', 'd.device_id')->on('m.ra_shop_id', '=', 'd.ra_shop_id'))->where('d.ra_shop_id', $shop)->where('d.product_id', $p->id)->first(['m.model']);
            $model = trim((string) ($d->model ?? ''));
            $name = mb_substr($model !== '' && mb_stripos($p->name, $model) !== false && mb_stripos($part, $model) === false ? "$model $part" : $part, 0, 180);
            DB::table('ra_products')->where('id', $p->id)->update(['name' => $name, 'updated_at' => now()]);
            RaPriceGrades::audit($shop, $user, 'trade_prices.renamed', ['product_id' => (int) $p->id, 'before' => $p->name, 'name' => $name]);
            return $name;
        });
    }

    /** A new part or accessory. It needs a normal price first, so no connected shop can be offered it for nothing. */
    public static function add(int $shop, int $user, string $tab, int $model, string $part, string $price): int
    {
        $part = trim(preg_replace('/\s+/', ' ', $part)); $pence = self::pence($price);
        if (!isset(self::TABS[$tab]) || $tab === 'phones') self::no('Add phones on your Stock page.', 'part');
        if (mb_strlen($part) < 2 || mb_strlen($part) > 60) self::no('Type a name of 2 to 60 letters.', 'part');
        return DB::transaction(function () use ($shop, $user, $tab, $model, $part, $pence) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $m = $model ? DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $model)->first(['id', 'model', 'brand']) ?? self::no('Choose one of your models.', 'model') : null;
            if (!$m && $tab === 'parts') self::no('Choose the model it fits.', 'model');
            $name = mb_substr(trim(($m->model ?? '').' '.$part), 0, 180);
            if (DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) self::no('You already have '.$name.'.', 'part');
            $base = mb_substr(($tab === 'parts' ? 'PRT-' : 'ACC-').(strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-')) ?: 'ITEM'), 0, 90);
            for ($sku = $base, $n = 2; DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists();) $sku = $base.'-'.$n++;
            $now = ['created_at' => now(), 'updated_at' => now()];
            $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'sku' => $sku, 'category' => $tab === 'parts' ? 'Parts' : 'Accessories', 'barcode' => null, 'price_pence' => $pence, 'cost_pence' => 0,
                'vat_bps' => (int) (DB::table('ra_products')->where('ra_shop_id', $shop)->groupBy('vat_bps')->orderByRaw('COUNT(*) DESC')->value('vat_bps') ?? 2000), 'serialized' => 0, 'is_active' => 1, 'publish_website' => 0] + $now
                + (Schema::hasColumn('ra_products', 'product_line') ? ['product_line' => self::TABS[$tab][0]] : []));
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'device_id' => $m->id ?? null, 'channel' => $tab, 'brand' => $m ? mb_substr((string) $m->brand, 0, 100) : null] + $now);
            RaPriceGrades::audit($shop, $user, 'trade_prices.added', ['product_id' => $id, 'name' => $name, 'price_pence' => $pence]);
            return $id;
        });
    }

    /** A new level starts from the trade price (or the app price) until its own prices are typed. */
    public static function addLevel(int $shop, int $user, string $name, bool $app): int
    {
        $d = RaPriceLists::validateList(['name' => $name, 'basis' => $app ? 'app' : 'trade']);
        if (DB::table('ra_price_lists')->where('ra_shop_id', $shop)->whereRaw('LOWER(name) = ?', [mb_strtolower($d['name'])])->exists()) self::no('You already have a level with this name.', 'name');
        $id = (int) DB::table('ra_price_lists')->insertGetId($d + ['ra_shop_id' => $shop, 'active' => true, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
        RaPriceGrades::audit($shop, $user, 'price_list.created', ['price_list_id' => $id] + $d);
        return $id;
    }

    /** The level of one connected shop. What it may order stays as it is. */
    public static function pickLevel(int $trader, int $user, int $shop, int $level): void
    {
        if (!RaPriceLists::find($trader, $level)) self::no('Choose one of your price levels.', 'level');
        $n = DB::table('ra_trade_shop_links')->where('trader_shop_id', $trader)->where('ra_shop_id', $shop)->update(['price_list_id' => $level, 'offer_changed_at' => now(), 'offer_changed_by' => $user, 'updated_at' => now()]);
        if (!$n) self::no('This shop is not connected to you.', 'level');
        // The shop's own log says that its prices changed, and nothing about the level.
        RaPriceGrades::audit($trader, $user, 'trade_shop.level_picked', ['shop_id' => $shop, 'price_list_id' => $level]);
        RaPriceGrades::audit($shop, $user, 'trade_shop.prices_changed', ['trader_shop_id' => $trader]);
    }
}
