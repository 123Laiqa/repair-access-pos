<?php

namespace App\Services\AgentChat;

use App\Http\Controllers\{RaDevicePriceGridController, RaFastRepairController};
use App\Models\User;
use App\Services\Prices\{RaPriceGrades, RaPriceModels, RaPricePage};
use App\Services\RaLiveChatEva as Words;
use App\Services\RaRetailRateSheet;
use App\Services\RaStockCount;
use App\Services\RepairPrices\RaRepairPriceSheet as Sheet;
use App\Support\{RaActiveBranch, RaRepairServiceIdentity as Identity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Jobs the typed chat does in one go (owner, 30 Dec 2026): models the shop doesn't have yet, their repair prices and the parts in stock.
 * Everything is read back on a card first. A typed yes saves the models and prices, as a spoken one does with Eva; a stock count always
 * waits for the tap. The saving itself is done by the POS's own price, model and stock code, so its checks and records are the same.
 */
final class RaAgentJobs
{
    private const TYPES = ['phone' => 'Mobile Phones', 'tablet' => 'Tablets', 'laptop' => 'Laptops', 'watch' => 'Smart Watches', 'console' => 'Game Consoles'];
    public const MOST = 1000000; // £10,000, as on the Prices page

    /** Prices, new models and stock: the owner or a manager, as everywhere else in the POS. */
    public static function manages(User $u): bool
    {
        return RaDevicePriceGridController::allowed($u) && RaPriceModels::ready();
    }

    /** At the counter a cashier may also type the price of a repair that isn't in the list yet. */
    private static function books(User $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) && RaAgentChat::opens($u, 'ra.fast_repair');
    }

    // ---------------------------------------------------------------- finding models

    private static function norm(string $brand, string $model): string
    {
        $m = Words::norm($model);
        foreach (array_filter([Words::norm($brand), 'apple', 'samsung', 'google']) as $b) if ($b !== 'iphone' && str_starts_with($m, $b.' ')) $m = substr($m, strlen($b) + 1);
        return trim(preg_replace(['/\bgalaxy\b/', '/\b5g\b/', '/\bgeneration\b/', '/\s+/'], ['', '', 'gen', ' '], $m) ?? $m);
    }

    public static function shopModels(int $shop): array
    {
        $out = Sheet::models($shop)->map(fn ($m) => ['id' => $m->id, 'brand' => (string) $m->maker, 'model' => $m->model, 'n' => self::norm($m->maker, $m->model)])->all();
        // Typed in at the counter by name, before the shop had a device list.
        foreach (DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)->whereNull('device_id')->distinct()->get(['device_brand', 'device_model']) as $s)
            $out[] = ['id' => 0, 'brand' => (string) $s->device_brand, 'model' => trim((string) $s->device_model), 'n' => self::norm((string) $s->device_brand, (string) $s->device_model)];
        // "Nokia 3310" is the same as 3310 under Nokia.
        foreach ($out as &$m) $m['same'] = [$m['n'], self::norm('', $m['brand']).' '.$m['n'], self::norm('', $m['brand'].' '.$m['model'])];
        return $out;
    }

    /** Our own list of devices: normal name => [type, brand, model, year]. */
    public static function ours(): array
    {
        static $all = null;
        if ($all !== null) return $all;
        $all = [];
        foreach ((array) require database_path('data/ra_device_catalogue_2026.php') as $x) $all[self::norm($x[1], $x[3])] ??= [$x[0], $x[1], $x[3], (int) $x[4]];
        return $all;
    }

    /**
     * @return array{id: int, brand: string, model: string, kind: string, new: bool, known: bool, year: ?int, like: list<string>}
     * the shop's own model with exactly this name, else the one to add. "iPhone 15" is never taken for "iPhone 15 Pro".
     */
    public static function find(array $models, string $model, string $brand = '', string $kind = ''): array
    {
        $n = self::norm($brand, $model);
        $same = array_values(array_filter($models, fn ($m) => in_array($n, $m['same'], true)));
        usort($same, fn ($a, $b) => [$a['id'] === 0, $a['id']] <=> [$b['id'] === 0, $b['id']]);
        if ($same) return ['new' => false, 'known' => true, 'kind' => '', 'year' => null, 'like' => []] + $same[0];
        $ask = array_filter(explode(' ', $n));
        $like = array_values(array_unique(array_map(fn ($m) => $m['model'], array_filter($models, fn ($m) => !array_diff($ask, explode(' ', $m['n'])) || !array_diff(explode(' ', $m['n']), $ask)))));
        $o = self::ours()[$n] ?? null;
        $name = mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $model) ?? ''), 0, 120);
        return ['id' => 0, 'brand' => $o[1] ?? mb_substr(trim($brand), 0, 80), 'model' => $o[2] ?? $name, 'kind' => Sheet::type($o[0] ?? $kind, $o[2] ?? $name), 'new' => true, 'known' => $o !== null, 'year' => $o[3] ?? null, 'like' => array_slice($like, 0, 6)];
    }

    /** The repairs a model has: [['id', 'repair', 'pence'], ...] */
    public static function repairs(int $shop, array $m): array
    {
        return DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)
            ->when($m['id'], fn ($q) => $q->where('device_id', $m['id']), fn ($q) => $q->whereNull('device_id')->where('device_brand', $m['brand'])->where('device_model', $m['model']))
            ->orderBy('repair_name')->get(['id', 'repair_name', 'price_pence'])->map(fn ($r) => ['id' => (int) $r->id, 'repair' => trim($r->repair_name), 'pence' => (int) $r->price_pence])->all();
    }

    /** "lcd", "screen" and "display repair" as this shop names them, else a tidy name. $kept: for a long list, so the shop's names are read once. */
    public static function repairName(int $shop, string $said, array $m, ?array &$kept = null): string
    {
        $said = mb_substr(trim(preg_replace('/[\p{C}\s]+/u', ' ', $said) ?? ''), 0, 80);
        if ($said === '') return '';
        // This model has one repair of that kind: that is the one, whatever the word.
        $kind = Words::kinds(Words::norm($said), true);
        $plain = trim(preg_replace('/\b(repairs?|replacements?|replace|fix|price|new|the|a|broken|cracked)\b/', ' ', Words::norm($said)) ?? '');
        $loose = in_array(preg_replace('/\s+/', ' ', $plain), ['screen', 'lcd', 'lcd screen', 'display', 'battery', 'charging port', 'charging', 'back glass', 'camera', 'rear camera', 'back camera'], true);
        $names = $m['new'] ? [] : ($kept['of'][$m['id'].'|'.$m['brand'].'|'.$m['model']] ??= array_column(self::repairs($shop, $m), 'repair'));
        foreach ([$names, $kept['all'] ??= DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)->distinct()->pluck('repair_name')->all()] as $list) {
            foreach ($list as $x) if (Identity::key($x) === Identity::key($said)) return trim($x);
            $of = array_values(array_filter($list, fn ($x) => $kind && Words::kinds(Words::norm($x), true) === $kind));
            if ($loose && count($of) === 1) return trim($of[0]);
        }
        $known = $kept['known'][$said] ??= RaPricePage::knownRepair($shop, $said);
        if ($known !== $said) return trim($known);
        if (preg_match('/^lcds?( screen| display)?( repair| replacement)?s?$/i', $said)) return 'LCD screen';
        return mb_strtoupper(mb_substr($said, 0, 1)).mb_substr($said, 1);
    }

    /** What the chat is told about models: is each one in the shop, and its own prices. Never stock or cost. */
    public static function check(User $u, array $asked, string $repair = ''): array
    {
        $shop = (int) $u->ra_shop_id;
        $models = self::shopModels($shop);
        $out = [];
        foreach (array_slice($asked, 0, 20) as $a) {
            if (!is_array($a) || trim((string) ($a['model'] ?? '')) === '') continue;
            $m = self::find($models, (string) $a['model'], (string) ($a['brand'] ?? ''), (string) ($a['kind'] ?? ''));
            if (!$m['new']) {
                $rows = self::repairs($shop, $m);
                $kind = $repair !== '' ? Words::kinds(Words::norm($repair)) : []; // "screen and battery" is two
                $some = $kind ? array_values(array_filter($rows, fn ($r) => array_intersect(Words::kinds(Words::norm($r['repair']), true), $kind))) : $rows;
                $out[] = ['model' => $m['model'], 'in_the_shop' => true, 'repairs' => array_map(fn ($r) => ['repair' => $r['repair'], 'price' => $r['pence'] ? RaPricePage::pounds($r['pence']) : 'No price yet'], array_slice($some, 0, 15))]
                    + ($some ? [] : ['note' => $repair !== '' ? "It has no $repair price yet. Ask what to charge." : 'It has no repair prices yet.']);
                continue;
            }
            $out[] = ['model' => $m['model'], 'in_the_shop' => false, 'brand' => $m['brand'] ?: 'Ask which brand it is.', 'note' => $m['known'] ? 'A real model that is not in this shop yet. Offer to add it and carry on.' : 'Not in this shop and not in our list of devices. Check the name with the person, then it can be added.']
                + ($m['like'] ? ['like_it_in_the_shop' => $m['like']] : []);
        }
        return ['models' => $out, 'can_add' => self::manages($u) ? 'You can add models and prices for this person with price_job.' : (self::books($u) ? 'For a booking, this person can add the price of a repair that is not in the list yet: price_job with for_booking. They cannot change prices or stock: that is the owner or a manager.' : 'Only the shop owner or a manager can add models and prices.')]
            + (count($models) ? [] : ['shop' => 'This shop has no phone models yet.']);
    }

    // ---------------------------------------------------------------- the job: read back, then saved

    private static function pence(mixed $raw): ?int
    {
        return RaDevicePriceGridController::money(str_replace([',', ' '], '', is_scalar($raw) ? (string) $raw : ''));
    }

    /** @return array{0: array, 1: ?int} what the chat is told, and the card */
    public static function ask(User $u, int $thread, array $rows, bool $booking = false, string $branch = ''): array
    {
        $shop = (int) $u->ra_shop_id;
        $boss = self::manages($u);
        $booking = $booking || !$boss; // at the counter this only ever adds a price that is missing, as Book Repair itself lets them
        if (!$boss && !self::books($u)) return [['error' => 'Only the shop owner or a manager can add models, prices or stock. Say so, and offer to do what this person can do.'], null];
        $rows = array_slice(array_values(array_filter($rows, 'is_array')), 0, 30);
        if (!$rows) return [['error' => 'Send at least one item with a model and a repair.'], null];
        $models = self::shopModels($shop); $items = $ask = $odd = $same = [];
        $branches = RaActiveBranch::allowed($u);
        $into = $branch !== '' ? $branches->first(fn ($b) => mb_strtolower($b->name) === mb_strtolower(trim($branch))) ?? $branches->first(fn ($b) => str_contains(mb_strtolower($b->name), mb_strtolower(trim($branch)))) : $branches->firstWhere('id', RaActiveBranch::id($u));
        foreach ($rows as $r) {
            $m = self::find($models, (string) ($r['model'] ?? ''), (string) ($r['brand'] ?? ''), (string) ($r['kind'] ?? ''));
            if (trim($m['model']) === '') { $ask[] = 'Which model?'; continue; }
            if ($m['new'] && $m['brand'] === '') { $ask[] = "Which brand is {$m['model']}?"; continue; }
            if (!$m['id'] && !$m['new'] && $boss) $m = ['new' => true, 'kind' => Sheet::type('', $m['model'])] + $m; // typed at the counter before: it joins the device list now
            $repair = self::repairName($shop, (string) ($r['repair'] ?? ''), $m);
            if ($repair === '') { $ask[] = "Which repair for {$m['model']}?"; continue; }
            $was = null;
            foreach ($m['id'] || !$m['new'] ? self::repairs($shop, $m) : [] as $x) if (Identity::key($x['repair']) === Identity::key($repair)) $was = $x['pence'];
            $said = trim((string) ($r['price'] ?? ''));
            $pence = $said === '' ? null : self::pence($said);
            if ($said !== '' && (!$pence || $pence > self::MOST)) { $ask[] = "The price for {$m['model']} $repair must be like 120 or 119.99."; continue; }
            if (!$boss && $was !== null) return [['error' => "{$m['model']} $repair is in the list already at ".RaPricePage::pounds($was).'. Only the owner or a manager can change it. Use book_repair.'], null];
            $n = $r['stock'] ?? null;
            $stock = $boss && is_numeric($n) ? (int) $n : null;
            if ($stock !== null && ($stock < 0 || $stock > 9999)) { $ask[] = "How many {$m['model']} $repair parts, from 0 to 9999?"; continue; }
            if (!$pence && !$was) { $ask[] = "What do you charge for {$m['model']} $repair?"; continue; }
            if (!$pence && $stock === null) { $ask[] = "What should {$m['model']} $repair be? It is ".RaPricePage::pounds($was).' now.'; continue; }
            if ($stock !== null && !$into) { $ask[] = $branch !== '' ? 'That branch is not one of theirs. Which one: '.$branches->pluck('name')->implode(', ').'?' : 'This person has no branch to put stock in.'; continue; }
            if ($pence && $pence === $was && $stock === null) { $same[] = "{$m['model']} $repair is ".RaPricePage::pounds($was).' already'; continue; }
            if ($pence && ($pence < 500 || $pence > 80000)) $odd[] = "{$m['model']} $repair at ".RaPricePage::pounds($pence);
            $part = $stock === null ? null : self::part($shop, $m, $repair);
            $have = $part ? (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $into->id)->where('ra_product_id', $part->id)->value('quantity') : 0;
            $items[$m['brand'].'|'.$m['model'].'|'.Identity::key($repair)] = ['id' => $m['id'], 'brand' => $m['brand'], 'model' => $m['model'], 'kind' => $m['kind'] ?: 'phone', 'year' => $m['year'], 'new' => $m['new'], 'repair' => $repair, 'was' => $was, 'pence' => $pence,
                'stock' => $stock === null ? null : (!empty($r['more']) ? $have + $stock : $stock), 'had' => $stock === null ? null : $have, 'part' => $part->id ?? null, 'part_name' => $part->name ?? null];
        }
        if ($ask) return [['nothing_saved' => 'Ask this first, in one short question.', 'ask' => array_values(array_unique($ask))], null];
        if (!$items) return [['nothing_to_save' => implode('. ', $same).'. '.($booking ? 'Carry on with the booking: use book_repair, or look if Book Repair is open.' : 'Say so.')], null];
        return self::waits($u, $thread, array_values($items), $booking, $into, $branches, $odd, (bool) array_filter($rows, fn ($r) => !empty($r['more'])));
    }

    /** Puts the job on a card. @return array{0: array, 1: int} */
    private static function waits(User $u, int $thread, array $items, bool $booking, ?object $into, \Illuminate\Support\Collection $branches, array $odd, bool $more): array
    {
        $shop = (int) $u->ra_shop_id; $boss = self::manages($u);
        // Only one card of this kind waits at a time: the newer one takes its place.
        DB::table('ra_agent_pro_actions')->where('ra_shop_id', $shop)->where('user_id', $u->id)->where('kind', 'prices')->where('status', 'waiting')->update(['status' => 'declined', 'updated_at' => now()]);
        $id = (int) DB::table('ra_agent_pro_actions')->insertGetId(['ra_shop_id' => $shop, 'user_id' => $u->id, 'kind' => 'prices', 'status' => 'waiting', 'expires_at' => now()->addMinutes((int) config('ra_agent_typed.job_minutes')), 'created_at' => now(), 'updated_at' => now(),
            'details' => Crypt::encryptString(json_encode(['thread' => $thread, 'items' => $items, 'booking' => $booking, 'boss' => $boss, 'branch' => $into ? ['id' => (int) $into->id, 'name' => $into->name] : null, 'saved' => false], JSON_THROW_ON_ERROR))]);
        $stock = array_filter($items, fn ($i) => $i['stock'] !== null);
        return [['nothing_saved_yet' => 'Nothing is added or saved yet. A card with this is on their screen. Read it back in a few short lines and ask "Shall I save it?"', 'read_back' => array_map(fn ($i) => self::line($i, $more), $items)]
            + ($stock ? ['stock' => "The stock goes into {$into->name}. ".($branches->count() > 1 ? 'Other branches: '.$branches->where('id', '!=', $into->id)->pluck('name')->implode(', ').'. ' : '').'A stock count needs their tap on Yes: tell them a tap saves everything, and a typed yes saves only the prices.'] : [])
            + ($odd ? ['check' => 'Say these look unusual and ask if they are right: '.implode('; ', $odd)] : []), $id];
    }

    private static function words(string $x): array
    {
        return array_values(array_filter(array_map(fn ($w) => strlen($w) > 3 ? preg_replace('/(?<=[^s])s$/', '', $w) : $w, explode(' ', Words::norm($x))), 'strlen'));
    }

    private static function products(int $shop): \Illuminate\Support\Collection
    {
        return DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where('sku', 'not like', 'RA-TILL-%')->orderBy('name')->get(['id', 'name', 'sku', 'serialized', 'price_pence']);
    }

    /** The one with exactly this name or code, else all that have every word of it. */
    private static function fits(\Illuminate\Support\Collection $all, string $said): \Illuminate\Support\Collection
    {
        $low = mb_strtolower(trim($said)); $w = self::words($said);
        $same = $all->filter(fn ($p) => mb_strtolower((string) $p->sku) === $low || mb_strtolower($p->name) === $low)->values();
        return $same->isNotEmpty() || !$w ? $same : $all->filter(fn ($p) => !array_diff($w, self::words($p->name)))->values();
    }

    /** The shop's own names and prices for products someone typed. Never stock or cost. */
    public static function checkProducts(User $u, array $names): array
    {
        if (!RaAgentChat::opens($u, 'ra.checkout') && !RaAgentChat::opens($u, 'ra.inventory')) return ['error' => 'Products are not open to this person.'];
        $all = self::products((int) $u->ra_shop_id); $out = [];
        foreach (array_slice($names, 0, 10) as $n) if (is_scalar($n) && trim((string) $n) !== '') {
            $fit = self::fits($all, (string) $n);
            $out[] = ['asked' => (string) $n] + ($fit->isEmpty() ? ['note' => 'Not in the shop\'s products. Offer to add it.'] : ['products' => $fit->take(10)->map(fn ($p) => ['name' => $p->name, 'price' => $p->price_pence ? RaPricePage::pounds((int) $p->price_pence) : 'No price yet'])->all()]);
        }
        return ['products' => $out];
    }

    /**
     * Stock of things the shop sells: a new count, or more on top. Always a card with a tap, and the number there now is only on the card.
     * @return array{0: array, 1: ?int}
     */
    public static function stock(User $u, int $thread, array $rows, string $branch = ''): array
    {
        if (!self::manages($u)) return [['error' => 'Only the shop owner or a manager can change stock. Say so, and offer to do what this person can do.'], null];
        $shop = (int) $u->ra_shop_id; $branches = RaActiveBranch::allowed($u);
        $into = $branch !== '' ? $branches->first(fn ($b) => str_contains(mb_strtolower($b->name), mb_strtolower(trim($branch)))) : $branches->firstWhere('id', RaActiveBranch::id($u));
        if (!$into) return [['nothing_saved' => 'Ask this first.', 'ask' => ['Which branch: '.$branches->pluck('name')->implode(', ').'?']], null];
        $all = self::products($shop);
        $items = $ask = [];
        foreach (array_slice(array_values(array_filter($rows, 'is_array')), 0, 30) as $r) {
            $said = mb_substr(trim((string) ($r['product'] ?? '')), 0, 180); $n = $r['count'] ?? null;
            if ($said === '') { $ask[] = 'Which product?'; continue; }
            if (!is_numeric($n) || $n < 0 || $n > 9999) { $ask[] = "How many $said?"; continue; }
            $fit = self::fits($all, $said);
            if ($fit->isEmpty()) return [['not_in_the_shop' => $said, 'do_next' => 'Say it is not in their products yet and offer to add it now: ask what it sells for, then add it on the products page. If it is a part for a repair, use price_job.'], null];
            if ($fit->count() > 1) { $ask[] = "Which $said: ".$fit->take(8)->pluck('name')->implode(', ').'?'; continue; }
            $p = $fit->first();
            if ($p->serialized) return [['error' => "{$p->name} is tracked by IMEI, so each one is added with its own number. Open Add stock for it."], null];
            $have = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $into->id)->where('ra_product_id', $p->id)->value('quantity');
            $items[$p->id] = self::ITEM + ['model' => $p->name, 'stock' => !empty($r['more']) ? $have + (int) $n : (int) $n, 'had' => $have, 'part' => (int) $p->id, 'part_name' => $p->name];
        }
        if ($ask || !$items) return [['nothing_saved' => 'Ask this first, in one short question.', 'ask' => $ask ?: ['Which product, and how many?']], null];
        return self::waits($u, $thread, array_values($items), false, $into, $branches, [], (bool) array_filter($rows, fn ($r) => !empty($r['more'])));
    }

    private const ITEM = ['id' => 0, 'brand' => '', 'kind' => '', 'year' => null, 'new' => false, 'repair' => '', 'was' => null, 'pence' => null];

    /** One line of the read-back, for the chat. It never says how many there were before. */
    private static function line(array $i, bool $more): string
    {
        return $i['model'].($i['new'] ? ' (new, will be added)' : '').($i['repair'] !== '' ? ', '.$i['repair'] : '').($i['pence'] ? ': '.RaPricePage::pounds($i['pence']).($i['was'] && $i['was'] !== $i['pence'] ? ' (was '.RaPricePage::pounds($i['was']).')' : '') : '')
            .($i['stock'] !== null ? ($more ? ', more parts for stock as on the card' : ", {$i['stock']} in stock") : '');
    }

    /** The shop's own part for this model and repair, if it has one. */
    private static function part(int $shop, array $m, string $repair): ?object
    {
        $q = fn () => DB::table('ra_products as p')->where('p.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.serialized', 0);
        $name = self::partName($m['model'], $repair);
        if ($p = $q()->whereRaw('LOWER(p.name) = ?', [mb_strtolower($name)])->orderBy('p.id')->first(['p.id', 'p.name'])) return $p;
        $kind = Sheet::kind($repair);
        // The shop's own name for it, such as "iPhone 13 LCD screen (grade A)" for the iPhone 13 screen. Never the 13 Pro's.
        $bare = fn (string $x) => trim(preg_replace('/\s+/', ' ', preg_replace('/\([^)]*\)|\b(lcds?|oled|incell|screens?|displays?|batter(y|ies)|charging|charge|ports?|back|rear|glass|cameras?|assembly|replacement|repair|spare|parts?|new|genuine|original|copy|black|white|with|frame|for)\b/', ' ', self::norm($m['brand'], $x)) ?? ''));
        $like = $kind ? $q()->where('p.category', 'like', '%part%')->where('p.name', 'like', '%'.addcslashes($m['model'], '%_\\').'%')->limit(50)->get(['p.id', 'p.name'])->filter(fn ($p) => Sheet::kind($p->name) === $kind && $bare($p->name) === self::norm($m['brand'], $m['model']))->values() : collect();
        if ($like->count() === 1) return $like[0];
        if (!$m['id']) return null;
        $fits = $kind ? $q()->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('d.ra_shop_id', $shop)->where('d.device_id', $m['id'])->where('d.channel', 'parts')->get(['p.id', 'p.name'])->filter(fn ($p) => Sheet::kind($p->name) === $kind)->values() : collect();
        return $fits->count() === 1 ? $fits[0] : null;
    }

    private static function partName(string $model, string $repair): string
    {
        return mb_substr($model.' '.trim(preg_replace('/\s*\b(repair|replacement)s?\b/i', '', $repair) ?: $repair), 0, 180);
    }

    public static function waiting(User $u, int $thread): ?object
    {
        $a = DB::table('ra_agent_pro_actions')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->where('kind', 'prices')->where('status', 'waiting')->where('expires_at', '>', now())->orderByDesc('id')->first();
        return $a && (json_decode(Crypt::decryptString($a->details), true)['thread'] ?? 0) === $thread ? $a : null;
    }

    /** The card as it stands now, for this person only. */
    public static function card(User $u, int $id): ?array
    {
        $a = DB::table('ra_agent_pro_actions')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->where('kind', 'prices')->first();
        if (!$a) return null;
        $d = json_decode(Crypt::decryptString($a->details), true);
        $p = fn (?int $x) => $x ? RaPricePage::pounds($x) : null;
        return ['type' => 'job', 'id' => $id, 'status' => $a->status === 'waiting' && now()->greaterThan($a->expires_at) ? 'expired' : $a->status, 'saved' => $d['saved'], 'branch' => array_filter($d['items'], fn ($i) => $i['stock'] !== null) ? $d['branch']['name'] : null,
            'rows' => array_map(fn ($i) => ['model' => $i['model'], 'new' => $i['new'], 'repair' => $i['repair'], 'price' => $p($i['pence']), 'was' => $i['pence'] ? $p($i['was']) : null, 'stock' => $i['stock'], 'had' => $i['had'], 'part' => $i['stock'] !== null ? $i['part_name'] ?? self::partName($i['model'], $i['repair']) : null, 'part_new' => $i['stock'] !== null && !$i['part'], 'sells' => $p($i['pence'] ?? $i['was'])], $d['items'])];
    }

    /**
     * Yes or no to the card. A typed yes ($tap false) saves the models and prices; the stock waits for the tap.
     * @return array{saved: list<string>, stock: string, booking: bool, answer: string}
     */
    public static function answer(User $u, int $id, bool $yes, bool $tap): array
    {
        return DB::transaction(function () use ($u, $id, $yes, $tap) {
            $q = DB::table('ra_agent_pro_actions')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->where('kind', 'prices');
            $a = (clone $q)->lockForUpdate()->first();
            abort_unless($a, 404);
            abort_unless($a->status === 'waiting' && now()->lessThan($a->expires_at), 409, $a->status === 'done' ? 'This is saved already.' : 'This card has expired. Ask me again.');
            $d = json_decode(Crypt::decryptString($a->details), true);
            $shop = (int) $u->ra_shop_id;
            $stock = array_filter($d['items'], fn ($i) => $i['stock'] !== null);
            if (!$yes) {
                $q->update(['status' => 'declined', 'done_at' => now(), 'updated_at' => now()]);
                return ['saved' => [], 'stock' => '', 'booking' => false, 'answer' => $d['saved'] ? 'OK. The prices are saved and the stock was left as it is.' : 'OK. Nothing was saved.'];
            }
            // The person may have changed job since the card was made.
            abort_unless(self::manages($u) || (!$d['boss'] && $d['booking'] && self::books($u)), 403, 'Only the shop owner or a manager can save this.');
            $said = []; $added = [];
            if (!$d['saved']) {
                foreach ($d['items'] as $k => $i) {
                    if ($d['boss'] && $i['new']) {
                        $d['items'][$k]['id'] = $i['id'] = $added[$i['brand'].'|'.$i['model']] ??= self::addModel($shop, (int) $u->id, $i);
                    }
                    if ($i['pence']) $d['boss'] ? self::savePrice($shop, (int) $u->id, $i) : self::counterPrice($u, $i);
                    if ($i['pence']) $said[] = "{$i['model']} {$i['repair']} ".RaPricePage::pounds($i['pence']);
                }
                $d['saved'] = true;
            }
            $counted = $tap && $stock;
            if ($counted) {
                abort_unless($d['branch'] && RaActiveBranch::allowed($u)->contains('id', $d['branch']['id']), 403, 'That branch is not one of yours any more.');
                foreach ($d['items'] as $i) if ($i['stock'] !== null) self::saveStock($shop, (int) $u->id, $d['branch']['id'], $i);
            }
            $done = !$stock || $counted;
            $q->update(['details' => Crypt::encryptString(json_encode($d, JSON_THROW_ON_ERROR)), 'updated_at' => now()] + ($done ? ['status' => 'done', 'done_at' => now()] : []));
            DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $shop, 'action' => 'agent.prices_saved', 'details' => json_encode(['card' => $id, 'prices' => count($said), 'models' => count($added), 'stock' => $counted ? count($stock) : 0, 'by' => $tap ? 'tap' : 'typed yes']), 'created_at' => now(), 'updated_at' => now()]);
            RaAgentShares::count($shop, (int) $u->id, 'tasks', 1);
            $say = $said ? 'Saved: '.implode(', ', $said).'.' : '';
            if ($added) $say .= ' Added to your devices: '.implode(', ', array_map(fn ($k) => explode('|', $k, 2)[1], array_keys($added))).'.';
            if ($counted) $say .= ' Stock in '.$d['branch']['name'].': '.implode(', ', array_map(fn ($i) => trim("{$i['model']} {$i['repair']}")." {$i['stock']}", $stock)).'.';
            return ['saved' => $said, 'stock' => $stock && !$counted ? 'The stock is not saved yet. It waits for their tap on Yes on the card.' : '', 'booking' => (bool) $d['booking'], 'answer' => trim($say)];
        }, 3);
    }

    public static function addModel(int $shop, int $user, array $i): int
    {
        $kinds = fn () => DB::table('ra_device_types')->where('ra_shop_id', $shop)->orderBy('id')->get(['id', 'name'])->filter(fn ($t) => Sheet::type($t->name, '') === $i['kind'] && ($i['kind'] !== 'phone' || preg_match('/phone|mobile/i', $t->name)));
        $same = fn ($n) => self::maker($n) === self::maker($i['brand']);
        // The brand the shop has already, under a type of this kind; else the brand or the type is added too.
        $types = $kinds();
        $brand = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->whereIn('device_type_id', $types->pluck('id'))->orderBy('id')->get(['id', 'name'])->first(fn ($b) => $same($b->name));
        $type = $types->first()->id ?? RaPriceModels::add($shop, $user, 'types', self::TYPES[$i['kind']] ?? 'Mobile Phones');
        $id = RaPriceModels::addModel($shop, $user, $brand->id ?? RaPriceModels::add($shop, $user, 'brands', $i['brand'], (int) $type), $i['model'], $i['year']);
        DB::table('ra_repair_services')->where('ra_shop_id', $shop)->whereNull('device_id')->where('device_brand', $i['brand'])->where('device_model', $i['model'])->update(['device_id' => $id, 'updated_at' => now()]);
        return $id;
    }

    /** iPhones are Apple's, whichever of the two a shop calls the brand. */
    private static function maker(string $brand): string
    {
        $b = mb_strtolower(trim($brand));
        return $b === 'iphone' ? 'apple' : $b;
    }

    public static function savePrice(int $shop, int $user, array $i): void
    {
        $page = RaPriceGrades::on($shop);
        if (!$page) { RaDevicePriceGridController::saveRepair(app(RaRetailRateSheet::class), $shop, $user, $i['id'], $i['repair'], $i['pence']); return; }
        // The Prices page puts a price live on the website too, unless it is hidden there; the same here.
        $old = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('device_id', $i['id'])->where('repair_key', Identity::key($i['repair']))->first(['id', 'publish_website']);
        $row = ['model_id' => (string) $i['id'], 'service' => $i['repair'], 'price' => number_format($i['pence'] / 100, 2, '.', ''), 'active' => '1', 'publish_website' => !$old || $old->publish_website ? '1' : '0'];
        $sheet = app(RaRetailRateSheet::class);
        $sheet->write('repair', $shop, $row, $sheet->preview('repair', $shop, $row)['fingerprint']);
        if (Schema::hasColumn('ra_repair_services', 'ask_quote')) DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('device_id', $i['id'])->where('repair_key', Identity::key($i['repair']))->update(['ask_quote' => false]);
        // An older change to the same price that still waits on the page would undo this one later.
        DB::table('ra_price_changes')->where('ra_shop_id', $shop)->where('tab', 'repairs')->where('cell_key', RaPricePage::cellKey(['d' => $i['id'], 'r' => $i['repair']]))->delete();
        RaPriceGrades::audit($shop, $user, 'price_grid.repair', ['device_id' => $i['id'], 'repair' => $i['repair'], 'price_pence' => $i['pence']]);
    }

    /** The counter's own "add a price" for a repair that isn't in the list, with its own checks. */
    private static function counterPrice(User $u, array $i): void
    {
        $r = Request::create('/pos/repairs/services', 'POST', ['device_brand' => $i['brand'], 'device_model' => $i['model'], 'repair_name' => $i['repair'], 'price' => number_format($i['pence'] / 100, 2, '.', '')]);
        $r->setUserResolver(fn () => $u);
        app(RaFastRepairController::class)->createService($r);
    }

    private static function saveStock(int $shop, int $user, int $branch, array $i): void
    {
        $id = $i['part'] && DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $i['part'])->exists() ? (int) $i['part'] : (self::part($shop, $i, $i['repair'])->id ?? self::addPart($shop, $user, $i));
        $now = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $id)->value('quantity');
        if ($now !== (int) $i['had']) throw ValidationException::withMessages(['stock' => "The stock of {$i['model']} {$i['repair']} has changed since this card was made. Ask me again."]);
        if ($i['stock'] === $now) return;
        RaStockCount::adjust($shop, $branch, $user, ['product_id' => $id, 'change' => $i['stock'] - $now, 'reason' => $i['part'] ? 'correction' : 'opening_stock', 'expected_quantity' => $now, 'note' => 'Repair Agent chat']);
    }

    /** A part has the repair's price until the shop gives it its own: at £0 the till could sell it for nothing. */
    private static function addPart(int $shop, int $user, array $i): int
    {
        $name = self::partName($i['model'], $i['repair']);
        $base = mb_substr('PRT-'.(strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-')) ?: 'ITEM'), 0, 90);
        for ($sku = $base, $n = 2; DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists();) $sku = $base.'-'.$n++;
        $now = ['created_at' => now(), 'updated_at' => now()];
        $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'sku' => $sku, 'category' => 'Parts', 'barcode' => null, 'price_pence' => $i['pence'] ?? $i['was'], 'cost_pence' => 0,
            'vat_bps' => (int) (DB::table('ra_products')->where('ra_shop_id', $shop)->groupBy('vat_bps')->orderByRaw('COUNT(*) DESC')->value('vat_bps') ?? 2000), 'serialized' => 0, 'is_active' => 1, 'publish_website' => 0] + $now
            + (Schema::hasColumn('ra_products', 'product_line') ? ['product_line' => 'part'] : []));
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'device_id' => $i['id'] ?: null, 'channel' => 'parts', 'brand' => mb_substr($i['brand'], 0, 100)] + $now);
        DB::table('ra_audit_logs')->insert(['actor_id' => $user, 'ra_shop_id' => $shop, 'action' => 'product.created', 'details' => json_encode(['product_id' => $id, 'from' => 'agent']), 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    // ---------------------------------------------------------------- booking

    /** @return array{0: array, 1: ?string} what the chat is told, and Book Repair's address with this filled in */
    public static function book(User $u, string $model, string $repair, bool $walk): array
    {
        if (!RaAgentChat::opens($u, 'ra.fast_repair')) return [['error' => 'Booking repairs is not switched on for this person. They can ask the shop owner.'], null];
        $shop = (int) $u->ra_shop_id;
        if (trim($model) === '') return [[], route('ra.fast_repair', $walk ? ['walk_in' => 1] : [], false)];
        $m = self::find(self::shopModels($shop), $model);
        $may = self::manages($u) || self::books($u);
        if ($m['new']) return [['not_in_the_shop' => $m['model'], 'do_next' => $may ? 'Say it is not in their list yet and offer to add it now: ask which repair and what to charge. Then call price_job with for_booking, and after their yes call book_repair again. Do not open another page.' : 'Say it is not in the list yet and that the owner or a manager can add it.'] + ($m['like'] ? ['like_it_in_the_shop' => $m['like']] : []), null];
        $rows = self::repairs($shop, $m);
        $open = fn (array $with) => route('ra.fast_repair', array_filter($with + ['walk_in' => $walk ? 1 : null]), false);
        if (trim($repair) === '') return [['note' => 'The model is in the search box. Ask which repair.', 'repairs_it_has' => array_column(array_slice($rows, 0, 15), 'repair')], $open(['q' => $m['model']])];
        $same = fn (string $x) => array_values(array_filter($rows, fn ($r) => Identity::key($r['repair']) === Identity::key($x)));
        // "screen and battery" is two repairs on one booking, unless the shop has one with just that name.
        $ids = []; $blank = false;
        foreach ($same($repair) ? [$repair] : array_filter(array_map('trim', preg_split('/\s*(?:,|\+|&|\band\b)\s*/i', $repair)), 'strlen') as $one) {
            $kind = Words::kinds(Words::norm($one), true);
            $fit = $same($one) ?: array_values(array_filter($rows, fn ($r) => $kind ? Words::kinds(Words::norm($r['repair']), true) === $kind : str_contains(Words::norm($r['repair']), Words::norm($one))));
            if (count($fit) > 1) return [['choose' => "It has more than one $one. Ask which one, then call book_repair again with that exact name.", 'repairs' => array_map(fn ($r) => ['repair' => $r['repair'], 'price' => $r['pence'] ? RaPricePage::pounds($r['pence']) : 'No price yet'], $fit)], null];
            if (!$fit) return [['no_price_yet' => "{$m['model']} has no $one in the list yet.", 'do_next' => $may ? 'Ask what to charge, then call price_job with for_booking, and after their yes call book_repair again.' : 'Say the owner or a manager can add it.', 'repairs_it_has' => array_column(array_slice($rows, 0, 15), 'repair')], null];
            $ids[] = $fit[0]['id']; $blank = $blank || !$fit[0]['pence'];
        }
        return [['note' => $blank ? 'It is on the booking, but a repair has no price yet. Ask what to charge.' : ($walk ? 'It is on the booking and walk-in is chosen already: do not press "Walk-in customer". Read it back and ask if you should book it in.' : 'It is on the booking. Ask for the customer\'s name and phone, or walk-in, unless they said so already. Then read it back and book it.')], $open(['add' => implode(',', array_unique($ids))])];
    }
}
