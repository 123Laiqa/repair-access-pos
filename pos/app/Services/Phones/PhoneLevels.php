<?php

namespace App\Services\Phones;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** How many of each model can be sold, how many are promised, and the lowest number to keep. Also the trade price of a kind of phone. */
final class PhoneLevels
{
    private static function hash(array $x): string
    {
        return substr(hash('sha256', json_encode(array_map(fn ($v) => (string) $v, $x))), 0, 20);
    }

    /** Type, make, model, size and grade: the kinds on the Phone prices page. */
    public static function kind(object $u): string
    {
        return self::hash([$u->type, $u->make, $u->model, $u->capacity, $u->grade]);
    }

    /** @return array<string, int> kind => trade price */
    public static function trade(int $shop): array
    {
        return PhoneNames::on() ? DB::table('ra_phone_kinds')->where('ra_shop_id', $shop)->where('scope', 'trade')->whereNotNull('trade_pence')->pluck('trade_pence', 'kind')->map(fn ($p) => (int) $p)->all() : [];
    }

    public static function put(int $shop, int $user, string $scope, string $kind, string $name, ?int $value): void
    {
        DB::table('ra_phone_kinds')->updateOrInsert(['ra_shop_id' => $shop, 'scope' => $scope, 'kind' => $kind], ['name' => mb_substr($name, 0, 250), $scope === 'low' ? 'low_quantity' : 'trade_pence' => $value, 'updated_by' => $user, 'updated_at' => now()]);
        PhoneTrade::audit($shop, $user, $scope === 'low' ? 'phones.lowest_set' : 'phones.trade_price_set', ['kind' => $name, 'value' => $value]);
    }

    /** A lowest number or trade price follows its phones when their make, model or grade gets a new name. One that is there under the new name already wins. */
    public static function rename(int $shop, array $old, array $new): void
    {
        if (!PhoneNames::on()) return;
        $of = function (array $x) {
            $model = $x['model'].(($x['specs'] ?? '') !== '' ? " ($x[specs])" : '');
            return ['low' => [self::hash(array_map('mb_strtolower', [$x['make'], $model, $x['capacity'] ?? ''])), trim("$x[make] $model ".($x['capacity'] ?? ''))],
                'trade' => [self::hash([$x['type'] ?? '', $x['make'], $model, $x['capacity'] ?? '', $x['grade'] ?? '']), PhoneStock::name(['colour' => ''] + $x)]];
        };
        $to = $of($new);
        foreach ($of($old) as $scope => [$kind]) {
            if ($kind === $to[$scope][0]) continue;
            $at = fn (string $k) => DB::table('ra_phone_kinds')->where('ra_shop_id', $shop)->where('scope', $scope)->where('kind', $k);
            if ($at($to[$scope][0])->exists()) $at($kind)->delete();
            else $at($kind)->update(['kind' => $to[$scope][0], 'name' => mb_substr($to[$scope][1], 0, 250), 'updated_at' => now()]);
        }
    }

    /**
     * Every model the shop knows. Available: in Stock and not reserved online. Committed: still to go out on open customer orders.
     * Final: what is left after those orders. Below zero means more is promised than is here. $days adds what was sold and came back in that time.
     */
    public static function models(int $shop, array $branches, int $days = 0, bool $variants = false): Collection
    {
        $units = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('status', PhoneMoves::owned())->groupBy('ra_product_id', 'status')->selectRaw('ra_product_id as p, status, COUNT(*) as n')->get();
        $web = DB::table('ra_stripe_stock_reservations as r')->join('ra_serial_units as u', fn ($j) => $j->on('u.serial', '=', 'r.serial')->on('u.ra_shop_id', '=', 'r.ra_shop_id'))->where('r.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches)->where('r.status', 'reserved')->where('u.status', 'in_stock')->groupBy('u.ra_product_id')->selectRaw('u.ra_product_id as p, COUNT(DISTINCT u.id) as n')->pluck('n', 'p');
        $want = PhoneOrders::on() ? DB::table('ra_phone_order_lines as l')->join('ra_phone_orders as o', 'o.id', '=', 'l.ra_phone_order_id')->where('o.ra_shop_id', $shop)->whereIn('o.ra_branch_id', $branches)->where('o.status', 'open')->whereColumn('l.quantity', '>', 'l.picked')->groupBy('l.ra_product_id')->selectRaw('l.ra_product_id as p, SUM(l.quantity - l.picked) as n')->pluck('n', 'p') : collect();
        $low = PhoneNames::on() ? DB::table('ra_phone_kinds')->where('ra_shop_id', $shop)->where('scope', 'low')->pluck('low_quantity', 'kind') : collect();
        $out = [];
        $all = DB::table('ra_products as p')->leftJoin('ra_phone_products as k', fn ($join) => $join->on('k.ra_product_id', '=', 'p.id')->where('k.ra_shop_id', $shop))->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('p.serialized', 1)
            ->get(['p.id', 'p.name', 'k.make', 'k.model', 'k.capacity', 'k.specs', 'd.brand', ...($variants ? ['k.type', 'k.grade', 'k.colour'] : [])])->keyBy('id');
        $key = [];
        foreach ($all as $p) {
            $x = $p->model === null ? [(string) $p->brand, $p->name, ''] : [(string) $p->make, $p->model.($p->specs ? " ($p->specs)" : ''), (string) $p->capacity];
            $key[$p->id] = $h = self::hash(array_map('mb_strtolower', $x));
            $out[$h] ??= ['kind' => $h, 'make' => $x[0], 'model' => $x[1], 'capacity' => $x[2], 'sold' => 0, 'returned' => 0, 'aside' => 0, 'available' => 0, 'committed' => 0, 'low' => isset($low[$h]) ? (int) $low[$h] : null];
            if ($variants) foreach (['type', 'grade', 'colour'] as $field) {
                if (trim((string) $p->$field) !== '') $out[$h][$field][$p->$field] = true;
            }
        }
        // Keep the minimum and the quantities at model level, even with several grades.
        if ($variants) foreach ($out as $h => $row) foreach (['type', 'grade', 'colour'] as $field) {
            $out[$h][$field] = implode(', ', array_keys($row[$field] ?? []));
        }
        foreach ($units as $u) if (isset($key[$u->p])) $out[$key[$u->p]][$u->status === 'in_stock' ? 'available' : 'aside'] += (int) $u->n;
        foreach ($web as $p => $n) if (isset($key[$p])) { $out[$key[$p]]['available'] -= (int) $n; $out[$key[$p]]['aside'] += (int) $n; }
        foreach ($want as $p => $n) if (isset($key[$p])) $out[$key[$p]]['committed'] += (int) $n;
        if ($days) {
            $now = now('Europe/London');
            [$sold, $back] = PhoneReports::turnover($shop, $branches, $now->copy()->subDays($days - 1)->format('Y-m-d'), $now->format('Y-m-d'));
            foreach (['sold' => $sold, 'returned' => $back] as $k => $n) foreach ($n as $p => $q) if (isset($key[$p])) $out[$key[$p]][$k] += (int) $q;
        }
        return collect($out)->map(fn ($x) => $x + ['final' => $f = $x['available'] - $x['committed'], 'is_low' => $x['low'] !== null && $f <= $x['low']])->sortBy(fn ($x) => mb_strtolower($x['make'].' '.$x['model'].' '.$x['capacity']), SORT_NATURAL)->values();
    }

    /** For the dashboard. Nothing is counted for a shop that has set no lowest numbers. */
    public static function low(int $shop, array $branches): int
    {
        if (!PhoneNames::on() || !DB::table('ra_phone_kinds')->where('ra_shop_id', $shop)->where('scope', 'low')->whereNotNull('low_quantity')->exists()) return 0;
        return self::models($shop, $branches)->where('is_low', true)->count();
    }
}
