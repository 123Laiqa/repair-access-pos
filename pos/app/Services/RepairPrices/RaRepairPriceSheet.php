<?php

namespace App\Services\RepairPrices;

use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};

/** The repair price sheet: the shop's models in the owner's brand order, one row for each repair, with market, trade and own prices. */
final class RaRepairPriceSheet
{
    public const KINDS = ['screen' => 'Screen', 'battery' => 'Battery', 'back glass' => 'Back glass', 'charging port' => 'Charging port', 'camera' => 'Camera'];
    public const TYPES = ['phone' => 'Phones', 'tablet' => 'Tablets', 'laptop' => 'Laptops', 'watch' => 'Watches', 'console' => 'Consoles'];

    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_repair_prices.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true)) && Schema::hasTable('ra_market_repair_prices');
    }

    /** Which of the usual repairs a repair name or a part name is about, or null. "Front camera" and "camera glass" are their own things. */
    public static function kind(string $name): ?string
    {
        $n = ' '.preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($name)).' ';
        if (preg_match('/ (protector|protectors|case|cases|cover case|adhesive|sticker|stickers|tape|tool|tools|glue|holder|mount|bracket|brackets|frame only|screws?|tester|programmer|cleaner|mould) /', $n)) return null;
        if (preg_match('/ (clean|cleaning) /', $n) && !preg_match('/ (repair|replacement) /', $n)) return null;
        return match (true) {
            (bool) preg_match('/ (back glass|rear glass|back cover|rear cover|battery cover|back housing|rear housing) /', $n) => 'back glass',
            (bool) preg_match('/ (charging port|charge port|charger port|charging dock|charging flex|dock connector|charging connector|charging board|usb c port|lightning port) /', $n) => 'charging port',
            (bool) preg_match('/ (front camera|selfie camera|camera (glass|lens)|lens) /', $n) => null,
            (bool) preg_match('/ (camera|cameras) /', $n) => 'camera',
            (bool) preg_match('/ (battery|batteries) /', $n) => 'battery',
            (bool) preg_match('/ (screen|screens|lcd|oled|display|displays|digitizer) /', $n) || RaScreenTypes::hint($name) => 'screen',
            default => null,
        };
    }

    public static function type(string $type, string $model): string
    {
        $n = mb_strtolower("$type $model");
        return match (true) {
            (bool) preg_match('/watch/', $n) => 'watch',
            (bool) preg_match('/tablet|ipad|galaxy tab|\btab\b/', $n) => 'tablet',
            (bool) preg_match('/laptop|macbook|imac|\bmac\b|computer|chromebook|thinkpad|surface|\bpc\b/', $n) => 'laptop',
            (bool) preg_match('/console|playstation|xbox|nintendo|\bps[345]\b|steam deck/', $n) => 'console',
            default => 'phone',
        };
    }

    /** Apple's phones are what people look for as "iPhone"; its other devices stay under Apple. */
    public static function brand(string $brand, string $model): string
    {
        $b = trim($brand);
        if (preg_match('/^(apple|iphone)$/i', $b)) return preg_match('/^\s*(apple\s+)?iphone/i', $model) || strcasecmp($b, 'iphone') === 0 ? 'iPhone' : 'Apple';
        foreach ((array) config('ra_repair_prices.brands') as $known) if (strcasecmp($known, $b) === 0) return $known;
        return $b;
    }

    /** Bigger first: newest number, then Pro Max, Ultra, Pro, Plus, and the plain one. */
    public static function rank(string $brand, string $model): array
    {
        $m = mb_strtolower($model);
        $line = 0;
        if ($brand === 'Samsung') foreach ([' s' => 5, 'fold' => 4, 'flip' => 4, ' z' => 4, 'note' => 3, ' a' => 2] as $k => $v) if (preg_match($k[0] === ' ' ? '/\b'.trim($k).'\d/' : "/$k/", $m)) { $line = $v; break; }
        $n = preg_match('/\d+/', $m, $x) ? (int) $x[0] : 0;
        if ($brand === 'iPhone') {
            if (preg_match('/iphone air/', $m)) $n = 17;
            elseif (preg_match('/iphone x/', $m)) $n = 10;
            elseif (preg_match('/iphone se/', $m)) $n = 8;
        }
        $size = 0;
        foreach (['pro max' => 6, 'ultra' => 6, 'pro xl' => 6, 'xs max' => 6, 'pro' => 5, 'air' => 4, 'plus' => 3, 'max' => 3, 'mini' => -1, 'lite' => -2, 'fe' => -1, 'se' => -1] as $k => $v) if (preg_match("/\b$k\b/", $m)) { $size = $v; break; }
        return [$line, $n, $size];
    }

    /** Every model of the shop that can hold a repair price, in the order the screens show them. */
    public static function models(int $shop): Collection
    {
        $order = array_flip((array) config('ra_repair_prices.brands'));
        $rank = fn ($b) => $order[$b] ?? 50 + \App\Support\RaBrandOrder::rank($b); // iPhone has its own place at the top; other Apple devices follow the main brands
        return \App\Services\Prices\RaPriceModels::arrange($shop, DB::table('ra_catalog_devices as m')->join('ra_device_brands as b', fn ($j) => $j->on('b.id', '=', 'm.device_brand_id')->on('b.ra_shop_id', '=', 'm.ra_shop_id'))
            ->join('ra_device_types as t', fn ($j) => $j->on('t.id', '=', 'm.device_type_id')->on('t.ra_shop_id', '=', 'm.ra_shop_id'))
            ->where('m.ra_shop_id', $shop)->where('m.active', true)->get(array_merge(['m.id', 'm.model', 'b.name as maker', 't.name as type', 't.name as type_name', 't.id as type_id', 'b.id as brand_id'], \App\Services\Prices\RaPriceModels::on($shop) ? ['m.master_id', 'm.release_year', 'm.page_position'] : []))
            ->map(function ($m) {
                $m->id = (int) $m->id;
                $m->model = trim($m->model);
                $m->brand = self::brand($m->maker, $m->model);
                $m->type = self::type((string) $m->type, $m->model);
                $m->rank = self::rank($m->brand, $m->model);
                return $m;
            })->sort(fn ($a, $b) => [$rank($a->brand), mb_strtolower($a->brand)] <=> [$rank($b->brand), mb_strtolower($b->brand)] ?: $b->rank <=> $a->rank ?: strnatcasecmp($b->model, $a->model))->values());
    }

    /**
     * The sheet's rows for these models: [model id => [['repair', 'kind', 'price' (pence or null), 'quote', 'market' => [low, medium, high]], ...]].
     * A repair the shop switched off or put in Junk is left out, and not offered again as an empty row.
     * A screen has its type too ('type'); $sold adds an empty line for each type a connected trader sells: [model id => [type, ...]].
     */
    public static function rows(int $shop, Collection $models, array $sold = []): array
    {
        $ids = $models->pluck('id')->all();
        if (!$ids) return [];
        $junk = Schema::hasTable('ra_counter_repair_junk') ? DB::table('ra_counter_repair_junk')->where('ra_shop_id', $shop)->pluck('repair_service_id')->flip()->all() : [];
        $quote = Schema::hasColumn('ra_repair_services', 'ask_quote');
        $found = [];
        foreach (array_chunk($ids, 500) as $some) {
            foreach (DB::table('ra_catalog_repair_types')->where('ra_shop_id', $shop)->whereIn('device_id', $some)->orderBy('id')->get(['device_id', 'name', 'price_pence', 'active']) as $t)
                $found[$t->device_id][Identity::key($t->name)] = ['repair' => trim($t->name), 'price' => (int) $t->price_pence ?: null, 'quote' => false, 'web' => false, 'off' => !$t->active];
            // The counter price is the one the till charges, so it wins.
            foreach (DB::table('ra_repair_services')->where('ra_shop_id', $shop)->whereIn('device_id', $some)->orderBy('id')->get() as $s)
                $found[$s->device_id][Identity::key($s->repair_name)] = ['repair' => trim($s->repair_name), 'price' => (int) $s->price_pence ?: null,
                    'quote' => $quote && $s->ask_quote, 'web' => (bool) $s->publish_website, 'off' => !$s->is_active || isset($junk[$s->id])];
        }
        $market = self::market($models);
        $as = self::renamed($shop);
        $order = array_flip(array_keys(self::KINDS));
        $out = [];
        foreach ($models as $m) {
            $rows = []; $kinds = []; $types = [];
            foreach ($found[$m->id] ?? [] as $r) {
                $k = self::kind($r['repair']);
                if ($k) $kinds[$k] = ($kinds[$k] ?? 0) + 1;
                $r += ['kind' => $k, 'type' => $k === 'screen' ? $as[$m->brand_id][Identity::key($r['repair'])][0] ?? RaScreenTypes::key($r['repair']) : null];
                if ($k === 'screen') $types[$r['type']] = true;
                if (!$r['off']) $rows[] = $r;
            }
            $names = array_column($as[$m->brand_id] ?? [], 1, 0);
            foreach ($sold[$m->id] ?? [] as $t) if (!isset($types[$t])) { $kinds['screen'] = ($kinds['screen'] ?? 0) + 1; $rows[] = ['repair' => $names[$t] ?? RaScreenTypes::name($t), 'price' => null, 'quote' => false, 'kind' => 'screen', 'type' => $t]; }
            $usual = in_array($m->type, ['phone', 'tablet'], true) ? self::KINDS : ($found[$m->id] ?? [] ? [] : array_slice(self::KINDS, 0, 2));
            foreach ($usual as $k => $name) if (!isset($kinds[$k])) $rows[] = ['repair' => $name, 'price' => null, 'quote' => false, 'kind' => $k, 'type' => $k === 'screen' ? '' : null];
            usort($rows, fn ($a, $b) => [$order[$a['kind']] ?? 9, mb_strtolower($a['repair'])] <=> [$order[$b['kind']] ?? 9, mb_strtolower($b['repair'])]);
            $prices = $market[mb_strtolower($m->brand)."\0".self::modelKey($m->brand, $m->model)] ?? [];
            $byType = [];
            foreach ($prices as $name => $p) if (self::kind((string) $name) === 'screen') $byType[RaScreenTypes::key((string) $name)] ??= $p;
            $out[$m->id] = array_map(fn ($r) => ['repair' => $r['repair'], 'kind' => $r['kind'], 'type' => $r['type'], 'price' => $r['price'], 'quote' => $r['quote'], 'web' => $r['web'] ?? false,
                // A screen's price is only for its own type; a plain "screen" price is never copied to an OLED or an LCD line.
                'market' => $prices[Identity::key($r['repair'])] ?? ($r['kind'] === 'screen' ? (RaScreenTypes::own($r['repair']) === '' || $r['type'] !== '' ? $byType[$r['type']] ?? null : null)
                    : ($r['kind'] && ($kinds[$r['kind']] ?? 0) <= 1 ? $prices[$r['kind']] ?? null : null))], $rows);
        }
        return $out;
    }

    /** Screen types the shop gave its own name: [brand id => [name => [type, name]]]. Trade prices keep finding them. */
    private static function renamed(int $shop): array
    {
        $out = [];
        if (Schema::hasColumn('ra_price_columns', 'screen_type')) foreach (DB::table('ra_price_columns')->where('ra_shop_id', $shop)->whereNotNull('screen_type')->get(['device_brand_id', 'name', 'screen_type']) as $x)
            $out[(int) $x->device_brand_id][Identity::key($x->name)] = [$x->screen_type, $x->name];
        return $out;
    }

    public static function screenType(int $shop, int $brand, string $name): string
    {
        return self::renamed($shop)[$brand][Identity::key($name)][0] ?? RaScreenTypes::key($name);
    }

    /** "Apple iPhone 13" and "iPhone 13" are the same phone; so are "Samsung Galaxy S24" and "Galaxy S24". */
    public static function modelKey(string $brand, string $model): string
    {
        $m = Identity::key($model);
        foreach (['apple', mb_strtolower($brand)] as $b) if ($b !== 'iphone' && str_starts_with($m, $b.' ')) $m = substr($m, strlen($b) + 1);
        return $m;
    }

    private static function market(Collection $models): array
    {
        $out = [];
        foreach ($models->groupBy(fn ($m) => mb_strtolower($m->brand)) as $brand => $some)
            foreach ($some->map(fn ($m) => self::modelKey($m->brand, $m->model))->unique()->chunk(500) as $keys)
                foreach (DB::table('ra_market_repair_prices')->where('brand_key', $brand)->whereIn('model_key', $keys->all())->get() as $p)
                    $out[$brand."\0".$p->model_key][$p->repair_key] = array_map(fn ($v) => $v === null ? null : (int) $v, [$p->low_pence, $p->medium_pence, $p->high_pence]);
        return $out;
    }
}
