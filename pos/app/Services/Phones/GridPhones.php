<?php

namespace App\Services\Phones;

use App\Services\AgentPro\EvaVoice;
use App\Services\DevicePrices\RaDevicePriceSheet as Devices;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use App\Services\TradeSite\TradeSite;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The price grid and the phones in stock (owner, 30 Dec 2026). A phone may have its own sale price beside its IMEI, and that one is used ahead
 * of the grid. This finds the phones whose own price is not the grid's, so the person can choose: use the grid price, or keep the phone's own.
 * A grid change never changes a phone's price by itself. A new price on the phones does reach the product's price: see lead().
 */
final class GridPhones
{
    /** One of the switches in config/ra_phone_layout.php, for a shop on the phone trader menu. */
    public static function switched(string $switch, int $shop): bool
    {
        return EvaVoice::named((string) config("ra_phone_layout.$switch"), $shop) && PhoneTrade::shop($shop) && PhoneRules::on() && PhoneRules::shop($shop)['menu'] === 'trade';
    }

    public static function on(int $shop): bool
    {
        return self::switched('prices', $shop);
    }

    /** May this person be asked, and choose? The same people who may change phone prices. */
    public static function for(?object $u): bool
    {
        return PhoneTrade::for($u) && self::on((int) $u->ra_shop_id) && PhoneRules::may($u, 'prices');
    }

    /**
     * The price pages are filled from the shop's list of models, so a trader whose phones only ever came in by IMEI saw an empty grid there
     * (customer's report, 31 Dec 2026). This is what the page shows below its own grid: every kind of phone in stock, a row for each model and
     * size, a column for each grade, with the phones' own price and how many there are. Reads only, and only this person's branches.
     * @return array{grades: list<string>, rows: list<array{name: string, n: int, cells: array<string, array{n: int, low: ?int, high: ?int}>}>, n: int, prices: string}|null
     */
    public static function shown(?object $u, ?string $route, ?string $tab = null): ?array
    {
        if (!in_array($route, ['ra.price-grid', 'ra.grid.devices', 'ra.prices'], true) || ($route === 'ra.prices' && $tab !== 'buy') || !PhoneTrade::for($u)) return null;
        $shop = (int) $u->ra_shop_id;
        $kinds = PhoneReports::kinds($shop, \App\Models\RaBranch::availableTo($u)->pluck('id')->all(), 'own');
        if ($kinds->isEmpty()) return null;
        $grades = $kinds->pluck('grade')->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $rows = $kinds->groupBy(fn ($k) => mb_strtolower($k['make'].'|'.$k['model'].'|'.$k['capacity']))->map(function ($g) {
            $cells = $g->groupBy('grade')->map(fn ($c) => ['n' => (int) $c->sum('have'), 'low' => $c->whereNotNull('low')->min('low'), 'high' => $c->whereNotNull('high')->max('high')])->all();
            return ['name' => trim($g[0]['make'].' '.$g[0]['model'].' '.$g[0]['capacity']), 'n' => (int) $g->sum('have'), 'cells' => $cells];
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        return ['grades' => array_map('strval', $grades), 'rows' => $rows, 'n' => (int) $kinds->sum('have'), 'prices' => PhoneRules::may($u, 'prices') && \Illuminate\Support\Facades\Route::has('ra.phones.rates') ? route('ra.phones.rates') : ''];
    }

    /**
     * Phones in stock with a price that is not the grid's.
     * $only: ['cells' => [['d' => model id, 'g' => GB, 'key' => grade, 'c' => colour], ...]] or ['products' => [ids]], or empty for every phone.
     * @return array{rows: list<array>, phones: int, elsewhere: int, colours: list<array>, off: list<array>}
     *   rows: key, name, colour, n, from, to, new, below (how many cost more than the new price), web (the trade website's own price, when it is not the grid's)
     *   elsewhere: phones like these at branches this person doesn't work at. colours: colours with their own price on the grid. off: phones the grid has no price for.
     */
    public static function find(int $shop, array $branches, array $only = []): array
    {
        $kinds = self::kinds($shop, $only['products'] ?? null);
        $places = self::places($shop, $kinds, isset($only['products']));
        $colours = [];
        if (isset($only['cells'])) {
            $want = [];
            foreach ($only['cells'] as $c) $want[self::cell((int) $c['d'], (int) $c['g'], (string) $c['key'])][] = Devices::fold($c['c'] ?? '');
            $places = array_filter($places, function ($p) use ($want, &$colours) {
                foreach ($p['cell'] ? $want[$p['cell']] ?? [] : [] as $c) {
                    if ($c !== '' && $c !== $p['fold']) continue;
                    // The price for all colours changed, and this colour keeps the one the shop gave it.
                    if ($c === '' && $p['shared'] && $p['new'] && $p['new'] !== $p['shared']) $colours[$p['cell'].$p['fold']] = ['colour' => $p['colour'], 'price' => $p['new']];
                    return true;
                }
                return false;
            });
        }
        $out = ['rows' => [], 'phones' => 0, 'elsewhere' => 0, 'colours' => array_values($colours), 'off' => []];
        $units = self::units($shop, array_keys($places));
        $web = self::web($shop, array_keys($places));
        foreach ($units->groupBy('ra_product_id') as $id => $all) {
            $p = $places[$id];
            $mine = $all->whereIn('ra_branch_id', $branches)->values();
            if (!$p['new']) {
                if ($mine->isNotEmpty()) $out['off'][] = ['name' => $mine[0]->group, 'colour' => (string) $mine[0]->colour, 'n' => $mine->count(), 'why' => $p['why']];
                continue;
            }
            $differs = fn ($u) => $u->price !== $p['new'];
            $out['elsewhere'] += $all->whereNotIn('ra_branch_id', $branches)->filter($differs)->count();
            $rest = $mine->filter($differs)->values();
            $site = collect($web[$id] ?? [])->first(fn ($v) => $v !== $p['new']);
            if ($rest->isEmpty() && ($site === null || $mine->isEmpty())) continue;
            $out['phones'] += $rest->count();
            $out['rows'][] = ['key' => $id.'-'.substr(hash('sha256', json_encode([$p['new'], $site, $rest->map(fn ($u) => [(int) $u->id, $u->price])->all()])), 0, 24),
                'name' => $mine[0]->group, 'colour' => (string) $mine[0]->colour, 'n' => $rest->count(), 'from' => $rest->min('price'), 'to' => $rest->max('price'), 'new' => $p['new'],
                'below' => $rest->filter(fn ($u) => $u->cost !== null && $u->cost > $p['new'])->count(), 'web' => $site, 'ids' => $rest->pluck('id')->map(fn ($v) => (int) $v)->all()];
        }
        usort($out['rows'], fn ($a, $b) => strnatcasecmp($a['name'].' '.$a['colour'], $b['name'].' '.$b['colour']));
        return $out;
    }

    /**
     * Gives the chosen phones the grid's price. A choice names the exact phones and prices the person was shown, so anything that has changed since is
     * shown to them again and nothing is saved.
     * @return array{phones: int, web: int}
     */
    public static function update(int $shop, array $branches, int $user, array $keys): array
    {
        $ids = array_values(array_unique(array_map(fn ($k) => (int) strtok((string) $k, '-'), $keys)));
        return DB::transaction(function () use ($shop, $branches, $user, $keys, $ids) {
            DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get('id');
            $units = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $ids)->whereIn('status', PhoneMoves::owned())->orderBy('id')->lockForUpdate()->pluck('id');
            foreach ($units->chunk(500) as $some) DB::table('ra_unit_details')->whereIn('ra_serial_unit_id', $some->all())->orderBy('ra_serial_unit_id')->lockForUpdate()->get('ra_serial_unit_id');
            $rows = array_column(self::find($shop, $branches, ['products' => $ids])['rows'], null, 'key');
            if (array_diff($keys, array_keys($rows))) PhoneTrade::no('These phones or prices have changed since you opened this. Nothing was saved. Look at them again.', 'keys');
            $n = $web = 0;
            foreach (array_unique($keys) as $k) {
                $x = $rows[$k];
                foreach ($x['ids'] as $id) PhoneStock::set($shop, $id, $user, 'sale', $x['new']);
                $n += $x['n'];
                if ($x['web'] !== null) $web += self::follow($shop, (int) strtok((string) $k, '-'));
                PhoneTrade::audit($shop, $user, 'phones.grid_price', ['kind' => trim($x['name'].' '.$x['colour']), 'pence' => $x['new'], 'phones' => $x['n'], 'website' => $x['web'] !== null]);
            }
            self::lead($shop, $user, $ids);
            return ['phones' => $n, 'web' => $web];
        }, 3);
    }

    /**
     * The other way round: a new price on the phones reaches the product's own price too, which Products, the price lists, the price grid and the
     * website show. Only when every phone of that product in stock, at every branch, has the one price. One phone priced by itself among others
     * changes nothing but that phone. $kind: the whole kind was priced, so colours on the grid with none in stock that shared the old price move along.
     * Returns how many products changed.
     */
    public static function lead(int $shop, int $user, array $products, bool $kind = false): int
    {
        if (!$products || !self::on($shop)) return 0;
        return DB::transaction(function () use ($shop, $user, $products, $kind) {
            $was = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $products)->orderBy('id')->lockForUpdate()->pluck('price_pence', 'id');
            $places = $kind ? self::places($shop, self::kinds($shop, $products), false) : [];
            $set = $cells = [];
            foreach (self::units($shop, $was->keys()->all())->groupBy('ra_product_id') as $id => $all) {
                $p = $all->pluck('price')->unique()->values();
                if ($p->count() !== 1 || $p[0] <= 0) continue;
                if ((int) $was[$id] !== (int) $p[0]) $set[(int) $id] = (int) $p[0];
                if ($c = $places[$id]['cell'] ?? null) $cells[$c] = [$places[$id]['shared'], (int) $p[0]];
            }
            foreach ($cells as $c => [$old, $new]) {
                if (!$old || $old === $new) continue;
                [$d, $g, $key] = explode('|', $c, 3);
                $ids = array_diff(Devices::cellProducts($shop, (int) $d, (int) $g, $key), $was->keys()->all());
                foreach (DB::table('ra_products as p')->where('p.ra_shop_id', $shop)->whereIn('p.id', $ids)->where('p.price_pence', $old)->whereNotExists(fn ($q) => $q->from('ra_serial_units as u')->whereColumn('u.ra_product_id', 'p.id')->whereIn('u.status', PhoneMoves::owned()))->orderBy('p.id')->lockForUpdate()->pluck('p.id') as $id) { $set[(int) $id] = $new; $was[$id] = $old; }
            }
            foreach ($set as $id => $pence) {
                DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $id)->update(['price_pence' => $pence, 'updated_at' => now()]);
                PhoneTrade::audit($shop, $user, 'phones.product_price', ['product_id' => $id, 'was' => (int) $was[$id], 'pence' => $pence]);
            }
            return count($set);
        }, 3);
    }

    // ---------------------------------------------------------------- what the grid says for each kind of phone

    /** The kinds of phone in stock, one row for each product. */
    private static function kinds(int $shop, ?array $ids): Collection
    {
        return DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->leftJoin('ra_phone_products as k', 'k.ra_product_id', '=', 'p.id')
            ->where('u.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)->whereIn('u.status', PhoneMoves::owned())->when($ids !== null, fn ($q) => $q->whereIn('p.id', $ids))->distinct()->orderBy('p.id')
            ->get(['p.id', 'p.price_pence', 'p.is_active', 'd.channel', 'd.device_id', 'd.storage_gb', 'd.condition', 'd.colour', 'k.make', 'k.model', 'k.capacity', 'k.grade', 'k.colour as kcolour'])->unique('id')->values();
    }

    private static function cell(int $device, int $gb, string $key): string
    {
        return "$device|$gb|$key";
    }

    /**
     * Where each kind sits on the grid, and the grid's price for it. A phone that came in before its model was in the shop's list has no link to it,
     * so its make, model, size and grade are read instead.
     * @return array<int, array{cell: ?string, new: ?int, shared: ?int, colour: string, fold: string, why: string}>
     */
    private static function places(int $shop, Collection $kinds, bool $each): array
    {
        if ($kinds->isEmpty()) return [];
        $grades = Devices::buyKeys($shop);
        $models = Models::models($shop)->keyBy('id');
        $named = [];
        foreach ($models as $m) $named[mb_strtolower($m->maker)."\0".Models::modelKey($m->maker, $m->model)] ??= (int) $m->id;
        $at = [];
        foreach ($kinds as $k) {
            $gb = (int) $k->storage_gb ?: (preg_match('/^(\d+)\s*(GB|TB)$/i', trim((string) $k->capacity), $x) ? (int) $x[1] * (strtoupper($x[2]) === 'TB' ? 1024 : 1) : 0);
            $device = (int) $k->device_id ?: ($k->make !== null ? $named[mb_strtolower($k->make)."\0".Models::modelKey((string) $k->make, (string) $k->model)] ?? 0 : 0);
            $grade = trim((string) ($k->condition ?: $k->grade));
            $at[$k->id] = [$device, $gb, $grades[Devices::fold($grade)] ?? null, $grade];
        }
        $devices = array_unique(array_filter(array_column($at, 0)));
        $rows = Devices::rows($shop, $models->only($devices)->values(), [], false);
        $grid = [];
        foreach ($rows as $d => $some) foreach ($some as $x) if ($x['buy']) $grid[self::cell((int) $d, (int) $x['size'], $x['key'])] = $x;
        $out = [];
        foreach ($kinds as $k) {
            [$device, $gb, $key, $grade] = $at[$k->id];
            $colour = trim((string) ($k->colour ?: $k->kcolour));
            $cell = $device && $key ? self::cell($device, $gb, $key) : null;
            $x = $cell ? $grid[$cell] ?? null : null;
            $own = null;
            foreach ($x['colours'] ?? [] as $name => $price) if ($price && Devices::fold((string) $name) === Devices::fold($colour)) $own = (int) $price;
            $new = $own ?? ($x ? (int) $x['buy'] : null);
            // The grid moves this very product, so what it charges is the grid's price.
            // The other price grid shows every product by itself, whatever its grade.
            if (($x || $each) && $k->device_id && $k->channel === 'buy' && $k->is_active && $k->price_pence > 0) $new = (int) $k->price_pence;
            $out[(int) $k->id] = ['cell' => $cell, 'new' => $new, 'shared' => $x ? (int) $x['buy'] : null, 'colour' => $colour, 'fold' => Devices::fold($colour),
                'why' => match (true) { !$device => 'This model is not in your list of models.', !$key => $grade === '' ? 'No grade.' : "“{$grade}” is not a grade on the price grid.", default => 'No price on the grid yet.' }];
        }
        return $out;
    }

    private static function units(int $shop, array $products): Collection
    {
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->pluck('id')->all();
        $out = collect();
        foreach (array_chunk($products, 500) as $some) $out = $out->concat(PhoneStock::dress($shop, PhoneStock::query($shop, $branches)->whereIn('u.status', PhoneMoves::owned())->whereIn('u.ra_product_id', $some)->orderBy('u.id')->get()));
        return $out;
    }

    // ---------------------------------------------------------------- the trade website's own prices

    private static function lines(int $shop, array $products): ?\Illuminate\Database\Query\Builder
    {
        $site = $products ? TradeSite::forStock($shop) : null;
        if (!$site) return null;
        $keys = [];
        foreach ($products as $id) foreach ([null, ...array_keys(PhoneTrade::TAXES)] as $tax) $keys[] = TradeSite::key((int) $id, $tax);
        return DB::table('ra_trade_site_lines')->where('ra_trade_site_id', $site->id)->whereIn('line_key', $keys)->whereNotNull('price_pence');
    }

    /** @return array<int, list<int>> product => the prices the owner typed for it on the trade website */
    private static function web(int $shop, array $products): array
    {
        $out = [];
        foreach (array_chunk($products, 200) as $some) foreach (self::lines($shop, $some)?->get(['line_key', 'price_pence']) ?? [] as $l) $out[(int) $l->line_key][] = (int) $l->price_pence;
        return $out;
    }

    /** The website goes back to following the phones' own price. */
    private static function follow(int $shop, int $product): int
    {
        return (int) self::lines($shop, [$product])?->update(['price_pence' => null, 'updated_at' => now()]);
    }
}
