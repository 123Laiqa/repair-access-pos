<?php

namespace App\Services\DevicePrices;

use App\Services\DevicePricing\RaReferencePrices;
use App\Services\Prices\RaPriceGrades;
use App\Services\RaRetailRateSheet;
use App\Services\RaTradeConditions;
use App\Services\RepairPrices\RaRepairPriceSheet as Models;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * The buy and sell price sheet: model x memory x condition.
 *  - Sell price: the customer sells to the shop, so the shop pays it. Kept in ra_sell_valuations (Sell To Us).
 *  - Buy price: the customer buys from the shop. Kept on the shop's device products (ra_products).
 * The prices stay where they were before this sheet; only the words on screen follow the customer.
 *
 * One Buy price covers all colours. It is the product without a colour, or, where a shop only has products by colour, the
 * price most of them share. A colour with another price keeps it when the shared price changes.
 */
final class RaDevicePriceSheet
{
    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_device_sheet.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true)) && Schema::hasTable('ra_condition_words');
    }

    public static function fold(?string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $s) ?? (string) $s));
    }

    public static function size(int $gb): string
    {
        return $gb === 0 ? 'Any memory' : ($gb >= 1024 && $gb % 1024 === 0 ? ($gb / 1024).' TB' : $gb.' GB');
    }

    private static function reject(string $why, string $field = 'value'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    // ---------------------------------------------------------------- conditions

    /**
     * The five, in order: [key => ['id' => 0 when the shop has not used it yet, 'name', 'on', 'lines']].
     * A shop on the one price page has two lists instead: its Sell conditions (s12), then its Buy grades (b34), each with its 'side'.
     */
    public static function conditions(int $shop): array
    {
        if (RaPriceGrades::split($shop)) return array_map(fn ($c) => ['name' => $c['label']] + $c, RaPriceGrades::columns($shop));
        $all = DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->get();
        $mine = $all->whereNotNull('standard')->keyBy('standard');
        $byName = $all->whereNull('standard')->keyBy('name_key');
        $words = self::words();
        $out = [];
        foreach (config('ra_device_sheet.conditions') as $key => $c) {
            $m = $mine->get($key);
            // One the shop already has by this name is the same condition; it is linked when it is first used here.
            foreach ($m ? [] : [$c['name'], ...$c['also']] as $n) if ($m = $byName->get(hash('sha256', self::fold($n)))) break;
            $out[$key] = $m ? ['id' => (int) $m->id, 'name' => $m->name, 'on' => (bool) $m->active, 'lines' => json_decode($m->bullets, true) ?: []]
                : ['id' => 0, 'name' => $c['name'], 'on' => true, 'lines' => $words[$key]['short'] ?? []];
        }
        return $out;
    }

    /** The ready words. The owner approved the Short ones on 24 Dec 2026; the Detailed ones are [] until a Super Admin approves them. */
    public static function words(): array
    {
        $out = array_map(fn ($c) => ['short' => $c['short'], 'detailed' => []], config('ra_device_sheet.conditions'));
        foreach (DB::table('ra_condition_words')->get() as $w) if (isset($out[$w->standard]))
            $out[$w->standard] = ['short' => json_decode($w->short, true) ?: [], 'detailed' => $w->approved_at ? (json_decode($w->detailed, true) ?: []) : []];
        return $out;
    }

    /** What a device product's own condition name counts as. The shop's present names win over the usual ones. */
    private static function keysByName(array $conditions): array
    {
        $out = [];
        if (isset(reset($conditions)['side'])) {
            foreach ($conditions as $key => $c) if ($c['side'] === 'buy') $out[self::fold($c['name'])] = $out[self::fold(RaPriceGrades::plain($c['name']))] = $key;
            return $out;
        }
        foreach (config('ra_device_sheet.conditions') as $key => $c) foreach ([$c['name'], ...$c['also']] as $n) $out[self::fold($n)] = $key;
        foreach ($conditions as $key => $c) $out[self::fold($c['name'])] = $key;
        return $out;
    }

    /** @return array<string, string> written grade => the condition it means, for phones the shop sells. Only the ones switched on. */
    public static function buyKeys(int $shop): array
    {
        $c = self::conditions($shop);
        return array_filter(self::keysByName($c), fn ($key) => $c[$key]['on']);
    }

    /** Which of the shop's switched-on conditions a written name means, or null. */
    public static function key(int $shop, string $name): ?string
    {
        $c = self::conditions($shop);
        $key = self::keysByName($c)[self::fold($name)] ?? null;
        // Two lists: a Sell condition by this name comes first; the row it finds then takes only a Sell price.
        foreach ($c as $k => $x) if (($x['side'] ?? '') === 'sell' && self::fold($x['name']) === self::fold($name)) { $key = $k; break; }
        return $key && $c[$key]['on'] ? $key : null;
    }

    /** The shop's own record of one of the five, made on first use. A condition it already has by that name is used, never doubled. */
    private static function ensure(int $shop, string $key): object
    {
        $std = config("ra_device_sheet.conditions.$key") ?? self::reject('Choose one of the five conditions.', 'condition');
        return DB::transaction(function () use ($shop, $key, $std) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $rows = fn () => DB::table('ra_trade_conditions')->where('ra_shop_id', $shop);
            if ($c = $rows()->where('standard', $key)->first()) return $c;
            foreach ([$std['name'], ...$std['also']] as $name) {
                $c = $rows()->where('name_key', hash('sha256', self::fold($name)))->whereNull('standard')->first();
                if (!$c) continue;
                // It now stands for every device, whichever models it was first made for.
                $rows()->where('id', $c->id)->update(['standard' => $key, 'scope_mode' => 'global', 'legacy_seeded' => 0, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
                DB::table('ra_trade_condition_scopes')->where('ra_shop_id', $shop)->where('trade_condition_id', $c->id)->delete();
                return $rows()->where('id', $c->id)->first();
            }
            $id = $rows()->insertGetId(['ra_shop_id' => $shop, 'standard' => $key, 'name' => $std['name'], 'name_key' => hash('sha256', self::fold($std['name'])), 'active' => 1, 'scope_mode' => 'global',
                'legacy_seeded' => 0, 'revision' => 1, 'bullets' => json_encode(self::words()[$key]['short'] ?? []), 'created_at' => now(), 'updated_at' => now()]);
            return $rows()->where('id', $id)->first();
        }, 3);
    }

    /** Owner only: keep or drop a condition. Its prices are kept either way. */
    public static function keep(int $shop, int $actor, string $key, bool $on): void
    {
        DB::transaction(function () use ($shop, $actor, $key, $on) {
            $c = self::ensure($shop, $key);
            if (!$on && count(array_filter(self::conditions($shop), fn ($x) => $x['on'])) < 2 && $c->active) self::reject('Keep at least one condition.', 'condition');
            DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->where('id', $c->id)->update(['active' => $on, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
            self::audit($shop, $actor, 'device_sheet.condition_'.($on ? 'on' : 'off'), ['condition' => $key]);
        }, 3);
    }

    /** Owner only: the shop's own name and words. Devices and offers that carry the old name follow it. */
    public static function edit(int $shop, int $actor, string $key, string $name, string $lines): void
    {
        DB::transaction(function () use ($shop, $actor, $key, $name, $lines) {
            foreach (self::conditions($shop) as $k => $x) if ($k !== $key && self::fold($x['name']) === self::fold($name)) self::reject('You already have a condition called '.$x['name'].'.', 'name');
            $c = self::ensure($shop, $key);
            $def = collect(app(RaTradeConditions::class)->definitions($shop))->firstWhere('id', (int) $c->id);
            app(RaTradeConditions::class)->save($shop, $actor, ['name' => $name, 'bullets' => $lines, 'active' => (bool) $c->active, 'scope_mode' => 'global', 'scopes' => []], (int) $c->id, $def['version']);
            $now = DB::table('ra_trade_conditions')->where('id', $c->id)->value('name');
            if ($now === $c->name) return;
            DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('trade_condition_id', $c->id)->update(['condition' => $now, 'updated_at' => now()]);
            foreach (DB::table('ra_catalog_product_details as d')->join('ra_products as p', 'p.id', '=', 'd.product_id')->where('d.ra_shop_id', $shop)->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')
                ->whereRaw('LOWER(d.`condition`) = ?', [mb_strtolower($c->name)])->get(['d.id', 'p.id as pid', 'p.name', 'p.sku']) as $p) {
                DB::table('ra_catalog_product_details')->where('id', $p->id)->update(['condition' => $now, 'updated_at' => now()]);
                // Names this sheet made end with the condition; a name the shop wrote stays.
                if (str_starts_with($p->sku, 'DEV-') && str_contains($p->name, ' '.$c->name)) DB::table('ra_products')->where('id', $p->pid)->update(['name' => mb_substr(str_replace(' '.$c->name, ' '.$now, $p->name), 0, 180), 'updated_at' => now()]);
            }
        }, 3);
    }

    // ---------------------------------------------------------------- rows

    /** @return array<string, array{0: list<int>, 1: list<string>}> memory sizes and colours each known model was made in */
    private static function made(): array
    {
        static $made = null;
        if ($made !== null) return $made;
        $made = [];
        foreach (require database_path('data/ra_device_catalogue_2026.php') as [$type, $brand, $series, $model, $year, $sizes, $colours]) {
            $b = Models::brand($brand, $model);
            $made[mb_strtolower($b)."\0".Models::modelKey($b, $model)] = [array_map('intval', $sizes), $colours];
        }
        return $made;
    }

    /** The shop's active device products on these models, each with the sheet's condition key (null when it is none of the five). */
    private static function products(int $shop, array $ids, array $names): Collection
    {
        $out = collect();
        foreach (array_chunk($ids, 500) as $some)
            $out = $out->concat(DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')
                ->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')->whereIn('d.device_id', $some)->where('p.is_active', true)
                ->when(Schema::hasTable('ra_retail_junk'), fn ($w) => $w->whereNotIn('p.id', DB::table('ra_retail_junk')->where('ra_shop_id', $shop)->select('product_id')))
                ->orderBy('p.id')->get(['p.id', 'p.price_pence', 'p.publish_website', 'd.device_id', 'd.storage_gb', 'd.condition', 'd.colour', ...(self::quotes() ? ['p.ask_quote'] : [])]));
        return $out->map(function ($p) use ($names) {
            [$p->id, $p->price, $p->size, $p->colour] = [(int) $p->id, (int) $p->price_pence, (int) $p->storage_gb, trim((string) $p->colour)];
            $p->key = $names[self::fold($p->condition)] ?? null;
            return $p;
        });
    }

    private static function quotes(): bool
    {
        return Schema::hasColumn('ra_products', 'ask_quote');
    }

    /** The price for all colours among one cell's products, or null. */
    private static function shared(iterable $products): ?int
    {
        $n = [];
        foreach ($products as $p) {
            if (!$p->price) continue;
            if ($p->colour === '') return $p->price;
            $n[$p->price] = ($n[$p->price] ?? 0) + 1;
        }
        if (!$n) return null;
        ksort($n);
        return (int) array_search(max($n), $n, true);
    }

    /**
     * Every row of the sheet for these models, in order: [model id => [['size', 'key', 'condition', 'sell', 'buy', 'colours' => [name => own price or null],
     * 'ids' => [name => product id], 'market' => ['sell' => [low, medium, high] or null, 'buy' => ...]], ...]].
     * @param list<int> $extra memory sizes the person just added on the page
     */
    public static function rows(int $shop, Collection $models, array $extra = [], bool $market = true): array
    {
        $ids = $models->pluck('id')->all();
        if (!$ids) return [];
        $conditions = self::conditions($shop);
        $keys = array_flip(array_filter(array_map(fn ($c) => ($c['side'] ?? 'sell') === 'sell' ? $c['id'] : 0, $conditions)));
        $sell = []; $state = []; $sizes = []; $cells = []; $colours = [];
        foreach ($keys ? array_chunk($ids, 500) : [] as $some)
            foreach (DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->whereIn('device_id', $some)->whereIn('trade_condition_id', array_keys($keys))->whereNull('junked_at')->whereNull('condition_review')
                ->whereNull('memory_gb')->where(fn ($w) => $w->whereNull('colour')->orWhere('colour', ''))->get(['device_id', 'storage_gb', 'trade_condition_id', 'offer_pence', 'publish_website', 'active', ...(self::quotes() ? ['ask_quote'] : [])]) as $v) {
                $state[$v->device_id][(int) $v->storage_gb][$keys[$v->trade_condition_id]] = ['quote' => (bool) ($v->ask_quote ?? false), 'web' => $v->publish_website && $v->active];
                $sell[$v->device_id][(int) $v->storage_gb][$keys[$v->trade_condition_id]] = (int) $v->offer_pence;
                $sizes[$v->device_id][(int) $v->storage_gb] = true;
            }
        foreach (self::products($shop, $ids, self::keysByName($conditions)) as $p) {
            $sizes[$p->device_id][$p->size] = true;
            if ($p->colour !== '') $colours[$p->device_id][self::fold($p->colour)] ??= $p->colour;
            if ($p->key) $cells[$p->device_id][$p->size][$p->key][] = $p;
        }
        $refs = $market ? self::market($models) : [];
        $out = [];
        foreach ($models as $m) {
            [$made, $known] = self::made()[mb_strtolower($m->brand)."\0".Models::modelKey($m->brand, $m->model)] ?? [[], []];
            $gb = array_keys(($sizes[$m->id] ?? []) + array_flip($made) + array_flip($extra));
            if (!$gb || $gb === [0]) $gb = in_array($m->type, ['phone', 'tablet'], true) ? array_values(array_unique([...$gb, 64, 128, 256, 512])) : [0];
            sort($gb);
            $names = $colours[$m->id] ?? [];
            foreach ($known as $c) $names[self::fold($c)] ??= $c;
            $out[$m->id] = [];
            foreach ($gb as $size) foreach ($conditions as $key => $c) {
                if (!$c['on']) continue;
                $side = $c['side'] ?? null;
                $cell = $cells[$m->id][$size][$key] ?? [];
                $all = self::shared($cell);
                $own = array_fill_keys($names, null); $pid = [];
                foreach ($cell as $p) {
                    if ($p->colour === '') continue;
                    $name = $names[self::fold($p->colour)];
                    $pid[$name] ??= $p->id;
                    if ($p->price && $p->price !== $all) $own[$name] ??= $p->price;
                }
                $out[$m->id][] = ['size' => $size, 'key' => $key, 'condition' => $c['name'], 'sell' => $sell[$m->id][$size][$key] ?? null, 'buy' => $all, 'colours' => $own, 'ids' => $pid,
                    'market' => self::marketFor($refs[$m->id] ?? [], $size, $side ? (string) $c['std'] : $key, $side)] 
                    + ($side ? ['side' => $side, 'all' => array_map(fn ($p) => $p->id, $cell)] + ($side === 'sell' ? $state[$m->id][$size][$key] ?? ['quote' => false, 'web' => false]
                        : ['quote' => (bool) array_filter($cell, fn ($p) => $p->ask_quote ?? false), 'web' => (bool) array_filter($cell, fn ($p) => $p->publish_website)]) : []);
            }
        }
        return $out;
    }

    /** This memory size's prices. Where a source gives one price for the whole model, as for a faulty phone, that one. */
    private static function marketFor(array $refs, int $size, string $key, ?string $side = null): array
    {
        $out = ['sell' => null, 'buy' => null];
        foreach ([$refs[0][$key] ?? [], $refs[$size][$key] ?? []] as $some) foreach ($side ? [$side] : ['sell', 'buy'] as $s) if ($some[$s] ?? null) { $out[$s] = $some[$s]; $out['fill'][$s] = $some['fill'][$s]; }
        return $out;
    }

    /** Devices the shop sells under a condition name that is none of the five; they keep their own prices. */
    public static function others(int $shop): int
    {
        $names = self::keysByName(self::conditions($shop));
        return DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')->where('p.is_active', true)
            ->groupBy('d.condition')->selectRaw('d.`condition` as c, COUNT(*) as n')->get()->sum(fn ($x) => isset($names[self::fold($x->c)]) ? 0 : (int) $x->n);
    }

    /** Offers under the shop's older grades, or for one colour or RAM size: kept in Sell To Us, not on the sheet. */
    public static function olderOffers(int $shop): int
    {
        return DB::table('ra_sell_valuations as v')->leftJoin('ra_trade_conditions as c', 'c.id', '=', 'v.trade_condition_id')->where('v.ra_shop_id', $shop)->whereNull('v.junked_at')
            ->where(fn ($w) => $w->whereNull(RaPriceGrades::split($shop) ? 'c.page_sort' : 'c.standard')->orWhereNotNull('v.memory_gb')->orWhere('v.colour', '<>', ''))->count();
    }

    // ---------------------------------------------------------------- market prices

    /**
     * Low, medium and high across approved sources, never mixing what shops pay with what they charge.
     * 'fill' says whether every source behind it may be applied and is fresh enough.
     */
    private static function market(Collection $models): array
    {
        if (!RaReferencePrices::enabled()) return [];
        $sources = DB::table('ra_reference_sources')->where('status', 'approved')->get()->filter(fn ($s) => RaReferencePrices::canUse($s, 'show'))->keyBy('id');
        if ($sources->isEmpty()) return [];
        $want = [];
        foreach ($models as $m) $want[mb_strtolower($m->brand)."\0".RaModelSpelling::key($m->brand, $m->model)][] = $m->id;
        $master = [];
        foreach (app(RaReferencePrices::class)->models() as $id => $x) {
            $b = Models::brand((string) $x['brand'], $x['name']);
            if ($hit = $want[mb_strtolower($b)."\0".RaModelSpelling::key($b, $x['name'])] ?? null) $master[$id] = $hit;
        }
        $keys = [];
        foreach (config('ra_device_sheet.conditions') as $key => $c) $keys[self::fold($c['name'])] = $key;
        $latest = [];
        foreach (array_chunk(array_keys($master), 500) as $some)
            foreach (DB::table('ra_reference_prices')->whereIn('source_id', $sources->keys())->whereIn('master_model_id', $some)->where('review_status', 'accepted')->where('match_status', 'matched')
                ->where('region', config('ra_reference_prices.region'))->where('currency', config('ra_reference_prices.currency'))->orderBy('observed_at')->orderBy('id')->get() as $r) {
                $side = ['buyback_cash' => 'sell', 'retail_sale' => 'buy'][$r->price_type] ?? null;
                if ($side && isset($keys[self::fold($r->grade)])) $latest[$r->master_model_id][(int) $r->storage_gb][$keys[self::fold($r->grade)]][$side][$r->source_id] = $r;
            }
        $out = [];
        foreach ($latest as $id => $bySize) foreach ($bySize as $size => $byKey) foreach ($byKey as $key => $sides) {
            $cell = ['sell' => null, 'buy' => null];
            foreach ($sides as $side => $rows) {
                $p = array_map(fn ($r) => (int) $r->price_pence, array_values($rows));
                sort($p);
                $n = count($p);
                $cell[$side] = [min(array_map(fn ($r) => (int) ($r->low_pence ?? $r->price_pence), $rows)), $n % 2 ? $p[intdiv($n, 2)] : (int) (round(($p[$n / 2 - 1] + $p[$n / 2]) / 200) * 100), max(array_map(fn ($r) => (int) ($r->high_pence ?? $r->price_pence), $rows))];
                $cell['fill'][$side] = !array_filter($rows, fn ($r) => RaReferencePrices::stale($r) || !RaReferencePrices::canUse($sources[$r->source_id], 'apply'));
            }
            foreach ($master[$id] as $mine) $out[$mine][$size][$key] = $cell;
        }
        return $out;
    }

    // ---------------------------------------------------------------- saving

    private static function device(int $shop, int $id): object
    {
        return DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('id', $id)->where('active', 1)->first(['id', 'model', 'brand']) ?? self::reject('That model is not in your catalogue any more. Refresh the page.');
    }

    private static function condition(int $shop, string $key, string $side): object
    {
        if (RaPriceGrades::split($shop)) {
            $c = self::conditions($shop)[$key] ?? self::reject('That column is not on the page any more. Refresh the page.', 'condition');
            if ($c['side'] !== $side) self::reject($side === 'sell' ? $c['name'].' is a grade of the phones you sell. Write a Sell price beside a Sell condition.' : $c['name'].' is a condition for phones customers sell to you. Write a Buy price beside a grade.', 'condition');
            return (object) $c;
        }
        $c = self::ensure($shop, $key);
        if (!$c->active) self::reject($c->name.' is switched off. Switch it on in Edit conditions first.', 'condition');
        return $c;
    }

    /** What the shop pays a customer. */
    public static function saveSell(int $shop, int $user, int $device, int $size, string $key, int $pence): void
    {
        $m = self::device($shop, $device);
        if (!DB::table('ra_catalog_devices as m')->join('ra_device_brands as b', fn ($j) => $j->on('b.id', '=', 'm.device_brand_id')->on('b.ra_shop_id', '=', 'm.ra_shop_id')->on('b.device_type_id', '=', 'm.device_type_id'))
            ->join('ra_device_types as t', fn ($j) => $j->on('t.id', '=', 'm.device_type_id')->on('t.ra_shop_id', '=', 'm.ra_shop_id'))->where('m.id', $m->id)->exists())
            self::reject('Choose a device type and brand for '.$m->model.' in Catalogue Management first.');
        $c = self::condition($shop, $key, 'sell');
        $sheet = app(RaRetailRateSheet::class);
        $row = ['model_id' => (string) $m->id, 'condition' => $c->name, 'storage_gb' => $size ? (string) $size : '', 'offer' => number_format($pence / 100, 2, '.', '')];
        $sheet->write('trade', $shop, $row, $sheet->preview('trade', $shop, $row)['fingerprint']);
        self::audit($shop, $user, 'price_grid.device_buy', ['device_id' => (int) $m->id, 'storage_gb' => $size, 'condition' => $c->name, 'price_pence' => $pence]);
    }

    /** What a customer pays the shop: for all colours ($colour = ''), or for one. Null puts a colour back on the shared price. */
    public static function saveBuy(int $shop, int $user, int $device, int $size, string $key, string $colour, ?int $pence): void
    {
        $m = self::device($shop, $device);
        $c = self::condition($shop, $key, 'buy');
        $colour = trim(preg_replace('/\s+/u', ' ', $colour) ?? $colour);
        if (mb_strlen($colour) > 80 || preg_match('/[\p{Cc}\p{Cf}]/u', $colour)) self::reject('Enter a colour of up to 80 letters.', 'colour');
        if (in_array(self::fold($colour), ['all', 'all colours', 'any'], true)) $colour = '';
        if ($pence === 0 || ($pence === null && $colour === '')) self::reject('Enter a price like 120 or 119.99.');
        DB::transaction(function () use ($shop, $m, $size, $key, $c, $colour, $pence) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            $cell = fn () => self::products($shop, [$m->id], self::keysByName(self::conditions($shop)))->filter(fn ($p) => $p->size === $size && $p->key === $key);
            $set = fn (Collection $some, int $p) => $some->isEmpty() ?: DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $some->pluck('id')->all())->update(['price_pence' => $p, 'updated_at' => now()]);
            $now = $cell();
            $all = self::shared($now);
            if ($colour === '') {
                // Colours that share the price move with it; a colour with its own price keeps it.
                $set($now->filter(fn ($p) => $p->colour === '' || !$p->price || $p->price === $all), $pence);
                if (self::shared($cell()) !== $pence) self::create($shop, $m, $size, $c->name, '', $pence);
                return;
            }
            if ($all === null) self::reject('Enter the price for all colours first.');
            if (!$now->contains(fn ($p) => $p->colour === '' && $p->price)) $pence === null ?: self::create($shop, $m, $size, $c->name, '', $all);
            $mine = $now->filter(fn ($p) => self::fold($p->colour) === self::fold($colour));
            if ($mine->isNotEmpty()) $set($mine, $pence ?? $all);
            elseif ($pence !== null) self::create($shop, $m, $size, $c->name, $colour, $pence);
        }, 3);
        self::audit($shop, $user, 'price_grid.device_sell', ['device_id' => (int) $m->id, 'storage_gb' => $size, 'condition' => $c->name, 'price_pence' => $pence] + ($colour !== '' ? ['colour' => $colour] : []));
    }

    /** @return list<int> the shop's devices behind one Buy price, every colour */
    public static function cellProducts(int $shop, int $device, int $size, string $key): array
    {
        return self::products($shop, [$device], self::keysByName(self::conditions($shop)))->filter(fn ($p) => $p->size === $size && $p->key === $key)->pluck('id')->values()->all();
    }

    /** One IMEI-tracked device in the shop's list, with no stock and not on the website. */
    private static function create(int $shop, object $m, int $size, string $condition, string $colour, int $pence): void
    {
        $label = $size ? str_replace(' ', '', self::size($size)) : '';
        $clean = fn (string $s) => preg_replace('/[^A-Za-z0-9]+/', '', $s);
        $base = mb_substr(strtoupper(implode('-', array_filter(['DEV', $m->id, $size ?: null, $clean($condition), $clean($colour)]))), 0, 90);
        for ($sku = $base, $n = 2; DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists();) $sku = $base.'-'.$n++;
        $vat = (int) (DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')
            ->groupBy('p.vat_bps')->orderByRaw('COUNT(*) DESC')->value('p.vat_bps') ?? 0);
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => mb_substr(implode(' ', array_filter([$m->model, $label, $colour, $condition])), 0, 180), 'sku' => $sku, 'category' => 'Devices',
            'barcode' => null, 'price_pence' => $pence, 'cost_pence' => 0, 'vat_bps' => $vat, 'serialized' => 1, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'buy', 'category_id' => null, 'device_id' => $m->id, 'brand' => mb_substr((string) $m->brand, 0, 100),
            'condition' => $condition, 'colour' => $colour !== '' ? $colour : null, 'storage_gb' => $size ?: null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function audit(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
