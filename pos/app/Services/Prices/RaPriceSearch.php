<?php

namespace App\Services\Prices;

use App\Services\RaCommercialSettings;
use App\Services\AgentPro\EvaVoice;
use App\Services\RepairPrices\{RaPartSellers, RaRepairPriceSheet as Repairs, RaScreenTypes as Screens};
use App\Services\SiteCopy\{SiteCopy, SiteReader, SiteRules};
use Illuminate\Support\Facades\{Cache, DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * A shop's own price search (27 Dec 2026): it gives Eva websites of its choice for one tab, instead of our own market prices. Eva reads a
 * website's rules first and never searches one that says no, or one she can't tell about. What she finds is a suggestion, or fills empty
 * boxes with the average; either way nothing goes on the website before somebody presses Go live.
 */
final class RaPriceSearch
{
    public const TABS = ['repairs' => 'Repairs', 'buy' => 'Buy', 'sell' => 'Sell', 'accessories' => 'Accessories'];
    public const EVERY = ['week' => 'week', 'month' => 'month', 'quarter' => '3 months'];
    public const SAY = [
        'yes' => 'Yes, I can search this website. How often should I check it?',
        'no' => 'I can’t use this website, because it doesn’t allow its prices to be copied. Please give me another one.',
        'unsure' => 'I can’t find this website’s rules, so I can’t tell if its prices may be copied. Please give me another one.',
        'closed' => 'I can’t open this website. Check the address, or give me another one.',
        'not' => 'That is not a website address. Type it like localshop.co.uk.',
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('ra_price_searches');
    }

    /** Whether prices are read for this shop yet. The screen works without it. */
    public static function reads(int $shop): bool
    {
        return self::ready() && EvaVoice::named((string) config('ra_price_page.own_search.shops'), $shop);
    }

    public static function most(): int
    {
        return max(1, min(20, (int) (RaCommercialSettings::get('price_search_max_sites') ?? 5)));
    }

    private static function row(int $shop, string $tab): ?object
    {
        return self::ready() ? DB::table('ra_price_searches')->where('ra_shop_id', $shop)->where('tab', $tab)->first() : null;
    }

    /** What the pop-up and the question mark show. 'shown' is how often, once the prices on the page are from these websites. */
    public static function state(int $shop, string $tab): array
    {
        $s = self::row($shop, $tab);
        return ['on' => (bool) ($s->active ?? false), 'every' => $s->every ?? 'month', 'fill' => (bool) ($s->fill_average ?? false), 'reads' => self::reads($shop), 'most' => self::most(), 'can' => self::ready(),
            'sites' => self::ready() ? DB::table('ra_price_search_sites')->where('ra_shop_id', $shop)->where('tab', $tab)->orderBy('id')->get(['host', 'rules_read_at'])->map(fn ($x) => ['n' => $x->host, 'ok' => $x->rules_read_at !== null])->all() : [],
            'shown' => self::uses($shop, $s) ? self::EVERY[$s->every] : null, 'last' => $s?->last_checked_at ? \Illuminate\Support\Carbon::parse($s->last_checked_at)->timezone('Europe/London')->format('j F Y') : null];
    }

    private static function uses(int $shop, ?object $s): bool
    {
        return $s && $s->active && $s->last_checked_at && self::reads($shop);
    }

    /** The prices of the shop's own websites by box, or null when it uses ours. @return ?array<string, array{int, int, int}> */
    public static function prices(int $shop, string $tab): ?array
    {
        if (!self::uses($shop, self::row($shop, $tab))) return null;
        return DB::table('ra_shop_market_prices')->where('ra_shop_id', $shop)->where('tab', $tab)->get()->mapWithKeys(fn ($p) => [$p->cell_key => [(int) $p->low_pence, (int) $p->medium_pence, (int) $p->high_pence]])->all();
    }

    public static function lineKey(array $line): string
    {
        return hash('sha256', implode("\0", array_map('strval', $line)));
    }

    /** Eva's answer about one website, from its own rules. */
    public static function ask(int $shop, string $typed): array
    {
        $host = SiteRules::host($typed);
        if (!$host) return ['ok' => false, 'host' => null, 'say' => self::SAY['not']];
        $a = SiteRules::ask($host)['answer'];
        if ($a === 'yes') Cache::put(self::ticket($shop, $host), 1, now()->addDay());
        return ['ok' => $a === 'yes', 'host' => $host, 'say' => self::SAY[$a]];
    }

    private static function ticket(int $shop, string $host): string
    {
        return "ra-price-site:$shop:".sha1($host);
    }

    /** @param list<string> $hosts only websites Eva said yes to */
    public static function save(int $shop, int $user, string $tab, array $hosts, string $every, bool $fill): void
    {
        $no = fn (string $why) => throw ValidationException::withMessages(['sites' => $why]);
        $hosts = array_values(array_unique(array_map(fn ($h) => SiteRules::host($h) ?? $no(self::SAY['not']), $hosts)));
        if (!$hosts) $no('Give Eva a website first.');
        if (count($hosts) > self::most()) $no('You can add up to '.self::most().' websites.');
        DB::transaction(function () use ($shop, $user, $tab, $hosts, $every, $fill, $no) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $q = fn () => DB::table('ra_price_search_sites')->where('ra_shop_id', $shop)->where('tab', $tab);
            $have = $q()->whereNotNull('rules_read_at')->pluck('host')->all();
            foreach ($hosts as $h) if (!in_array($h, $have, true) && !Cache::has(self::ticket($shop, $h))) $no("Tap “Check this website” for $h first.");
            $same = !array_diff($hosts, $have) && !array_diff($have, $hosts);
            $q()->whereNotIn('host', $hosts)->delete();
            foreach ($hosts as $h) $q()->updateOrInsert(['ra_shop_id' => $shop, 'tab' => $tab, 'host' => $h], ['rules_read_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $s = self::row($shop, $tab);
            // Other websites: the prices from the old ones are gone at once, and Eva looks as soon as she can.
            if (!$same) DB::table('ra_shop_market_prices')->where('ra_shop_id', $shop)->where('tab', $tab)->delete();
            $last = $same ? $s?->last_checked_at : null;
            DB::table('ra_price_searches')->updateOrInsert(['ra_shop_id' => $shop, 'tab' => $tab], ['every' => $every, 'fill_average' => $fill, 'active' => true, 'last_checked_at' => $last, 'next_check_at' => $last ? self::next($every, $last) : now(),
                'user_id' => $user, 'updated_at' => now(), 'created_at' => $s->created_at ?? now()]);
            RaPriceGrades::audit($shop, $user, 'price_search.saved', ['tab' => $tab, 'websites' => count($hosts), 'every' => $every, 'fill' => $fill]);
        }, 3);
    }

    /** Back to our own suggested prices. The websites stay on the list for another time. */
    public static function stop(int $shop, int $user, string $tab): void
    {
        DB::table('ra_price_searches')->where('ra_shop_id', $shop)->where('tab', $tab)->update(['active' => false, 'next_check_at' => null, 'updated_at' => now()]);
        RaPriceGrades::audit($shop, $user, 'price_search.stopped', ['tab' => $tab]);
    }

    private static function next(string $every, string $from): \Illuminate\Support\Carbon
    {
        $d = \Illuminate\Support\Carbon::parse($from);
        return match ($every) { 'week' => $d->addWeek(), 'quarter' => $d->addMonthsNoOverflow(3), default => $d->addMonthNoOverflow() };
    }

    /** One search that is due, or null when nothing is. Only for shops it is switched on for. */
    public static function due(): ?object
    {
        if (!self::ready() || in_array(trim((string) config('ra_price_page.own_search.shops')), ['', '0'], true)) return null;
        return DB::table('ra_price_searches as s')->join('ra_shops as p', 'p.id', '=', 's.ra_shop_id')->where('p.status', 'approved')->where('s.active', 1)->whereNotNull('s.next_check_at')->where('s.next_check_at', '<=', now())->orderBy('s.next_check_at')->limit(200)->get(['s.*'])
            ->first(fn ($s) => self::reads((int) $s->ra_shop_id) && RaPriceGrades::on((int) $s->ra_shop_id));
    }

    /** Reads the websites of one search. @return array{sites: int, found: int, filled: int} */
    public static function run(object $s): array
    {
        $shop = (int) $s->ra_shop_id; $tab = $s->tab;
        // Taken first, so a slow website is never read twice at once.
        if (!DB::table('ra_price_searches')->where('id', $s->id)->where('active', 1)->where('next_check_at', $s->next_check_at)->update(['next_check_at' => now()->addHours(6)])) return ['sites' => 0, 'found' => 0, 'filled' => 0];
        $by = []; $read = 0; $read_from = [];
        foreach (DB::table('ra_price_search_sites')->where('ra_shop_id', $shop)->where('tab', $tab)->orderBy('id')->get() as $w) {
            $a = SiteRules::ask($w->host); // its rules may have changed
            if ($a['answer'] === 'closed') continue;
            DB::table('ra_price_search_sites')->where('id', $w->id)->update(['rules_read_at' => $a['answer'] === 'yes' ? now() : null, 'updated_at' => now()]);
            if ($a['answer'] !== 'yes') continue;
            $x = SiteReader::all($w->host, (int) config('ra_price_page.own_search.seconds_per_site'), $a['rules']);
            if ($x['opened']) $read++;
            foreach (self::match($shop, $tab, $x['items']) as $key => $prices) { $by[$key] = [...($by[$key] ?? []), ...$prices]; $read_from[$key][$w->host] = 1; }
        }
        if (!$read) { DB::table('ra_price_searches')->where('id', $s->id)->update(['next_check_at' => now()->addDay()]); return ['sites' => 0, 'found' => 0, 'filled' => 0]; }
        $rows = [];
        foreach ($by as $key => $p) { [$l, $m, $h] = self::three($p); $rows[] = ['ra_shop_id' => $shop, 'tab' => $tab, 'cell_key' => $key, 'low_pence' => $l, 'medium_pence' => $m, 'high_pence' => $h, 'sites' => min(255, count($read_from[$key])), 'created_at' => now(), 'updated_at' => now()]; }
        $done = DB::transaction(function () use ($s, $shop, $tab, $rows) {
            $now = DB::table('ra_price_searches')->where('id', $s->id)->lockForUpdate()->first();
            if (!$now->active || $now->updated_at !== $s->updated_at) return false; // changed or stopped while this ran
            DB::table('ra_shop_market_prices')->where('ra_shop_id', $shop)->where('tab', $tab)->delete();
            foreach (array_chunk($rows, 300) as $some) DB::table('ra_shop_market_prices')->insert($some);
            DB::table('ra_price_searches')->where('id', $s->id)->update(['last_checked_at' => now(), 'next_check_at' => self::next($now->every, now()->toDateTimeString())]);
            return true;
        });
        $filled = 0;
        if ($done && $s->fill_average) {
            // Empty boxes only, and only as waiting prices: nobody is here to look, so nothing goes live.
            $models = Repairs::models($shop);
            $filled = $tab === RaPriceAccessories::TAB ? RaPriceAccessories::fill($shop, (int) $s->user_id, RaPriceAccessories::categories($shop), 0, $models, 'medium', true) : RaPricePage::fill($shop, (int) $s->user_id, $tab, $models, 'medium', true);
        }
        RaPriceGrades::audit($shop, (int) $s->user_id, 'price_search.checked', ['tab' => $tab, 'websites' => $read, 'found' => count($rows), 'filled' => $filled, 'kept' => $done]);
        return ['sites' => $read, 'found' => count($rows), 'filled' => $filled];
    }

    /** Cheapest, average and dearest, after leaving out prices far from the middle. */
    public static function three(array $p): array
    {
        sort($p); $mid = $p[intdiv(count($p), 2)]; $far = max(1.2, (float) config('ra_price_page.odd_times'));
        if (count($p) >= 3) $p = array_values(array_filter($p, fn ($x) => $x <= $mid * $far && $x >= $mid / $far));
        $avg = array_sum($p) / count($p);
        return [$p[0], count(array_unique($p)) === 1 ? $p[0] : max(1, (int) round($avg / 100)) * 100, end($p)];
    }

    /** Which boxes these prices belong to. A name that could be two things is left out. @return array<string, list<int>> */
    public static function match(int $shop, string $tab, array $items): array
    {
        $out = []; $types = null; $models = SiteCopy::models($shop); $all = Repairs::models($shop)->keyBy('id');
        if ($tab === 'repairs') { $brand = $all->pluck('brand_id', 'id'); $names = []; foreach (RaPricePage::rows($shop, 'repairs', $all->values(), false) as $d => $rows) foreach ($rows[0]['cells'] as $c) $names[$d][] = $c; }
        elseif ($tab !== 'accessories') $grades = self::grades($shop, $tab);
        else $plain = $all->mapWithKeys(fn ($m) => [$m->id => trim(preg_replace('/[^a-z0-9+]+/', ' ', mb_strtolower(Repairs::modelKey($m->brand, $m->model))))])->filter()->all();
        foreach ($items as $i) {
            $text = $i['name'].' '.$i['group']; $sell = (bool) preg_match(SiteCopy::SELL, $text); $keys = [];
            if ($tab === 'repairs') {
                if ($sell || !($m = SiteCopy::modelIn(SiteCopy::key($i['name']), $models)) || $m[1] === '') continue;
                $kind = Repairs::kind($i['name']); $d = $m[0]->id;
                if (!$kind && !preg_match(SiteCopy::REPAIR, $text)) continue;
                $t = $kind === 'screen' ? Screens::key($i['name'], (string) ($all[$d]->model ?? '')) : null; $hit = [];
                foreach ($names[$d] ?? [] as $c) if ($kind === 'screen' ? $c['k'] === 'screen' && ($c['t'] ?? '') === $t : ($kind ? $c['k'] === $kind : SiteCopy::key($c['n']) === $m[1])) $hit[] = RaPricePage::cellKey(['d' => $d, 'r' => $c['n']]);
                if (count($hit) === 1) $keys = $hit;
            } elseif ($tab === 'accessories') {
                if ($sell || preg_match(SiteCopy::REPAIR, $i['name'])) continue;
                $types ??= RaAccessoryKinds::on($shop); $base = RaAccessorySuggest::base($i['name'], $types); $plug = RaPriceAccessories::plug(null, $i['name']);
                foreach (RaPartSellers::fits($i['name'], $plain) as $d) $keys[] = self::lineKey([$base, $d, null]);
                if (!$keys) { $keys[] = self::lineKey([($types ? RaAccessoryTypes::lineOf($i['name']) : null) ?? RaAccessorySuggest::full($i['name'], $types), null, null]); if ($plug !== '') $keys[] = self::lineKey([$base, null, $plug]); }
            } else {
                if ($sell !== ($tab === 'sell') || preg_match(SiteCopy::REPAIR, $i['name'])) continue;
                $n = preg_replace(SiteCopy::SELL, ' ', $i['name']); $g = 0; $grade = [];
                if (preg_match_all('/\b(\d{1,4})\s*(gb|tb)\b/i', $n, $z, PREG_SET_ORDER)) { if (count($z) > 1) continue; $g = (int) $z[0][1] * (strtolower($z[0][2]) === 'tb' ? 1024 : 1); $n = str_replace($z[0][0], ' ', $n); }
                foreach ($grades as $word => $key) if (preg_match($re = '/(?<![\pL\d])'.preg_quote((string) $word, '/').'(?![\pL\d])/iu', $n)) { $grade[$key] = 1; $n = preg_replace($re, ' ', $n); }
                $m = SiteCopy::modelIn(SiteCopy::key($n), $models);
                if ($m && count($grade) === 1) $keys[] = RaPricePage::cellKey(['d' => $m[0]->id, 'g' => $g, 'key' => array_key_first($grade)]);
            }
            foreach (array_unique($keys) as $k) $out[$k][] = (int) $i['price'];
        }
        return $out;
    }

    /** Words a website may use for each grade or condition, the longest first: "very good" is never "good". */
    private static function grades(int $shop, string $tab): array
    {
        $out = [];
        foreach (RaPricePage::columns($shop, $tab) as $key => $c)
            foreach ([mb_strlen($c['name']) > 2 ? $c['name'] : null, $c['label'], ...($c['std'] ? [config("ra_device_sheet.conditions.{$c['std']}.name"), ...config("ra_device_sheet.conditions.{$c['std']}.also")] : [])] as $n) if ($n) $out[mb_strtolower($n)] ??= $key;
        uksort($out, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        return $out;
    }
}
