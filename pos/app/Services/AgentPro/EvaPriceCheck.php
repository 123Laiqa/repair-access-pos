<?php

namespace App\Services\AgentPro;

use App\Http\Controllers\{RaDevicePriceGridController, RaRepairPriceSheetController};
use App\Services\AgentChat\RaAgentChat;
use App\Services\Prices\{RaPriceAccessories as Accessories, RaPriceGrades as Grades, RaPricePage as Page};
use App\Services\RepairPrices\RaRepairPriceSheet as Repairs;
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Facades\{Cache, DB, Schema};

/**
 * Eva's weekly price check (owner, 30 Dec 2026). It compares a shop's live prices with the suggested prices the shop already sees, and
 * where there is none, with the shop's own prices for similar models. No AI is asked and nothing leaves the POS. What looks far out is
 * noted, and Eva reminds the owner or a manager while they talk to her: when prices come up, or after a few steps. A price is only ever read here, never written.
 */
final class EvaPriceCheck
{
    /** Its line in ra_eva_waiting holds the day of the last look. */
    private const KIND = 'price';
    public const TABS = ['repairs' => 'Repair price', 'buy' => 'Buy price', 'sell' => 'Sell price', 'accessories' => 'Accessory price'];

    public static function live(): bool
    {
        return !in_array(trim((string) config('ra_eva_price_check.shops')), ['', '0'], true) && Schema::hasTable('ra_eva_price_notes') && Schema::hasTable('ra_eva_waiting');
    }

    private static function shop(int $shop): bool
    {
        return $shop > 0 && self::live() && EvaVoice::named((string) config('ra_eva_price_check.shops'), $shop);
    }

    /** Only the people who may change prices hear about them. */
    public static function on(?object $u): bool
    {
        return $u && self::shop((int) $u->ra_shop_id) && RaDevicePriceGridController::allowed($u) && RaAgentChat::for($u);
    }

    // ---------------------------------------------------------------- the weekly look

    /** Every shop once a week, a few at a time. Returns how many were looked at. */
    public static function run(): int
    {
        if (!self::live()) return 0;
        $n = 0; $shut = \App\Services\RaPrivacyLock::lockedShops();
        $last = DB::table('ra_eva_waiting')->where('kind', self::KIND)->pluck('updated_at', 'ra_shop_id');
        $since = now()->subDays(max(1, (int) config('ra_eva_price_check.every_days')))->addHour()->toDateTimeString(); // the hour keeps it on the same time of the week
        foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $shop) {
            $shop = (int) $shop;
            if (!self::shop($shop) || in_array($shop, $shut) || ($last[$shop] ?? '') > $since) continue;
            if ($n >= (int) config('ra_eva_price_check.shops_a_run')) break;
            try { self::look($shop); $n++; } catch (\Throwable $e) { report($e); } // one shop's trouble never stops the others
        }
        return $n;
    }

    /**
     * Someone who may change prices has just come in. A shop never looked at is looked at now, so the notes are ready when they talk to her.
     * For a new person that is once a day at most in their first two weeks, while the prices are being put in; after that the weekly look is enough.
     */
    public static function begin(object $u): void
    {
        if (!self::on($u) || session('ra_eva_prices_begun') === self::today($u)) return;
        session(['ra_eva_prices_begun' => self::today($u)]);
        $shop = (int) $u->ra_shop_id; $new = $u->created_at && $u->created_at > now()->subDays((int) config('ra_eva_price_check.new_days'));
        $last = DB::table('ra_eva_waiting')->where('ra_shop_id', $shop)->where('kind', self::KIND)->value('updated_at');
        if ($last > now()->subDays($new ? 1 : max(1, (int) config('ra_eva_price_check.every_days')))->toDateTimeString() || !Cache::add("eva-prices-look:$shop", 1, 600)) return;
        \Illuminate\Support\defer(function () use ($shop) { try { self::look($shop); } catch (\Throwable $e) { report($e); } }); // after the page is sent, so nobody waits for it
    }

    /** Looks at one shop now and keeps the notes. @return int how many wait for the shop */
    public static function look(int $shop): int
    {
        $all = self::prices($shop);
        $odd = array_slice(self::odd($all), 0, (int) config('ra_eva_price_check.keep'), true);
        return DB::transaction(function () use ($shop, $all, $odd) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            foreach (DB::table('ra_eva_price_notes')->where('ra_shop_id', $shop)->get() as $n) {
                $k = "$n->tab|$n->cell_key";
                $same = ($all[$k]['p'] ?? null) === (int) $n->price_pence;
                // "It's right", and one noted by hand, hold for as long as the price stays the same.
                if ($same && ($n->ok_at || $n->by_hand)) unset($odd[$k]);
                elseif (!$same || !isset($odd[$k])) DB::table('ra_eva_price_notes')->where('id', $n->id)->delete();
            }
            foreach ($odd as $x) self::keep($shop, $x);
            $open = DB::table('ra_eva_price_notes')->where('ra_shop_id', $shop)->whereNull('ok_at')->pluck('id');
            DB::table('ra_eva_waiting')->updateOrInsert(['ra_shop_id' => $shop, 'kind' => self::KIND], ['ids' => $open->toJson(), 'updated_at' => now(), 'created_at' => now()]);
            Cache::forget("eva-prices:$shop");
            return $open->count();
        }, 3);
    }

    private static function keep(int $shop, array $x, bool $hand = false): void
    {
        DB::table('ra_eva_price_notes')->updateOrInsert(['ra_shop_id' => $shop, 'tab' => $x['tab'], 'cell_key' => $x['key']], ['cell' => json_encode($x['at']), 'name' => mb_substr($x['n'], 0, 255), 'price_pence' => $x['p'],
            'way' => $x['way'], 'why' => mb_substr($x['why'], 0, 255), 'off' => min(1000000, (int) round($x['off'] * 100)), 'by_hand' => $hand, 'ok_at' => null, 'ok_by' => null, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** What a look would note, without keeping it. */
    public static function preview(int $shop): array
    {
        return self::odd(self::prices($shop));
    }

    /**
     * Puts prices on the list by hand, such as one the owner of Repair Access spotted. It stays until the shop changes it or says it is right.
     * @return list<array> the prices found; kept only when $go
     */
    public static function hand(int $shop, string $model, string $repair, string $way, string $why, bool $go): array
    {
        $ids = RaRepairPriceSheetController::search(Repairs::models($shop), $model)->pluck('id')->all();
        $some = $ids ? array_filter(self::prices($shop, ['repairs' => $ids]), fn ($x) => $x['p'] && !$x['quote'] && ($x['kind'] === mb_strtolower($repair) || Identity::key($x['label']) === Identity::key($repair))) : [];
        $odd = self::odd($some);
        $some = array_map(fn ($x) => ['way' => $way, 'why' => $why, 'off' => $odd[$x['id']]['off'] ?? 1] + $x, array_values($some));
        if ($go) { foreach ($some as $x) self::keep($shop, $x, true); Cache::forget("eva-prices:$shop"); }
        return $some;
    }

    /**
     * The shop's prices as the till and the website use them now. @param ?array<string, list<int>> $only tab => models (or accessories)
     * @return array<string, array> by "tab|place": p live price, m suggested [low, medium, high] or null, wait a new price is typed but not live
     */
    private static function prices(int $shop, ?array $only = null): array
    {
        $all = Repairs::models($shop); $out = [];
        $add = function (string $tab, string $key, array $x) use (&$out) { $out["$tab|$key"] = ['id' => "$tab|$key", 'tab' => $tab, 'key' => $key] + $x; };
        foreach (Grades::on($shop) ? array_keys(Page::TABS) : ['repairs'] as $tab) {
            if ($only !== null && empty($only[$tab])) continue;
            $models = $only === null ? $all : $all->whereIn('id', $only[$tab])->values();
            $by = $models->keyBy('id'); $cols = $tab === 'repairs' ? [] : Page::columns($shop, $tab);
            foreach (Page::rows($shop, $tab, $models) as $d => $rows) foreach ($rows as $row) foreach ($row['cells'] as $k => $c) {
                if (!$c['lp'] && !$c['ch']) continue;
                $m = $by[$d]; $label = $tab === 'repairs' ? $c['n'] : $cols[$k]['label'];
                $at = $tab === 'repairs' ? ['d' => $d, 'r' => $c['n']] : ['d' => $d, 'g' => $row['g'], 'key' => (string) $k];
                $what = $tab === 'repairs' ? (isset($c['t']) ? 'screen:'.$c['t'] : ($c['k'] ?? $k)) : $row['g'].':'.$k;
                $add($tab, Page::cellKey($at), ['at' => $at, 'n' => Page::name($m, $tab, $row['g'], $label), 'label' => $label, 'kind' => $c['k'] ?? null, 'p' => $c['lp'], 'm' => $c['m'] ?? null, 'quote' => $c['q'], 'wait' => $c['ch'],
                    'group' => "$m->brand\0$m->type\0$what", 'rank' => true]);
            }
        }
        if (Accessories::on($shop) && ($only === null || !empty($only['accessories']))) {
            $items = Accessories::items($shop, $only['accessories'] ?? null);
            $m = Accessories::suggested($shop, Accessories::lines('list', Accessories::categories($shop), [], [], $items), $all);
            foreach ($items as $i => $x) if ($x['lp']) $add('accessories', hash('sha256', "i$i"), ['at' => ['i' => $i], 'n' => $x['n'], 'label' => $x['n'], 'kind' => null, 'p' => $x['lp'], 'm' => $m[$i] ?? null, 'quote' => $x['q'], 'wait' => $x['ch'], 'group' => (string) $x['c'], 'rank' => false]);
        }
        return $out;
    }

    /** The ones that are far out, furthest first, with the reason in plain words. */
    private static function odd(array $all): array
    {
        $low = (float) config('ra_eva_price_check.low'); $high = (float) config('ra_eva_price_check.high'); $times = max(1.2, (float) config('ra_price_page.odd_times'));
        $groups = []; $charge = []; $out = [];
        foreach ($all as $id => $x) {
            if (!$x['p'] || $x['quote']) continue;
            $groups[$x['tab']."\0".$x['group']][] = $id;
            if ($x['tab'] === 'buy') $charge[$x['at']['d'].':'.$x['at']['g']] ??= $x; // the first grade is the best one
        }
        foreach ($groups as $ids) foreach ($ids as $i => $id) {
            $x = $all[$id]; $p = $x['p']; $found = null;
            $m = array_values(array_filter($x['m'] ?? []));
            if ($x['tab'] === 'sell' && ($b = $charge[$x['at']['d'].':'.$x['at']['g']] ?? null) && $p >= $b['p'])
                $found = ['high', "You sell {$b['label']} for ".Page::pounds($b['p']).', so you would lose money.', 100 + $p / $b['p']]; // losing money comes first
            elseif ($m) {
                [$a, $z] = [min($m), max($m)];
                $says = $a === $z ? 'The suggested price is '.Page::pounds($a).'.' : 'Suggested prices are '.Page::pounds($a).' to '.Page::pounds($z).'.';
                if ($p < $a * $low) $found = ['low', $says, $a / $p];
                elseif ($p > $z * $high) $found = ['high', $says, $p / $z];
            } elseif (($mid = self::middle($all, $ids, $i, $x['rank']))) {
                $says = ($x['rank'] ? 'Your similar models are about ' : 'Your others of this kind are about ').Page::pounds($mid).'.';
                if ($p < $mid / $times) $found = ['low', $says, $mid / $p];
                elseif ($p > $mid * $times) $found = ['high', $says, $p / $mid];
            }
            if ($found) $out[$id] = ['way' => $found[0], 'why' => $found[1], 'off' => $found[2]] + $x;
        }
        uasort($out, fn ($a, $b) => [$b['off'], $a['n']] <=> [$a['off'], $b['n']]);
        return $out;
    }

    /** The middle price of the nearest models: a list runs from new to old, so an old phone is not held against the newest ones. */
    private static function middle(array $all, array $ids, int $i, bool $near): ?int
    {
        $n = $near ? max(4, (int) config('ra_eva_price_check.near')) : count($ids);
        $rest = $ids; unset($rest[$i]);
        if (count($rest) < 4) return null;
        uksort($rest, fn ($a, $b) => [abs($a - $i), $a] <=> [abs($b - $i), $b]);
        $p = array_map(fn ($id) => $all[$id]['p'], array_slice(array_values($rest), 0, $n));
        sort($p);
        $n = count($p); $half = intdiv($n, 2);
        return (int) (round(($n % 2 ? $p[$half] : ($p[$half - 1] + $p[$half]) / 2) / 100) * 100) ?: null; // in whole pounds, as she says it
    }

    // ---------------------------------------------------------------- telling the shop

    /** Notes that still hold: the live price is the one noted, no new one is waiting, and nobody said it is right. Furthest out first. */
    public static function open(int $shop): array
    {
        $notes = DB::table('ra_eva_price_notes')->where('ra_shop_id', $shop)->whereNull('ok_at')->orderByDesc('by_hand')->orderByDesc('off')->orderBy('name')->get();
        if ($notes->isEmpty()) return [];
        $only = [];
        foreach ($notes as $n) { $n->cell = json_decode($n->cell, true); $only[$n->tab][] = (int) ($n->cell['d'] ?? $n->cell['i']); }
        $now = self::prices($shop, array_map(fn ($x) => array_values(array_unique($x)), $only));
        return $notes->filter(fn ($n) => ($x = $now["$n->tab|$n->cell_key"] ?? null) && $x['p'] === (int) $n->price_pence && !$x['wait'] && !$x['quote'])->values()->all();
    }

    /** For the buttons on every page; at most a minute old. */
    public static function count(?object $u): int
    {
        return self::on($u) ? (int) Cache::remember('eva-prices:'.$u->ra_shop_id, 60, fn () => count(self::open((int) $u->ra_shop_id))) : 0;
    }

    /** What the chat, the page and Eva's tool show. */
    public static function show(object $u, int $most = 10): array
    {
        $open = self::open((int) $u->ra_shop_id);
        return ['count' => count($open), 'prices' => array_map(fn ($n) => ['id' => (int) $n->id, 'name' => $n->name, 'kind' => self::TABS[$n->tab], 'price' => Page::pounds((int) $n->price_pence), 'looks' => $n->way === 'low' ? 'Looks too low' : 'Looks too high', 'why' => $n->why, 'url' => self::url($n)], array_slice($open, 0, $most))];
    }

    /** Where this price is changed. */
    private static function url(object $n): string
    {
        $q = $n->tab === 'accessories' ? $n->name : self::model($n);
        if ($n->tab === 'accessories') return route('ra.prices.accessories', ['q' => mb_substr($q, 0, 80)], false);
        return Grades::on((int) $n->ra_shop_id) ? route('ra.prices', ['tab' => $n->tab, 'model' => $n->cell['d']], false) : route('ra.grid.repairs', ['q' => mb_substr($q, 0, 80)], false);
    }

    private static function model(object $n): string
    {
        return (string) DB::table('ra_catalog_devices')->where('ra_shop_id', $n->ra_shop_id)->where('id', $n->cell['d'])->value('model');
    }

    /** The shop says this price is right. She leaves it alone until the price changes. */
    public static function right(object $u, int $id): bool
    {
        $n = DB::table('ra_eva_price_notes')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->whereNull('ok_at')->first();
        if (!$n || !DB::table('ra_eva_price_notes')->where('id', $n->id)->whereNull('ok_at')->update(['ok_at' => now(), 'ok_by' => $u->id, 'updated_at' => now()])) return false;
        Grades::audit((int) $u->ra_shop_id, (int) $u->id, 'eva.price_is_right', ['name' => $n->name, 'price_pence' => (int) $n->price_pence]);
        Cache::forget('eva-prices:'.$u->ra_shop_id);
        return true;
    }

    /** Has this person switched these reminders off on "Reminders and alerts"? */
    private static function quiet(object $u): bool
    {
        return EvaReminders::on($u) && !(EvaReminders::choices((int) $u->id)['topics'][self::KIND] ?? true);
    }

    /** Have they not heard it yet? She says it once after signing in, and once a day for someone who stays signed in. */
    private static function due(object $u): bool
    {
        return self::on($u) && session('ra_eva_prices_told') !== self::today($u) && !self::quiet($u);
    }

    /** One message in the chat. Is this the moment to remind them? Never first thing: when they talk about prices, or after a few messages. */
    public static function moment(object $u, string $body): bool
    {
        if (!self::due($u)) return false;
        [$day, $n] = session('ra_eva_prices_steps', ['', 0]); $n = $day === self::today($u) ? $n + 1 : 1;
        session(['ra_eva_prices_steps' => [self::today($u), $n]]);
        return ($n >= (int) config('ra_eva_price_check.after') || self::aboutPrices($body)) && self::open((int) $u->ra_shop_id);
    }

    private static function aboutPrices(string $body): bool
    {
        return (bool) preg_match('/£\s?\d|\b(pric(e|es|ed|ing)|costs?|charg(e|es|ing)|quotes?|cheap(er|est)?|expensive|how much (is|are|for|do|does|should|to))\b/iu', $body);
    }

    public static function told(object $u): void
    {
        session(['ra_eva_prices_told' => self::today($u)]);
    }

    private static function today(object $u): string
    {
        return $u->id.' '.now('Europe/London')->toDateString();
    }

    public static function words(int $n): string
    {
        return $n === 1 ? "I found a price that doesn't look right. I haven't changed it. Please check it." : "I found $n prices that don't look right. I haven't changed them. Please check them.";
    }

    /** What she is told for a call, or nothing when every price looks right. */
    public static function note(object $u): string
    {
        $x = self::show($u, (int) config('ra_eva_price_check.say'));
        if (!$x['count']) return '';
        $clean = fn (string $s) => trim((string) preg_replace('/\s+/', ' ', str_replace('"', "'", $s)));
        return "\n\n".trim((string) file_get_contents(resource_path('eva/prices.md')))
            ."\n- ".(self::due($u) ? "They have not heard this today. Don't open with it. Say it once: as soon as they talk about prices, stock prices too, or after you have helped with two or three things. Help with what they asked first." : 'They have heard this already, or asked not to. Bring it up only if they ask.')
            ."\n- {$x['count']} in all. ".($x['count'] > count($x['prices']) ? 'The furthest out' : 'They are').":\n".implode("\n", array_map(fn ($p) => '  - id '.$p['id'].': '.$p['kind'].' of "'.$clean($p['name']).'" is '.$p['price'].'. '.$p['looks'].'. '.$clean($p['why']), $x['prices']));
    }
}
