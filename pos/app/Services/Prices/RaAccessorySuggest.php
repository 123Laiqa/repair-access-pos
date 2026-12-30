<?php

namespace App\Services\Prices;

use App\Services\AccessoryPrices\RaAccessoryPriceSheet as Names;
use App\Services\RaCommercialSettings;
use App\Services\RepairPrices\{RaPartSellers, RaRepairPriceSheet as Models};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Suggested and trade prices for the Accessories tab (27 Dec 2026). A line is one kind of accessory for one model or one plug, or one item
 * that fits any phone. Where nothing is known the page says so: a price is never made up, and never taken from another kind.
 */
final class RaAccessorySuggest
{
    /** What kind of accessory a name is, in one spelling: "Glass screen protector" and "Tempered glass" are the same. */
    public static function base(string $name, bool $types = false): string
    {
        if ($types) return RaAccessoryKinds::base($name);
        if (preg_match('/\b(magsafe|magnetic)\b/i', $name) && preg_match('/\b(case|cover)s?\b/i', $name)) return 'magnetic case';
        $k = Names::kind($name)[1] ?? null;
        if ($k === null || $k === 'Case') return RaPriceGrades::fold($name);
        return str_ends_with($k, ' cable') ? 'cable' : RaPriceGrades::fold($k);
    }

    /** The same, with its size or type when the name gives one: "Power bank 10,000 mAh". */
    public static function full(string $name, bool $types = false): string
    {
        if ($types && ($i = RaAccessoryKinds::item($name)) !== null) return $i;
        $k = Names::kind($name);
        return $k && $k[1] !== 'Case' && !in_array($k[2], [null, 'Any model'], true) ? RaPriceGrades::fold("$k[1] $k[2]") : ($k && $k[2] === 'Any model' ? self::base($name) : RaPriceGrades::fold($name));
    }

    /**
     * What a line is matched by: [item key, model id or null, plug or null].
     * @param string $column the column's name, or the item's own name when it fits any phone
     */
    public static function line(string $goes, string $column, string $row = '', bool $types = false): array
    {
        return match ($goes) { 'model' => [self::base($column, $types), (int) $row, null], 'plug' => [self::base($column, $types), null, $row], default => [self::full($column, $types), null, null] };
    }

    /**
     * Our own suggested prices for these lines. @param array<string, array> $lines key => line()
     * @return array<string, array{?int, ?int, ?int}> only the lines that have one
     */
    public static function market(array $lines, Collection $models, bool $types = false): array
    {
        if (!$lines || !Schema::hasTable('ra_market_accessory_prices')) return [];
        $by = $models->keyBy('id'); $at = []; $keys = ['' => 1];
        foreach ($lines as $k => [$item, $model, $plug]) {
            $m = $model ? $by[$model] ?? null : null;
            if ($model && !$m) continue;
            $mk = $m ? Models::modelKey($m->brand, $m->model) : '';
            $at[$k] = ($m ? mb_strtolower($m->brand) : '')."\0$mk\0".($plug === null ? $item : trim($item.' '.mb_strtolower($plug)));
            $keys[$mk] = 1;
        }
        $have = [];
        foreach (array_chunk(array_map('strval', array_keys($keys)), 500) as $some)
            foreach (DB::table('ra_market_accessory_prices')->whereIn('model_key', $some)->get() as $p) $have["$p->brand_key\0$p->model_key\0$p->item_key"] = array_map(fn ($v) => $v === null ? null : (int) $v, [$p->low_pence, $p->medium_pence, $p->high_pence]);
        // The list has its own words for the newer types. Its own key first, then ours.
        $as = $types ? (array) config('ra_price_page.accessory_types.suggested_as') : [];
        return array_filter(array_map(function ($k) use ($have, $as) { [$b, $m, $i] = explode("\0", $k, 3); return $have[$k] ?? (isset($as[$i]) ? $have["$b\0$m\0{$as[$i]}"] ?? null : null); }, $at));
    }

    /**
     * Traders' prices, for the shop's own eyes only. A shop set up by a trader who sells accessories sees that trader and nobody else.
     * @return array{sellers: list<array{k: string, n: string}>, prices: array<string, array<string, array{int, bool}>>, one: bool}
     */
    public static function trade(int $shop, array $lines, Collection $models): array
    {
        $only = RaPricePage::onlyTrader($shop, 'accessory'); $types = RaAccessoryKinds::on($shop);
        $sellers = []; $prices = []; $want = [];
        foreach ($lines as $k => [$item, $model, $plug]) $want[$item.'|'.($model ?? $plug ?? '')][] = $k;
        $names = $models->mapWithKeys(fn ($m) => [$m->id => trim(preg_replace('/[^a-z0-9+]+/', ' ', mb_strtolower(Models::modelKey($m->brand, $m->model))))])->filter()->all();
        foreach (Names::offers($shop, $only) as $o) {
            $sellers[$o['seller']] ??= $o['name'];
            $base = self::base($o['item'], $types);
            $at = [($types ? RaAccessoryTypes::lineOf($o['item']) ?? self::full($o['item'], true) : self::full($o['item'])).'|', $base.'|'.RaPriceAccessories::plug(null, $o['item'])];
            foreach (RaPartSellers::fits($o['item'], $names) as $d) $at[] = "$base|$d";
            foreach (array_unique($at) as $a) foreach ($want[$a] ?? [] as $k) {
                $old = $prices[$k][$o['seller']] ?? null;
                if (!$old || [!$o['in'], $o['pence']] < [!$old[1], $old[0]]) $prices[$k][$o['seller']] = [$o['pence'], $o['in']];
            }
        }
        return ['sellers' => array_map(fn ($k, $n) => ['k' => $k, 'n' => $n], array_keys($sellers), $sellers), 'prices' => $prices, 'one' => (bool) $only];
    }

    /** The names that count as common, from Super Admin. */
    private static function words(): array
    {
        static $was = null, $out = [];
        $t = (string) RaCommercialSettings::get('accessories_common');
        if ($t !== $was) { $was = $t; $out = array_flip(array_filter(array_map(self::stem(...), explode(',', $t)))); }
        return $out;
    }

    private static function stem(string $s): string
    {
        return preg_replace('/s\b/u', '', RaPriceGrades::fold($s));
    }

    /** Common accessories stand first. A category is common by its own name or by one of its subcategories; an item by its subcategory or category. */
    public static function common(string ...$names): bool
    {
        $w = self::words();
        foreach ($names as $n) if (isset($w[self::stem($n)]) || isset($w[self::stem(self::base($n))])) return true;
        return false;
    }

    public static function checkedOn(): ?string
    {
        $at = Schema::hasTable('ra_market_accessory_prices') ? DB::table('ra_market_accessory_prices')->max('updated_at') : null;
        return $at ? \Illuminate\Support\Carbon::parse($at)->format('j F Y') : null;
    }
}
