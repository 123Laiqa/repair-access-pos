<?php

namespace App\Services\Prices;

use App\Http\Controllers\RaDevicePriceGridController as Money;
use App\Services\DevicePrices\RaDevicePriceSheet as Devices;
use App\Services\{RaRetailRateSheet, RaTradeBuying, RaTradeInvites};
use App\Services\RepairPrices\{RaPartSellers, RaRepairPriceSheet as Repairs, RaScreenTypes as Screens};
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * One price page. What a shop types waits in ra_price_changes; "Put ... live" sends it to the till and the website together,
 * through the same rules as every other price screen. Buy = the customer buys from the shop, Sell = the customer sells to it.
 */
final class RaPricePage
{
    public const TABS = ['repairs' => 'Repairs', 'buy' => 'Buy', 'sell' => 'Sell'];
    private const MAX = 1000000;

    private static function reject(string $why, string $field = 'value'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    /** The grades or conditions in use, in order. */
    public static function columns(int $shop, string $tab): array
    {
        return array_filter(RaPriceGrades::columns($shop, $tab), fn ($c) => $c['on']);
    }

    // ---------------------------------------------------------------- reading

    public static function cellKey(array $c): string
    {
        return hash('sha256', isset($c['r']) ? $c['d']."\0".Identity::key($c['r']) : implode("\0", [$c['d'], $c['g'], $c['key'], Devices::fold($c['c'] ?? '')]));
    }

    /** @return array<string, object> changes that are not live yet, by cell */
    private static function changes(int $shop, string $tab): array
    {
        $out = [];
        foreach (DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', $tab)->orderBy('id')->get() as $x) {
            $x->cell = json_decode($x->cell, true);
            $x->price_pence = $x->price_pence === null ? null : (int) $x->price_pence;
            $out[$x->cell_key] = $x;
        }
        return $out;
    }

    /** A shop that has never shown this tab's prices on its website: nothing counts as hidden, and the first Go live shows them all. */
    public static function fresh(int $shop, string $tab): bool
    {
        return !match ($tab) {
            'repairs' => DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('publish_website', 1)->where('is_active', 1)->exists(),
            'sell' => DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('publish_website', 1)->where('active', 1)->whereNull('junked_at')->exists(),
            'buy' => DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('d.channel', 'buy')->where('p.publish_website', 1)->where('p.is_active', 1)->exists(),
        };
    }

    /** One price as the page shows it: p price, q quote, h hidden, ch changed and not live yet, ok an odd price the shop confirmed. */
    private static function state(?int $price, bool $quote, bool $web, bool $fresh, ?object $change): array
    {
        if ($change) return ['p' => $change->price_pence, 'q' => (bool) $change->ask_quote, 'h' => (bool) $change->hidden, 'ch' => true, 'ok' => (bool) $change->checked];
        $has = $price || $quote;
        return ['p' => $price ?: null, 'q' => $quote, 'h' => $has && !$web && !$fresh, 'ch' => false, 'new' => $has && !$web && $fresh];
    }

    /**
     * Every row for these models, in order.
     *  repairs: [model id => [['g' => 0, 'cells' => [repair key => state + n name, k kind, m suggested, and for a screen t type, tl its name]]]]; $sold: screen types traders sell
     *  buy, sell: [model id => [['g' => memory size, 'cells' => [column key => state + m, and on Buy col: colour => state]], ...]]
     */
    public static function rows(int $shop, string $tab, Collection $models, bool $market = true, ?array $changes = null, ?bool $fresh = null, array $sold = []): array
    {
        $changes ??= self::changes($shop, $tab);
        $fresh ??= self::fresh($shop, $tab);
        $own = $market ? RaPriceSearch::prices($shop, $tab) : null; // a shop that has its own price search sees those prices, never ours
        $ids = array_flip($models->pluck('id')->all());
        $mine = []; $sizes = [];
        foreach ($changes as $x) if (isset($ids[$x->cell['d']])) { $mine[$x->cell['d']][] = $x; if (isset($x->cell['g'])) $sizes[$x->cell['d']][(int) $x->cell['g']] = true; }
        $out = [];
        if ($tab === 'repairs') {
            $brand = $models->pluck('brand_id', 'id');
            $type = fn ($d, $n) => Repairs::kind($n) === 'screen' ? ['t' => $t = Repairs::screenType($shop, (int) $brand[$d], $n), 'tl' => Screens::label($t, $n)] : [];
            foreach (Repairs::rows($shop, $models, $sold) as $d => $rows) {
                $cells = [];
                foreach ($rows as $x) {
                    $k = Identity::key($x['repair']);
                    $cells[$k] = self::state($x['price'], (bool) $x['quote'], (bool) $x['web'], $fresh, $changes[self::cellKey(['d' => $d, 'r' => $x['repair']])] ?? null) + ['n' => $x['repair'], 'k' => $x['kind'], 'm' => $x['market'], 'lp' => $x['price']] + ($x['kind'] === 'screen' ? ['t' => $x['type'], 'tl' => Screens::label($x['type'], $x['repair'])] : []);
                }
                foreach ($mine[$d] ?? [] as $x) $cells[Identity::key($x->cell['r'])] ??= self::state(null, false, false, $fresh, $x) + ['n' => $x->cell['r'], 'k' => Repairs::kind($x->cell['r']), 'm' => null, 'lp' => null] + $type($d, $x->cell['r']);
                // An empty "Screen" line has no place beside the types, unless a trader sells one that doesn't say its type.
                $typed = array_filter($cells, fn ($c) => ($c['t'] ?? '') !== '');
                if ($typed && !in_array('', $sold[$d] ?? [], true)) $cells = array_filter($cells, fn ($c) => ($c['t'] ?? null) !== '' || $c['p'] || $c['q'] || $c['ch'] || $c['n'] !== Repairs::KINDS['screen']);
                if ($own !== null) foreach ($cells as $k => $c) $cells[$k]['m'] = $own[self::cellKey(['d' => $d, 'r' => $c['n']])] ?? null;
                $out[$d] = [['g' => 0, 'cells' => $cells]];
            }
            return $out;
        }
        $columns = self::columns($shop, $tab);
        $stock = $tab === 'buy' ? array_flip(DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('quantity', '>', 0)->distinct()->pluck('ra_product_id')->all()) : [];
        foreach (Devices::rows($shop, $models, [], $market) as $d => $rows) {
            $by = [];
            foreach ($rows as $x) {
                if (($x['side'] ?? '') !== $tab) continue;
                $at = ['d' => $d, 'g' => $x['size'], 'key' => $x['key']];
                $s = self::state($x[$tab], $x['quote'], $x['web'], $fresh, $changes[self::cellKey($at)] ?? null) + ['m' => $x['market'][$tab], 'mf' => $x['market']['fill'][$tab] ?? false, 'lp' => $x[$tab]];
                if ($tab === 'buy') {
                    $s['st'] = (bool) array_filter($x['all'] ?? [], fn ($id) => isset($stock[$id]));
                    $s['col'] = [];
                    foreach ($x['colours'] as $c => $p) { $w = $changes[self::cellKey($at + ['c' => $c])] ?? null; $s['col'][$c] = ['p' => $w ? $w->price_pence : $p, 'ch' => (bool) $w]; }
                }
                $by[$x['size']][$x['key']] = $s;
            }
            foreach (array_keys($sizes[$d] ?? []) as $g) foreach ($columns as $key => $c)
                $by[$g][$key] ??= self::state(null, false, false, $fresh, $changes[self::cellKey(['d' => $d, 'g' => $g, 'key' => $key])] ?? null) + ['m' => null, 'mf' => false, 'lp' => null] + ($tab === 'buy' ? ['col' => []] : []);
            foreach ($mine[$d] ?? [] as $x) if (($x->cell['c'] ?? '') !== '' && isset($by[$x->cell['g']][$x->cell['key']])) $by[$x->cell['g']][$x->cell['key']]['col'][$x->cell['c']] ??= ['p' => $x->price_pence, 'ch' => true];
            ksort($by);
            if ($own !== null) foreach ($by as $g => $some) foreach ($some as $k => $c) { $by[$g][$k]['m'] = $own[self::cellKey(['d' => $d, 'g' => $g, 'key' => $k])] ?? null; $by[$g][$k]['mf'] = true; }
            $out[$d] = array_map(fn ($g) => ['g' => $g, 'cells' => $by[$g]], array_keys($by));
        }
        return $out;
    }

    /** The screen types connected traders sell for these models, from their prices: [model id => [type, ...]]. */
    public static function sold(array $trade): array
    {
        $out = [];
        foreach ($trade['prices'] as $d => $some) foreach (array_keys($some) as $k) if (str_starts_with($k, 'screen:')) $out[$d][] = substr($k, 7);
        return $out;
    }

    /** The repairs across the top for these models: the usual five first, then what most models have. [key => name] */
    public static function repairColumns(int $shop, array $rows, Collection $models): array
    {
        $n = []; $names = []; $kind = []; $rank = [];
        foreach ($rows as $some) foreach ($some as $row) foreach ($row['cells'] as $k => $c) { $names[$k] ??= $c['n']; $kind[$k] = $c['k']; $n[$k] = ($n[$k] ?? 0) + ($c['p'] || $c['q'] ? 1 : 0); $rank[$k] ??= Screens::rank($c['t'] ?? ''); }
        foreach (DB::table('ra_price_columns')->where('ra_shop_id', $shop)->whereIn('device_brand_id', $models->pluck('brand_id')->unique()->values()->all())->when(Schema::hasColumn('ra_price_columns', 'screen_type'), fn ($q) => $q->whereNull('screen_type'))->orderBy('id')->pluck('name') as $x) { $names[Identity::key($x)] ??= $x; $kind[Identity::key($x)] ??= Repairs::kind($x); $n[Identity::key($x)] ??= 0; }
        // A usual name nobody has a price under stays out when the shop has its own names for that repair.
        foreach ($names as $k => $x) if (!$n[$k] && in_array($x, Repairs::KINDS, true)) foreach ($kind as $k2 => $kk) if ($k2 !== $k && $kk === $kind[$k] && $n[$k2] > 0) { unset($names[$k]); break; }
        $order = array_flip(array_keys(Repairs::KINDS));
        uksort($names, fn ($a, $b) => [$order[$kind[$a]] ?? 9, $kind[$a] === 'screen' ? $rank[$a] ?? 0 : 0, -$n[$a], $names[$a]] <=> [$order[$kind[$b]] ?? 9, $kind[$b] === 'screen' ? $rank[$b] ?? 0 : 0, -$n[$b], $names[$b]]);
        return $names;
    }

    /** The words that matter in a repair's name, so "budget display" and "Budget screens" are the same repair. The browser has the same list (ra-eva-hands.js). */
    private static function words(string $name): array
    {
        $w = array_diff(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY), ['price', 'prices', 'the', 'a', 'an', 'for', 'of', 'on', 'my', 'our', 'your', 'repair', 'repairs', 'replacement', 'replace', 'pound', 'pounds']);
        $w = array_unique(array_map(fn ($x) => ['display' => 'screen', 'rear' => 'back', 'charger' => 'charging', 'charge' => 'charging'][$x] ?? (mb_strlen($x) > 4 ? preg_replace('/([^s])s$/u', '$1', $x) : $x), $w));
        if (in_array('lcd', $w, true)) $w = array_unique([...$w, 'screen']); // "LCD" is the LCD screen, not any screen
        sort($w);
        return array_values($w);
    }

    /** The name this shop already uses for a repair said slightly differently, or the name as it was said. */
    public static function knownRepair(int $shop, string $said): string
    {
        $want = self::words($said); if (!$want) return $said;
        $names = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->distinct()->orderBy('repair_name')->pluck('repair_name')
            ->merge(DB::table('ra_price_columns')->where('ra_shop_id', $shop)->pluck('name'));
        foreach (DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', 'repairs')->pluck('cell') as $c) $names[] = (string) (json_decode($c, true)['r'] ?? '');
        $names = $names->filter()->unique()->values();
        return $names->first(fn ($n) => Identity::key($n) === Identity::key($said)) ?? $names->first(fn ($n) => self::words($n) === $want) ?? $said;
    }

    // ---------------------------------------------------------------- trade prices: for the shop's own eyes only

    /**
     * The one trader an invited shop sees for this line, or null for every trader. The trader who set the shop up, and sells this
     * kind of thing, is the only one shown for it. Nothing of another trader leaves the server.
     */
    public static function onlyTrader(int $shop, string $line): ?int
    {
        foreach (RaPartSellers::links($shop) as $l) if (RaTradeInvites::managed($l) && in_array($line, RaTradeBuying::available($l), true)) return (int) $l->trader_shop_id;
        return null;
    }

    /** @return array{sellers: list<array{k: string, n: string}>, prices: array<int, array<string, array<string, array{int, bool}>>>} price and "in stock" by model, row and seller */
    public static function trade(int $shop, string $tab, Collection $models, Collection $all): array
    {
        $none = ['sellers' => [], 'prices' => [], 'one' => false];
        if ($tab === 'sell' || $models->isEmpty()) return $none;
        $only = self::onlyTrader($shop, $tab === 'buy' ? 'device' : 'part');
        $prices = [];
        if ($tab === 'repairs') {
            $sellers = RaPartSellers::sellers($shop);
            if ($only) $sellers = array_values(array_filter($sellers, fn ($s) => $s['key'] === "t$only"));
            $see = array_flip(array_column($sellers, 'key'));
            $names = $models->pluck('model', 'id');
            foreach ($sellers ? RaPartSellers::parts($shop, $models, $all) : [] as $d => $kinds) foreach ($kinds as $kind => $parts) foreach ($parts as $p)
                if (isset($see[$p['seller']])) {
                    // In stock and cheapest first. Every screen type keeps to its own line; one that doesn't say goes on "Type not given".
                    $k = $kind === 'screen' ? 'screen:'.Screens::key($p['part'], (string) ($names[$d] ?? '')) : $kind;
                    $prices[$d][$k][$p['seller']] ??= [(int) $p['pence'], $p['stock'] !== 'out'];
                }
        } else {
            $sellers = [];
            $want = []; $grades = [];
            foreach ($models as $m) $want[mb_strtolower($m->brand)."\0".Repairs::modelKey($m->brand, $m->model)][] = $m->id;
            foreach (self::columns($shop, 'buy') as $key => $c) {
                foreach ([$c['name'], $c['label'], ...($c['std'] ? [config("ra_device_sheet.conditions.{$c['std']}.name"), ...config("ra_device_sheet.conditions.{$c['std']}.also")] : [])] as $n) $grades[Devices::fold($n)] ??= $key;
            }
            foreach (RaPartSellers::links($shop) as $l) {
                if (!in_array('device', RaTradeBuying::available($l), true) || ($only && (int) $l->trader_shop_id !== $only)) continue;
                $sellers[] = ['key' => 't'.$l->trader_shop_id, 'name' => $l->trader_name];
                $theirs = DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->join('ra_catalog_devices as m', 'm.id', '=', 'd.device_id')
                    ->where('p.ra_shop_id', $l->trader_shop_id)->where('m.ra_shop_id', $l->trader_shop_id)->where('p.is_active', 1)->where('d.channel', 'buy')->orderBy('p.id')->limit(5000)
                    ->get(['p.id', 'm.brand', 'm.model', 'd.storage_gb', 'd.condition'])->map(function ($p) use ($want, $grades) {
                        $b = Repairs::brand((string) $p->brand, (string) $p->model);
                        $p->for = $want[mb_strtolower($b)."\0".Repairs::modelKey($b, $p->model)] ?? [];
                        $p->key = $grades[Devices::fold($p->condition)] ?? null;
                        return $p;
                    })->filter(fn ($p) => $p->for && $p->key)->keyBy('id');
                foreach ($theirs->keys()->chunk(300) as $some) foreach (RaTradeBuying::catalogue($l, null, $some->all()) as $c) {
                    $p = $theirs[$c->id];
                    if ($c->unit_pence > 0) foreach ($p->for as $d) {
                        $at = &$prices[$d][(int) $p->storage_gb.':'.$p->key]['t'.$l->trader_shop_id];
                        // In stock wins over cheaper and gone.
                        if (!$at || [!$c->in_stock, $c->unit_pence] < [!$at[1], $at[0]]) $at = [$c->unit_pence, $c->in_stock];
                        unset($at);
                    }
                }
            }
        }
        return ['sellers' => array_map(fn ($s) => ['k' => $s['key'], 'n' => $s['name']], $sellers), 'prices' => $prices, 'one' => (bool) $only];
    }

    /** The day the suggested prices were last checked, or null. */
    public static function checkedOn(string $tab): ?string
    {
        $at = $tab === 'repairs' ? (Schema::hasTable('ra_market_repair_prices') ? DB::table('ra_market_repair_prices')->max('updated_at') : null)
            : (Schema::hasTable('ra_reference_prices') ? DB::table('ra_reference_prices')->where('review_status', 'accepted')->where('price_type', $tab === 'sell' ? 'buyback_cash' : 'retail_sale')->max('observed_at') : null);
        return $at ? \Illuminate\Support\Carbon::parse($at)->format('j F Y') : null;
    }

    // ---------------------------------------------------------------- changing prices, not live yet

    /** One price as sent by the page, checked. */
    private static function cell(int $shop, string $tab, array $in): array
    {
        $m = Repairs::models($shop)->firstWhere('id', (int) ($in['d'] ?? 0)) ?? self::reject('That model is not in your catalogue any more. Refresh the page.');
        if ($tab === 'repairs') {
            $r = trim(preg_replace('/\s+/u', ' ', (string) ($in['r'] ?? '')) ?? '');
            if (mb_strlen($r) < 2 || mb_strlen($r) > 160) self::reject('That repair is not on the page any more. Refresh the page.');
            return [$m, ['d' => $m->id, 'r' => $r]];
        }
        $c = RaPriceGrades::find($shop, (string) ($in['key'] ?? ''));
        if ($c['side'] !== $tab) self::reject('That column is not on this tab. Refresh the page.');
        $g = (int) ($in['g'] ?? 0);
        if ($g < 0 || $g > 65535) self::reject('Choose a memory size.');
        $colour = $tab === 'buy' ? trim(preg_replace('/\s+/u', ' ', (string) ($in['c'] ?? '')) ?? '') : '';
        if (mb_strlen($colour) > 80 || preg_match('/[\p{Cc}\p{Cf}]/u', $colour)) self::reject('Enter a colour of up to 80 letters.');
        return [$m, ['d' => $m->id, 'g' => $g, 'key' => $c['key']] + ($colour !== '' ? ['c' => $colour] : [])];
    }

    public static function money(string $raw): int
    {
        $p = Money::money(str_replace(',', '', trim($raw)));
        if (!$p) self::reject('Enter a price like 120 or 119.99.');
        if ($p > self::MAX) self::reject('That is above £10,000. Check the price.');
        return $p;
    }

    private static function put(int $shop, int $user, string $tab, array $cell, ?int $price, bool $quote = false, bool $hidden = false, bool $checked = false): void
    {
        DB::table('ra_price_changes')->updateOrInsert(['ra_shop_id' => $shop, 'tab' => $tab, 'cell_key' => self::cellKey($cell)],
            ['cell' => json_encode($cell), 'price_pence' => $price, 'ask_quote' => $quote, 'hidden' => $hidden, 'checked' => $checked, 'user_id' => $user, 'updated_at' => now(), 'created_at' => now()]);
    }

    private static function drop(int $shop, string $tab, array $cell): void
    {
        DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', $tab)->where('cell_key', self::cellKey($cell))->delete();
    }

    /**
     * Keeps one change. $do holds any of price (as typed; empty = back to the live one), quote, hidden, checked.
     * @return array the price as the page shows it now
     */
    public static function change(int $shop, int $user, string $tab, array $in, array $do): array
    {
        [$m, $cell] = self::cell($shop, $tab, $in);
        return DB::transaction(function () use ($shop, $user, $tab, $m, $cell, $do) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $one = collect([$m]);
            $read = function (array $changes) use ($shop, $tab, $one, $m, $cell) {
                $rows = self::rows($shop, $tab, $one, true, $changes)[$m->id] ?? [];
                foreach ($rows as $r) if ($r['g'] === ($cell['g'] ?? 0)) return $r['cells'][$tab === 'repairs' ? Identity::key($cell['r']) : $cell['key']] ?? null;
                return null;
            };
            $empty = ['p' => null, 'q' => false, 'h' => false, 'ch' => false, 'new' => false, 'm' => null];
            $live = $read([]) ?? $empty;
            if (isset($cell['c'])) {
                $was = null;
                foreach ($live['col'] ?? [] as $name => $x) if (Devices::fold($name) === Devices::fold($cell['c'])) { $was = $x['p']; $cell['c'] = $name; }
                $now = $read(self::changes($shop, $tab)) ?? $empty;
                $p = trim((string) ($do['price'] ?? '')) === '' ? null : self::money((string) $do['price']);
                if (!$now['p']) self::reject('Enter the price for all colours first.');
                if ($p === $now['p']) $p = null;
                $p === $was ? self::drop($shop, $tab, $cell) : self::put($shop, $user, $tab, $cell, $p);
                return $read(self::changes($shop, $tab)) ?? $empty;
            }
            $s = $read(self::changes($shop, $tab)) ?? $empty;
            $checked = $s['ok'] ?? false;
            if (array_key_exists('price', $do)) {
                $checked = false;
                if (trim((string) $do['price']) === '') { self::drop($shop, $tab, $cell); return $read(self::changes($shop, $tab)) ?? $empty; }
                $s['p'] = self::money((string) $do['price']);
                $s['q'] = false;
                // Better to hear now than at Go live that a repair is in Junk or has two prices.
                if ($tab === 'repairs') app(RaRetailRateSheet::class)->preview('repair', $shop, ['model_id' => (string) $m->id, 'service' => $cell['r'], 'price' => number_format($s['p'] / 100, 2, '.', '')]);
            }
            if (isset($do['quote'])) { $s['q'] = (bool) $do['quote']; if ($s['q']) $s['h'] = false; }
            if (isset($do['hidden'])) $s['h'] = (bool) $do['hidden'];
            if (isset($do['checked'])) $checked = (bool) $do['checked'];
            if ($s['q'] && !$s['p'] && $tab === 'buy') self::reject('Type a price first. Your till needs it; customers will see "Ask for quote".');
            if (!$s['q'] && !$s['p']) { self::drop($shop, $tab, $cell); return $read(self::changes($shop, $tab)) ?? $empty; }
            $same = $s['p'] === $live['p'] && $s['q'] === $live['q'] && $s['h'] === $live['h'];
            if ($same && !$checked) self::drop($shop, $tab, $cell);
            else self::put($shop, $user, $tab, $cell, $s['p'], $s['q'], $s['h'], $checked);
            return $read(self::changes($shop, $tab)) ?? $empty;
        }, 3);
    }

    /** How many wait on each tab. On a shop that never went live with a tab, its own prices count too. */
    public static function waiting(int $shop): array
    {
        $n = DB::table('ra_price_changes')->where('ra_shop_id', $shop)->groupBy('tab')->selectRaw('tab, COUNT(*) as n')->pluck('n', 'tab');
        return array_map(fn ($t) => (int) ($n[$t] ?? 0), array_combine(array_keys(self::TABS), array_keys(self::TABS)));
    }

    public static function undo(int $shop, int $user, string $tab): int
    {
        $n = DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', $tab)->delete();
        if ($n) RaPriceGrades::audit($shop, $user, 'price_page.undone', ['tab' => $tab, 'count' => $n]);
        return $n;
    }

    /** Empty prices of these models with the suggested one. They wait for Go live like any other. */
    public static function fill(int $shop, int $user, string $tab, Collection $models, string $level, bool $go): int
    {
        $at = ['low' => 0, 'medium' => 1, 'high' => 2][$level];
        $new = [];
        $sold = $tab === 'repairs' ? self::sold(self::trade($shop, $tab, $models, Repairs::models($shop))) : [];
        foreach (self::rows($shop, $tab, $models, true, null, null, $sold) as $d => $rows) foreach ($rows as $row) foreach ($row['cells'] as $k => $c)
            if (!$c['p'] && !$c['q'] && ($c['m'][$at] ?? null) && ($c['mf'] ?? true)) $new[] = [$tab === 'repairs' ? ['d' => $d, 'r' => $c['n']] : ['d' => $d, 'g' => $row['g'], 'key' => $k], (int) $c['m'][$at]];
        if ($go && $new) {
            self::bulk($shop, $user, $tab, array_map(fn ($x) => [$x[0], $x[1], false], $new));
            RaPriceGrades::audit($shop, $user, 'price_page.filled', ['tab' => $tab, 'level' => $level, 'count' => count($new)]);
        }
        return count($new);
    }

    /** @param list<array{array, ?int, bool}> $some cell, price, quote; one that already waits is left alone */
    private static function bulk(int $shop, int $user, string $tab, array $some): void
    {
        foreach (array_chunk($some, 300) as $part) DB::table('ra_price_changes')->insertOrIgnore(array_map(fn ($x) => ['ra_shop_id' => $shop, 'tab' => $tab, 'cell_key' => self::cellKey($x[0]), 'cell' => json_encode($x[0]), 'price_pence' => $x[1], 'ask_quote' => $x[2],
            'hidden' => false, 'checked' => false, 'user_id' => $user, 'created_at' => now(), 'updated_at' => now()], $part));
    }

    // ---------------------------------------------------------------- repair columns

    private static function brandModels(int $shop, int $brand): Collection
    {
        $some = Repairs::models($shop)->where('brand_id', $brand)->values();
        return $some->isEmpty() ? self::reject('Choose a brand first.', 'name') : $some;
    }

    private static function repairName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || preg_match('/[\p{Cc}\p{Cf}]/u', $name)) self::reject('Write a name of 2 to 80 letters.', 'name');
        return $name;
    }

    public static function addRepair(int $shop, int $user, int $brand, string $name, bool $screen = false): void
    {
        $name = self::repairName($name);
        // "Soft OLED" typed as a screen type is kept as "Soft OLED screen", which is what customers read.
        if ($screen && !preg_match('/\b(screen|display)s?\b/i', $name)) $name = self::repairName(strcasecmp(Screens::label($t = Screens::key($name)), $name) === 0 ? Screens::name($t) : "$name screen");
        $models = self::brandModels($shop, $brand);
        if (isset(self::repairColumns($shop, self::rows($shop, 'repairs', $models, false), $models)[Identity::key($name)])) self::reject("You already have $name.", 'name');
        DB::table('ra_price_columns')->updateOrInsert(['ra_shop_id' => $shop, 'device_brand_id' => $brand, 'name_key' => RaPriceGrades::hash($name)], ['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        RaPriceGrades::audit($shop, $user, 'price_page.column_added', ['side' => 'repairs', 'brand' => $brand, 'name' => $name]);
    }

    /** The new name for this repair on every model of the brand. Past bookings and invoices keep the old one. */
    public static function renameRepair(int $shop, int $user, int $brand, string $from, string $name): void
    {
        $name = self::repairName($name);
        $ids = self::brandModels($shop, $brand)->pluck('id');
        $old = Identity::key($from); $new = Identity::key($name);
        DB::transaction(function () use ($shop, $user, $brand, $from, $name, $ids, $old, $new) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $some = function (string $table, string $col) use ($shop, $ids) {
                $out = collect();
                foreach ($ids->chunk(500) as $x) $out = $out->concat(DB::table($table)->where('ra_shop_id', $shop)->whereIn('device_id', $x->all())->get(['id', "$col as name"]));
                return $out->map(function ($r) { $r->key = Identity::key($r->name); return $r; });
            };
            $services = $some('ra_repair_services', 'repair_name'); $types = $some('ra_catalog_repair_types', 'name');
            $own = DB::table('ra_price_columns')->where('ra_shop_id', $shop)->where('device_brand_id', $brand);
            $waiting = array_filter(self::changes($shop, 'repairs'), fn ($x) => $ids->contains($x->cell['d']));
            if ($new !== $old && ($services->contains('key', $new) || $types->contains('key', $new) || (clone $own)->where('name_key', RaPriceGrades::hash($name))->exists()
                || array_filter($waiting, fn ($x) => Identity::key($x->cell['r']) === $new))) self::reject("You already have $name.", 'name');
            foreach ($services->where('key', $old)->pluck('id')->chunk(500) as $x) DB::table('ra_repair_services')->whereIn('id', $x->all())->update(['repair_name' => $name, 'repair_key' => $new, 'updated_at' => now()]);
            foreach ($types->where('key', $old)->pluck('id')->chunk(500) as $x) DB::table('ra_catalog_repair_types')->whereIn('id', $x->all())->update(['name' => $name, 'updated_at' => now()]);
            $type = Repairs::kind($from) === 'screen' ? Repairs::screenType($shop, $brand, $from) : '';
            foreach ($waiting as $x) if (Identity::key($x->cell['r']) === $old) { $c = ['r' => $name] + $x->cell; DB::table('ra_price_changes')->where('id', $x->id)->update(['cell' => json_encode($c), 'cell_key' => self::cellKey($c)]); }
            // A column without prices yet is only a name on the page.
            if (!(clone $own)->where('name_key', RaPriceGrades::hash($from))->update(['name' => $name, 'name_key' => RaPriceGrades::hash($name), 'updated_at' => now()]) && !$services->contains('key', $old) && !$types->contains('key', $old))
                DB::table('ra_price_columns')->insert(['ra_shop_id' => $shop, 'device_brand_id' => $brand, 'name' => $name, 'name_key' => RaPriceGrades::hash($name), 'created_at' => now(), 'updated_at' => now()]);
            // A screen type keeps its trader prices under the shop's own name for it.
            if ($type !== '' && Schema::hasColumn('ra_price_columns', 'screen_type')) if (Screens::key($name) === $type) (clone $own)->where('name_key', RaPriceGrades::hash($name))->update(['screen_type' => null]);
            else DB::table('ra_price_columns')->updateOrInsert(['ra_shop_id' => $shop, 'device_brand_id' => $brand, 'name_key' => RaPriceGrades::hash($name)],
                ['name' => $name, 'screen_type' => $type, 'updated_at' => now()]);
            RaPriceGrades::audit($shop, $user, 'price_page.column_renamed', ['side' => 'repairs', 'brand' => $brand, 'from' => $from, 'to' => $name]);
        }, 3);
    }

    // ---------------------------------------------------------------- the check, and going live

    public static function name(object $m, string $tab, int $g, string $label): string
    {
        return $m->model.($tab !== 'repairs' && $g ? ', '.Devices::size($g) : '').', '.$label;
    }

    /** What going live would do, for the short check: how many are ready, the odd prices, and what stays off the website. */
    public static function check(int $shop, string $tab): array
    {
        $all = Repairs::models($shop);
        $changes = self::changes($shop, $tab);
        $fresh = self::fresh($shop, $tab);
        $touched = array_flip(array_map(fn ($x) => (int) $x->cell['d'], $changes));
        $rows = self::rows($shop, $tab, $all, false, $changes, $fresh);
        $cols = $tab === 'repairs' ? [] : self::columns($shop, $tab);
        $first = $tab === 'sell' ? array_key_first($grades = self::columns($shop, 'buy')) : null;
        // Only a model with a Sell price needs its Buy price looked up.
        $buy = $first ? self::rows($shop, 'buy', $all->filter(fn ($m) => array_filter($rows[$m->id] ?? [], fn ($r) => array_filter($r['cells'], fn ($c) => $c['p'])))->values(), false) : [];
        $column = []; $ready = 0; $online = 0; $noPrice = []; $hidden = []; $stock = []; $new = 0; $sample = null;
        foreach ($all as $m) {
            $on = 0; $any = false; $show = [];
            foreach ($rows[$m->id] ?? [] as $row) foreach ($row['cells'] as $k => $c) {
                $label = $tab === 'repairs' ? $c['n'] : $cols[$k]['label'];
                if ($c['p']) $column[$m->brand."\0".$m->type."\0".$k][] = $c['p'];
                if (!$c['p'] && !$c['q']) continue;
                $any = true;
                if ($c['ch'] || !empty($c['new'])) $new++;
                if ($c['h']) { $hidden[] = ['n' => self::name($m, $tab, $row['g'], $label), 'at' => self::at($m, $tab, $row['g'], $k, $c)]; continue; }
                // The website shows a phone only when there is one to sell.
                if ($tab === 'buy' && empty($c['st'])) { $stock[] = ['n' => self::name($m, $tab, $row['g'], $label)]; continue; }
                $on++;
                if (!$show || $show['g'] === $row['g']) $show = ['g' => $row['g'], 'rows' => [...($show['rows'] ?? []), [$label, $c['q'] ? null : $c['p']]]];
            }
            $online += $on;
            if ($on) $ready++;
            if ($on && (!$sample || (isset($touched[$m->id]) && !$sample['t']) || (isset($touched[$m->id]) === $sample['t'] && count($show['rows']) > count($sample['rows'])))) $sample = ['t' => isset($touched[$m->id]), 'name' => $m->model.($show['g'] ? ' '.Devices::size($show['g']) : '')] + $show;
            if (!$any) $noPrice[] = ['n' => $m->model, 'id' => $m->id];
        }
        $times = max(1.2, (float) config('ra_price_page.odd_times'));
        $mid = [];
        foreach ($column as $k => $p) if (count($p) >= 4) { sort($p); $mid[$k] = $p[intdiv(count($p), 2)]; }
        $odd = [];
        foreach ($all as $m) foreach ($rows[$m->id] ?? [] as $row) foreach ($row['cells'] as $k => $c) {
            if (!$c['p'] || (!$c['ch'] && empty($c['new'])) || !empty($c['ok'])) continue;
            $label = $tab === 'repairs' ? $c['n'] : $cols[$k]['label'];
            $why = null;
            if ($first) foreach ($buy[$m->id] ?? [] as $b) if ($b['g'] === $row['g'] && ($a = $b['cells'][$first]['p'] ?? null) && $c['p'] >= $a) $why = 'You sell '.$grades[$first]['label'].' for '.self::pounds($a).', so you would lose money';
            $x = $mid[$m->brand."\0".$m->type."\0".$k] ?? null;
            if (!$why && $x) $why = $c['p'] > $x * $times ? "Much higher than your other $m->brand prices for $label" : ($c['p'] < $x / $times ? "Much lower than your other $m->brand prices for $label" : null);
            if ($why) $odd[] = ['n' => self::name($m, $tab, $row['g'], $label), 'why' => $why, 'p' => $c['p'], 'at' => self::at($m, $tab, $row['g'], $k, $c)];
        }
        return ['ready' => $ready, 'online' => $online, 'waiting' => $new + count(array_filter($changes, fn ($x) => ($x->cell['c'] ?? '') !== '')), 'fresh' => $fresh, 'odd' => array_slice($odd, 0, 30), 'odds' => count($odd), 'noPrice' => array_slice($noPrice, 0, 5), 'noPrices' => count($noPrice),
            'hidden' => array_slice($hidden, 0, 5), 'hiddens' => count($hidden), 'noStock' => array_slice($stock, 0, 5), 'noStocks' => count($stock), 'sample' => $sample];
    }

    private static function at(object $m, string $tab, int $g, string $k, array $c): array
    {
        return $tab === 'repairs' ? ['d' => $m->id, 'r' => $c['n']] : ['d' => $m->id, 'g' => $g, 'key' => $k];
    }

    public static function pounds(int $p): string
    {
        return '£'.number_format($p / 100, $p % 100 ? 2 : 0);
    }

    /** The first Go live of a tab takes the shop's own prices along. Kept as changes, so it can stop and go on again. */
    public static function prepare(int $shop, int $user, string $tab): int
    {
        if (self::fresh($shop, $tab)) {
            $some = [];
            foreach (self::rows($shop, $tab, Repairs::models($shop), false) as $d => $rows) foreach ($rows as $row) foreach ($row['cells'] as $k => $c)
                if (!empty($c['new'])) $some[] = [$tab === 'repairs' ? ['d' => $d, 'r' => $c['n']] : ['d' => $d, 'g' => $row['g'], 'key' => $k], $c['p'], $c['q']];
            self::bulk($shop, $user, $tab, $some);
        }
        return DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', $tab)->count();
    }

    /** A few at a time, so no request runs long. $after = the last one looked at, so one that can't be saved is not tried for ever. */
    public static function step(int $shop, int $user, string $tab, int $after, int $many = 20): array
    {
        $some = DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', $tab)->where('id', '>', $after)->orderBy('id')->limit($many)->get();
        $models = null; $done = 0; $failed = []; $cells = [];
        // For shops where phones in stock have a price of their own: the Buy prices that really changed, not the ones only going online.
        $watch = $tab === 'buy' && \App\Services\Phones\GridPhones::on($shop);
        $now = fn (array $c) => DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', Devices::cellProducts($shop, (int) $c['d'], (int) $c['g'], (string) $c['key']))->orderBy('id')->pluck('price_pence', 'id')->all();
        foreach ($some as $x) {
            $after = (int) $x->id;
            $cell = json_decode($x->cell, true);
            try {
                $was = $watch ? $now($cell) : null;
                DB::transaction(function () use ($shop, $user, $tab, $x, $cell) {
                    self::apply($shop, $user, $tab, $cell, $x->price_pence === null ? null : (int) $x->price_pence, (bool) $x->ask_quote, (bool) $x->hidden);
                    // Typed again while this ran: that newer one stays, waiting.
                    DB::table('ra_price_changes')->where('id', $x->id)->where('price_pence', $x->price_pence)->where('ask_quote', $x->ask_quote)->where('hidden', $x->hidden)->delete();
                }, 3);
                $done++;
                if ($watch && $now($cell) !== $was) $cells[] = array_intersect_key($cell, ['d' => 1, 'g' => 1, 'key' => 1, 'c' => 1]);
            } catch (ValidationException $e) {
                $models ??= Repairs::models($shop)->keyBy('id');
                $label = $cell['r'] ?? (RaPriceGrades::columns($shop)[$cell['key']]['label'] ?? '');
                $failed[] = ['n' => isset($models[$cell['d']]) ? self::name($models[$cell['d']], $tab, (int) ($cell['g'] ?? 0), $label) : $label, 'why' => collect($e->errors())->flatten()->first()];
            }
        }
        $left = DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', $tab)->where('id', '>', $after)->count();
        if (!$left && $tab === 'sell' && $done) // the old five names have no place on the page any more
            DB::table('ra_trade_conditions')->where('ra_shop_id', $shop)->whereNotNull('standard')->whereNull('page_sort')->where('active', 1)->update(['active' => 0, 'revision' => DB::raw('revision + 1'), 'updated_at' => now()]);
        if ($done) RaPriceGrades::audit($shop, $user, 'price_page.live', ['tab' => $tab, 'count' => $done]);
        return ['done' => $done, 'failed' => $failed, 'after' => $after, 'left' => $left, 'cells' => $cells];
    }

    private static function apply(int $shop, int $user, string $tab, array $cell, ?int $price, bool $quote, bool $hidden): void
    {
        $d = (int) $cell['d'];
        $sheet = app(RaRetailRateSheet::class);
        $write = function (string $kind, array $row) use ($sheet, $shop) { $sheet->write($kind, $shop, $row, $sheet->preview($kind, $shop, $row)['fingerprint']); };
        $web = $hidden ? '0' : '1';
        if ($tab === 'repairs') {
            $write('repair', ['model_id' => (string) $d, 'service' => $cell['r'], 'price' => number_format((int) $price / 100, 2, '.', ''), 'active' => '1', 'publish_website' => $web]);
            if (Schema::hasColumn('ra_repair_services', 'ask_quote')) DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('device_id', $d)->where('repair_key', Identity::key($cell['r']))->update(['ask_quote' => $quote]);
            return;
        }
        $c = RaPriceGrades::find($shop, $cell['key']);
        $g = (int) $cell['g'];
        if ($tab === 'sell') {
            $write('trade', ['model_id' => (string) $d, 'condition' => $c['name'], 'storage_gb' => $g ? (string) $g : '', 'offer' => number_format((int) $price / 100, 2, '.', ''), 'active' => '1', 'publish_website' => $web]);
            DB::table('ra_sell_valuations')->where('ra_shop_id', $shop)->where('device_id', $d)->where('trade_condition_id', $c['id'])->whereNull('junked_at')->whereNull('memory_gb')->where(fn ($q) => $q->whereNull('colour')->orWhere('colour', ''))
                ->when($g, fn ($q) => $q->where('storage_gb', $g), fn ($q) => $q->where(fn ($w) => $w->whereNull('storage_gb')->orWhere('storage_gb', 0)))->update(['ask_quote' => $quote]);
            return;
        }
        Devices::saveBuy($shop, $user, $d, $g, $cell['key'], (string) ($cell['c'] ?? ''), $price);
        $ids = Devices::cellProducts($shop, $d, $g, $cell['key']);
        if (!isset($cell['c'])) DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->update(['publish_website' => !$hidden, 'ask_quote' => $quote, 'updated_at' => now()]);
        // A separate website price would keep the old one online.
        DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->whereNotNull('website_price_pence')->update(['website_price_pence' => DB::raw('price_pence')]);
        $bare = DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->whereIn('product_id', $ids)->whereNull('category_id');
        if ((clone $bare)->exists()) $bare->update(['category_id' => self::phoneCategory($shop, $d), 'updated_at' => now()]);
    }

    /** The website lists a phone only under a category: the one the shop's other devices of this type use, else one named after the type. */
    private static function phoneCategory(int $shop, int $device): int
    {
        $type = DB::table('ra_catalog_devices as m')->join('ra_device_types as t', 't.id', '=', 'm.device_type_id')->where('m.id', $device)->where('t.ra_shop_id', $shop)->first(['t.id', 't.name']);
        $id = DB::table('ra_catalog_product_details as d')->join('ra_catalog_devices as m', 'm.id', '=', 'd.device_id')->join('ra_catalog_categories as c', 'c.id', '=', 'd.category_id')
            ->where('d.ra_shop_id', $shop)->where('c.ra_shop_id', $shop)->where('d.channel', 'buy')->where('c.active', 1)->where('m.device_type_id', $type->id ?? 0)->groupBy('d.category_id')->orderByRaw('COUNT(*) DESC')->value('d.category_id');
        if ($id) return (int) $id;
        $name = mb_substr($type->name ?? 'Devices', 0, 120);
        return (int) (DB::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('active', 1)->whereNull('parent_id')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id')
            ?? DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'channel' => 'buy', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]));
    }
}
