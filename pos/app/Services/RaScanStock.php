<?php

namespace App\Services;

use App\Services\AgentPro\EvaVoice;
use App\Services\Connections\RaDeviceChecks;
use App\Services\DevicePrices\RaDevicePriceSheet as Devices;
use App\Services\Phones\{GridPhones, PhoneMoves, PhoneStock, PhoneTill, PhoneTrade};
use App\Services\Reports\RaSaleCosts;
use App\Support\RaReturnsNavigation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Stock In and Stock Out by scanning a phone's IMEI (owner, 1 Jan 2027). What the shop knows about one IMEI, the best guess at its model
 * from the shop's own earlier phones, and saving. The stock itself always goes through RaStockCount, so counts, till and history agree.
 * Switch: RA_SCAN_STOCK_SHOPS. No paid look-up is ever used.
 */
final class RaScanStock
{
    /** Where a phone came from => what staff read. "customer" goes on to Buy a device, so the seller is recorded there. */
    public const FROM = ['purchase' => 'New stock from a supplier', 'opening_stock' => 'Stock I already had', 'customer' => 'Bought from a customer'];
    public const OUT = ['faulty' => 'Faulty', 'lost' => 'Lost'];
    /** Left the shop without being sold, so it can come back in with a scan. */
    private const GONE = ['removed', 'returned_to_supplier'];
    private const PLACES = ['pending_verification' => 'waiting for its buy-in check', 'in_transit' => 'on its way to another branch', 'refurbishing' => 'being refurbished', 'testing' => 'being tested',
        'scrapped' => 'written off', 'qc' => 'in quality check', 'technician' => 'with a technician', 'unprocessed' => 'not processed yet', 'held' => 'on hold'];
    private const MAX = 100;

    public static function on(int $shop): bool
    {
        $shops = (string) config('ra_scan_stock.shops');
        if ($shop < 1 || !EvaVoice::named($shops, $shop) || !Schema::hasTable('ra_unit_second_imeis') || !Schema::hasTable('ra_unit_events')) return false;
        return trim($shops) !== 'all' || !PhoneTrade::shop($shop); // "all" leaves phone traders on their own Stock in page
    }

    /** Fifteen digits with a correct check digit, or null. */
    public static function imei(?string $raw): ?string
    {
        $imei = RaDeviceChecks::normalise(mb_substr((string) $raw, 0, 60));
        return $imei && !preg_match('/^(\d)\1+$/D', $imei) ? $imei : null;
    }

    /** The shop's own day and time, not the server's. */
    public static function when(string $at, string $format = 'j F Y'): string
    {
        return \Carbon\CarbonImmutable::parse($at, 'UTC')->setTimezone('Europe/London')->format($format);
    }

    private static function no(string $why, string $field = 'imei'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    // ---------------------------------------------------------------- one IMEI

    /** The shop's record of this phone, found by either of its IMEIs. */
    public static function unit(int $shop, string $imei, bool $lock = false): ?object
    {
        $id = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $imei)->value('id')
            ?? DB::table('ra_unit_second_imeis')->where('ra_shop_id', $shop)->where('imei', $imei)->value('ra_serial_unit_id')
            ?? DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereRaw("REPLACE(REPLACE(serial, ' ', ''), '-', '') = ?", [$imei])->value('id'); // typed with spaces or dashes long ago
        if (!$id) return null;
        if ($lock) DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first(['id']);
        return DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('ra_branches as b', 'b.id', '=', 'u.ra_branch_id')
            ->leftJoin('ra_unit_second_imeis as s', fn ($join) => $join->on('s.ra_serial_unit_id', '=', 'u.id')->on('s.ra_shop_id', '=', 'u.ra_shop_id'))
            ->where('u.ra_shop_id', $shop)->where('u.id', $id)
            ->first(['u.id', 'u.serial', 'u.status', 'u.ra_branch_id', 'u.ra_product_id', 'u.ra_sale_id', 'p.name', 'p.price_pence', 'p.is_active', 'b.name as branch', 's.imei as second']);
    }

    /** The IMEI the till knows this phone by, whichever of its two was scanned. */
    public static function serial(int $shop, string $code): string
    {
        return self::on($shop) && ($imei = self::imei($code)) ? (self::unit($shop, $imei)->serial ?? $code) : $code;
    }

    /** Another phone already has this number. Used wherever a phone is added while the switch is on. */
    public static function taken(int $shop, string $serial): bool
    {
        return self::on($shop) && ($imei = self::imei($serial)) !== null && DB::table('ra_unit_second_imeis')->where('ra_shop_id', $shop)->where('imei', $imei)->exists();
    }

    /**
     * What to tell the person holding this phone.
     * @return array{k: string, say: string, unit: ?object, sold?: ?object, receipt?: ?string, price?: int}
     *   k: new (never seen), stock (in stock, can be sold), reserved, busy (has it, can't sell it), sold, gone (left without a sale)
     */
    public static function look(int $shop, string $imei): array
    {
        $u = self::unit($shop, $imei);
        if (!$u) return ['k' => 'new', 'say' => 'Not in your stock.', 'unit' => null];
        $at = $u->branch ?? 'a closed branch';
        $price = PhoneTill::prices($shop, GridPhones::on($shop) ? [$u->serial] : [])[mb_strtoupper(trim($u->serial))]['p'] ?? (int) $u->price_pence;
        $out = ['unit' => $u, 'price' => $price];
        if ($u->status === 'sold') {
            $sale = $u->ra_sale_id ? DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $u->ra_sale_id)->first(['id', 'ra_branch_id', 'created_at']) : null;
            $day = $sale ? self::when($sale->created_at) : null;
            return $out + ['k' => 'sold', 'say' => "$u->name was sold".($day ? " on $day at $at." : '.'), 'sold' => $sale, 'receipt' => $sale ? RaReturnsNavigation::receipt((int) $sale->id) : null];
        }
        if (in_array($u->status, self::GONE, true)) {
            $why = DB::table('ra_unit_events as e')->leftJoin('users as w', 'w.id', '=', 'e.user_id')->where('e.ra_shop_id', $shop)->where('e.ra_serial_unit_id', $u->id)->where('e.kind', 'taken_out')->orderByDesc('e.id')->first(['e.now', 'e.note', 'e.created_at', 'w.name']);
            return $out + ['k' => 'gone', 'say' => $u->status === 'returned_to_supplier' ? "$u->name went back to the supplier."
                : "$u->name was taken out of stock".($why ? ' on '.self::when($why->created_at).($why->name ? " by $why->name" : '').'. '.(self::OUT[$why->now] ?? 'Reason').": $why->note" : '.')];
        }
        if ($u->status !== 'in_stock') return $out + ['k' => 'busy', 'say' => "$u->name is at $at, ".(self::PLACES[$u->status] ?? mb_strtolower(PhoneMoves::name($u->status))).'.'];
        if (DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_product_id', $u->ra_product_id)->where('serial', $u->serial)->where('status', 'reserved')->exists())
            return $out + ['k' => 'reserved', 'say' => "$u->name is at $at, held for an online order."];
        $count = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $u->ra_branch_id)->where('ra_product_id', $u->ra_product_id)->value('quantity');
        $asked = \App\Support\RaStockRequestHolds::held($shop, (int) $u->ra_branch_id, (int) $u->ra_product_id);
        if ($count > 0 && $count <= RaStockCount::holds($shop, (int) $u->ra_branch_id, (int) $u->ra_product_id))
            return $out + ['k' => 'reserved', 'say' => "$u->name is at $at, held for ".($asked >= $count ? 'another branch that asked for it.' : 'an online order.')];
        return $out + ['k' => 'stock', 'say' => "$u->name is in stock at $at."];
    }

    /** The same, with whether it can go into a sale at this branch. $boss = may add stock. */
    public static function sell(int $shop, string $imei, ?int $branch, bool $boss): array
    {
        $l = self::look($shop, $imei) + ['can' => false];
        $u = $l['unit'];
        if ($l['k'] === 'new') $l['say'] = $boss ? 'Not in your stock.' : 'Not in your stock. Ask a manager to add it.';
        elseif (in_array($l['k'], ['stock', 'reserved'], true) && (int) $u->ra_branch_id !== (int) $branch) $l = ['k' => $l['k'] === 'stock' ? 'away' : 'reserved', 'say' => rtrim($l['say'], '.').". It can't be sold here until it is moved to this branch."] + $l;
        elseif ($l['k'] === 'reserved') $l['say'] .= " It can't be sold until it is released.";
        elseif ($l['k'] === 'stock' && !$u->is_active) $l = ['k' => 'busy', 'say' => "$u->name is switched off in your products, so it can't be sold."] + $l;
        elseif ($l['k'] === 'stock') $l['can'] = true;
        elseif ($l['k'] === 'sold') $l['say'] .= " It can't be sold twice.";
        return $l;
    }

    // ---------------------------------------------------------------- which phone is it?

    /** @return list<array{id: int, name: string, make: string, model: string, storage: string, condition: string, colour: string, price: int, website: bool}> in the order of $ids */
    private static function describe(int $shop, array $ids): array
    {
        if (!$ids) return [];
        $rows = DB::table('ra_products as p')->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->leftJoin('ra_catalog_devices as c', 'c.id', '=', 'd.device_id')->leftJoin('ra_phone_products as k', 'k.ra_product_id', '=', 'p.id')
            ->where('p.ra_shop_id', $shop)->where('p.serialized', 1)->where('p.is_active', 1)->whereIn('p.id', $ids)
            ->get(['p.id', 'p.name', 'p.price_pence', 'p.publish_website', 'd.brand', 'd.condition', 'd.colour', 'd.storage_gb', 'c.brand as cbrand', 'c.model as cmodel', 'k.make', 'k.model', 'k.capacity', 'k.grade', 'k.colour as kcolour'])->keyBy('id');
        $out = [];
        foreach ($ids as $id) if ($p = $rows[$id] ?? null) $out[] = ['id' => (int) $p->id, 'name' => $p->name, 'make' => (string) ($p->make ?? $p->cbrand ?? $p->brand), 'model' => (string) ($p->model ?? $p->cmodel),
            'storage' => (string) ($p->capacity ?? ($p->storage_gb ? self::size((int) $p->storage_gb) : '')), 'condition' => (string) ($p->grade ?? $p->condition), 'colour' => (string) ($p->kcolour ?? $p->colour),
            'price' => (int) $p->price_pence, 'website' => (bool) $p->publish_website];
        return $out;
    }

    private static function size(int $gb): string
    {
        return $gb >= 1024 && $gb % 1024 === 0 ? ($gb / 1024).'TB' : $gb.'GB';
    }

    /**
     * The first 8 digits are the same for every phone of one model, so the shop's own earlier phones say what this is likely to be.
     * @return array{make: string, model: string, had: list<array>} had = the shop's own products with that start, the last one added first when it fits
     */
    public static function guess(int $shop, string $imei, ?int $last = null): array
    {
        $start = substr($imei, 0, 8).'%';
        $n = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', 'like', $start)->groupBy('ra_product_id')->selectRaw('ra_product_id as id, COUNT(*) as n')->pluck('n', 'id')->all();
        foreach (DB::table('ra_unit_second_imeis as s')->join('ra_serial_units as u', 'u.id', '=', 's.ra_serial_unit_id')->where('s.ra_shop_id', $shop)->where('u.ra_shop_id', $shop)->where('s.imei', 'like', $start)->groupBy('u.ra_product_id')->selectRaw('u.ra_product_id as id, COUNT(*) as n')->pluck('n', 'id') as $id => $c) $n[$id] = ($n[$id] ?? 0) + $c;
        arsort($n);
        $ids = array_keys($n);
        if ($last && isset($n[$last])) $ids = array_values(array_unique([$last, ...$ids]));
        $had = self::describe($shop, array_slice($ids, 0, 6));
        $best = collect($had)->first(fn ($p) => $p['make'] !== '' && $p['model'] !== '');
        return ['make' => $best['make'] ?? '', 'model' => $best['model'] ?? '', 'had' => $had];
    }

    /** One product to fill the form with, or null when it isn't a phone this shop tracks by IMEI. */
    public static function product(int $shop, int $id): ?array
    {
        return self::describe($shop, [$id])[0] ?? null;
    }

    /** @return array{models: list<array{make: string, model: string}>, products: list<array>} */
    public static function find(int $shop, string $q): array
    {
        $words = array_slice(preg_split('/\s+/u', PhoneTrade::clean($q, 80), -1, PREG_SPLIT_NO_EMPTY), 0, 6);
        if (!$words) return ['models' => [], 'products' => []];
        $like = fn ($w) => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $w).'%';
        $two = fn (string $table, string $make) => DB::table($table)->where('ra_shop_id', $shop)->where(function ($s) use ($words, $like, $make) {
            foreach ($words as $w) $s->where(fn ($x) => $x->whereRaw("$make LIKE ? ESCAPE '!'", [$like($w)])->orWhereRaw("model LIKE ? ESCAPE '!'", [$like($w)]));
        })->distinct()->orderBy('model')->limit(12)->get(["$make as make", 'model']);
        $models = $two('ra_catalog_devices', 'brand')->concat($two('ra_phone_products', 'make'))->unique(fn ($m) => Devices::fold($m->make.' '.$m->model))->take(12)
            ->map(fn ($m) => ['make' => (string) $m->make, 'model' => (string) $m->model])->values()->all();
        $ids = DB::table('ra_products')->where('ra_shop_id', $shop)->where('serialized', 1)->where('is_active', 1)->where(function ($s) use ($words, $like) {
            foreach ($words as $w) $s->whereRaw("name LIKE ? ESCAPE '!'", [$like($w)]);
        })->orderBy('name')->limit(12)->pluck('id')->all();
        return ['models' => $models, 'products' => self::describe($shop, $ids)];
    }

    /** Conditions this shop already uses, then the usual ones. */
    public static function conditions(int $shop): array
    {
        $own = DB::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->where('channel', 'buy')->whereNotNull('condition')->where('condition', '!=', '')->distinct()->orderBy('condition')->limit(20)->pluck('condition')->all();
        return array_values(collect([...$own, 'New', 'Excellent', 'Good', 'Fair', 'Faulty'])->unique(fn ($c) => Devices::fold($c))->all());
    }

    /**
     * Phones the branch has counted without IMEIs that this one may be. Adding it as well would count it twice.
     * @return list<array{id: int, name: string, n: int}>
     */
    public static function counted(int $shop, int $branch, string $make, string $model, string $storage, string $name): array
    {
        $tidy = fn (string $s) => preg_split('/[^a-z0-9+]+/', preg_replace('/(\d+)\s+(gb|tb)\b/', '$1$2', Devices::fold($s)), -1, PREG_SPLIT_NO_EMPTY);
        $want = $tidy($model !== '' ? $model : $name); $size = $tidy($storage);
        if (!$want) return [];
        $rows = DB::table('ra_products as p')->join('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->where('s.ra_shop_id', $shop)->where('s.ra_branch_id', $branch))->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')
            ->where('p.ra_shop_id', $shop)->where('p.serialized', 0)->where('p.is_active', 1)->where('s.quantity', '>', 0)->where('p.name', 'like', '%'.str_replace(['%', '_'], '', $want[0]).'%')->limit(300)
            ->get(['p.id', 'p.name', 'p.serialized', 'p.category', ...(Schema::hasColumn('ra_products', 'product_line') ? ['p.product_line'] : []), 's.quantity', 'd.channel']);
        $out = [];
        foreach ($rows as $p) {
            if (in_array(RaTradeLines::lineOf($p, $p->channel), ['part', 'accessory'], true)) continue;
            $has = $tidy($p->name);
            if (preg_grep('/^(cases?|covers?|screens?|protectors?|glass|battery|batteries|chargers?|cables?|lens|camera|housing|port|flex|adapters?|straps?|skins?|holders?|mounts?|lcd|oled|display|back|repairs?|tray|speaker|stand|wallet)$/', $has)) continue;
            $sizes = preg_grep('/^\d+(gb|tb)$/', $has);
            $fits = $model !== '' ? !array_diff($want, $has) && !array_diff(array_intersect($has, ['pro', 'max', 'plus', 'mini', 'ultra', 'se', 'fe', 'lite', 'air', 'fold', 'flip']), $want) : !array_diff($has, $want) || !array_diff($want, $has);
            if ($fits && (!$size || !$sizes || array_intersect($size, $sizes))) $out[] = ['id' => (int) $p->id, 'name' => $p->name, 'n' => (int) $p->quantity];
        }
        return array_slice($out, 0, 5);
    }

    // ---------------------------------------------------------------- saving

    /** The product these details belong to, made when the shop has none. A new one never shows on the website by itself. */
    public static function resolve(int $shop, ?int $id, array $x): int
    {
        if ($id) return self::product($shop, $id)['id'] ?? self::no('Choose the phone again. That one is switched off or not tracked by IMEI.', 'model');
        $names = [Devices::fold(PhoneStock::name($x)), Devices::fold(PhoneStock::name(['make' => ''] + $x))];
        $same = DB::table('ra_products')->where('ra_shop_id', $shop)->where('serialized', 1)->where('is_active', 1)->whereIn(DB::raw('LOWER(name)'), $names)->whereNotIn('id', DB::table('ra_phone_products')->where('ra_shop_id', $shop)->select('ra_product_id'))->orderBy('id')->value('id');
        try {
            return $same ? (int) $same : PhoneStock::product($shop, $x + ['specs' => '']);
        } catch (ValidationException $e) {
            self::no(collect($e->errors())->flatten()->first(), 'model');
        }
    }

    /** The price typed while adding becomes the price of that phone in the shop, as when it is changed on Products. */
    public static function price(int $shop, int $product, int $pence): void
    {
        if (!GridPhones::on($shop)) DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $product)->where('price_pence', '!=', $pence)->update(['price_pence' => $pence, 'updated_at' => now()]);
    }

    /** The second IMEI of a phone. Says who has it when another phone does. */
    public static function second(int $shop, int $unit, ?string $imei): void
    {
        if (!$imei) return;
        if (!DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('id', $unit)->exists()) self::no('Phone not found in this shop.');
        $has = self::unit($shop, $imei);
        if ($has && (int) $has->id !== $unit) self::no("$imei belongs to another phone: $has->name.");
        if ($has) return;
        DB::table('ra_unit_second_imeis')->updateOrInsert(['ra_serial_unit_id' => $unit, 'ra_shop_id' => $shop], ['imei' => $imei, 'created_at' => now()]);
    }

    /**
     * Adds phones of one kind to one branch, all or none.
     * @param list<array{imei: string, second: ?string}> $phones checked IMEIs
     * @param array{product: ?int, x: array, reason: string, paid: ?int, supplier: ?int, counted: ?int} $d
     * @return array{product: int, name: string, n: int}
     */
    public static function add(int $shop, int $user, int $branch, array $phones, array $d): array
    {
        if (!$phones || count($phones) > self::MAX) self::no('Scan between 1 and '.self::MAX.' phones at a time.');
        try {
            return DB::transaction(function () use ($shop, $user, $branch, $phones, $d) {
                DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']); // two people scanning the same box: one after the other
                $seen = $back = [];
                foreach ($phones as $i => $x) foreach (array_filter([$x['imei'], $x['second'] ?? null]) as $imei) {
                    if (isset($seen[$imei])) self::no("$imei is on this list twice.");
                    $seen[$imei] = true;
                    $l = self::look($shop, $imei);
                    if ($l['k'] === 'new') continue;
                    if ($l['k'] !== 'gone') self::no(($l['k'] === 'sold' ? 'Sold before: ' : 'Already in stock: ')."$imei. {$l['say']} Nothing was added.");
                    if (isset($back[$i]) && $back[$i] !== (int) $l['unit']->id) self::no("$imei belongs to another phone: {$l['unit']->name}.");
                    $back[$i] = (int) $l['unit']->id;
                }
                if (count(array_unique($back)) !== count($back)) self::no('Two of these IMEIs belong to the same phone. Put them together as one phone.');
                if ($back) RaSaleCosts::stamp($shop); // an earlier sale keeps the cost it had
                $product = self::resolve($shop, $d['product'], $d['x']);
                $p = DB::table('ra_products')->where('id', $product)->lockForUpdate()->first(['name', 'price_pence']);
                $own = GridPhones::on($shop); // these shops price each phone by itself
                self::price($shop, $product, (int) $d['x']['sale']);
                if ($d['counted']) {
                    $c = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $d['counted'])->where('serialized', 0)->first(['id', 'name']) ?? self::no('Choose again which count this phone was in.', 'counted');
                    if ((int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $c->id)->value('quantity') < count($phones)) self::no("There are fewer of $c->name counted than you scanned.", 'counted');
                    RaStockCount::adjust($shop, $branch, $user, ['product_id' => $c->id, 'change' => -count($phones), 'reason' => 'correction']);
                }
                foreach ($phones as $i => $x) {
                    if (isset($back[$i])) {
                        self::bring($shop, $branch, $user, $product, $back[$i], $d['reason']);
                        $unit = $back[$i];
                        $serial = DB::table('ra_serial_units')->where('id', $unit)->value('serial');
                        foreach (array_filter([$x['imei'], $x['second'] ?? null], fn ($s) => $s && $s !== $serial) as $s) self::second($shop, $unit, $s);
                    } else {
                        RaStockCount::adjust($shop, $branch, $user, ['product_id' => $product, 'change' => 1, 'serial' => $x['imei'], 'reason' => $d['reason']]);
                        $unit = (int) DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $x['imei'])->value('id');
                        self::second($shop, $unit, $x['second'] ?? null);
                    }
                    $more = array_filter(['purchase_pence' => $d['paid'], 'ra_po_supplier_id' => $d['supplier'], 'sale_pence' => $own ? (int) $d['x']['sale'] : null], fn ($v) => $v !== null);
                    if ($more) DB::table('ra_unit_details')->updateOrInsert(['ra_serial_unit_id' => $unit], $more + ['ra_shop_id' => $shop, 'received_on' => now()->toDateString(), 'updated_at' => now()]);
                }
                return ['product' => $product, 'name' => $p->name, 'n' => count($phones)];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            self::no('Already in stock: someone else just added one of these phones. Nothing was added twice.');
        }
    }

    /** A phone the shop had before comes back into stock on the same record. Call inside a transaction. */
    public static function bring(int $shop, int $branch, int $user, int $product, int $unit, string $reason, string $status = 'in_stock'): void
    {
        $u = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('id', $unit)->lockForUpdate()->first();
        if (!$u || !in_array($u->status, [...self::GONE, 'sold'], true)) self::no('Already in stock: someone else just added this phone.');
        DB::table('ra_serial_units')->where('id', $unit)->update(['ra_branch_id' => $branch, 'ra_product_id' => $product, 'status' => $status, 'ra_sale_id' => null, 'box_number' => null, 'row_number' => null, 'updated_at' => now()]);
        if ($status !== 'in_stock') return; // held for its buy-in check: it is counted when that is passed
        $at = ['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product];
        DB::table('ra_stocks')->insertOrIgnore($at + ['quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->where($at)->increment('quantity', 1, ['updated_at' => now()]);
        DB::table('ra_stock_movements')->insert($at + ['user_id' => $user, 'quantity_change' => 1, 'reason' => $reason, 'serial' => $u->serial, 'created_at' => now(), 'updated_at' => now()]);
        PhoneTrade::audit($shop, $user, 'stock.phone_back', ['unit_id' => $unit, 'product_id' => $product, 'branch_id' => $branch, 'was' => $u->status]);
    }

    /** Bought from a customer after the shop had it before: same record, but the money of last time belongs to the old sale. */
    public static function buyBack(int $shop, int $branch, int $user, int $product, string $imei, string $status): ?int
    {
        $l = self::look($shop, $imei);
        if (!in_array($l['k'], ['sold', 'gone'], true)) return null;
        $unit = (int) $l['unit']->id;
        RaSaleCosts::stamp($shop);
        self::bring($shop, $branch, $user, $product, $unit, 'purchase', $status);
        DB::table('ra_unit_details')->where('ra_serial_unit_id', $unit)->update(['purchase_pence' => null, 'sale_pence' => null, 'ra_po_supplier_id' => null, 'received_on' => now()->toDateString(), 'updated_at' => now()]);
        DB::table('ra_unit_costs')->where('ra_serial_unit_id', $unit)->update(['past' => true]);
        return $unit;
    }

    /** A faulty or lost phone leaves stock without a sale. Who, when and why stay on the phone's record. */
    public static function takeOut(int $shop, int $user, array $branches, string $imei, string $kind, string $why): object
    {
        return DB::transaction(function () use ($shop, $user, $branches, $imei, $kind, $why) {
            $u = self::unit($shop, $imei, true);
            if (!$u || $u->status !== 'in_stock') self::no('This phone is not in stock any more. Scan it again.');
            if (!in_array((int) $u->ra_branch_id, $branches, true)) self::no("This phone is at $u->branch, which is not one of your branches.");
            try {
                RaStockCount::adjust($shop, (int) $u->ra_branch_id, $user, ['product_id' => $u->ra_product_id, 'change' => -1, 'serial' => $u->serial, 'reason' => 'damage']);
            } catch (ValidationException $e) {
                self::no(collect($e->errors())->flatten()->first());
            }
            PhoneTrade::event($shop, (int) $u->id, $user, 'taken_out', 'in_stock', $kind, $why);
            PhoneTrade::audit($shop, $user, 'stock.phone_taken_out', ['unit_id' => $u->id, 'branch_id' => $u->ra_branch_id, 'kind' => $kind, 'why' => $why]);
            return $u;
        }, 3);
    }

    /** The latest phones taken out without a sale at these branches. */
    public static function takenOut(int $shop, array $branches): \Illuminate\Support\Collection
    {
        return DB::table('ra_unit_events as e')->join('ra_serial_units as u', 'u.id', '=', 'e.ra_serial_unit_id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('users as w', 'w.id', '=', 'e.user_id')->leftJoin('ra_branches as b', 'b.id', '=', 'u.ra_branch_id')
            ->where('e.ra_shop_id', $shop)->where('e.kind', 'taken_out')->whereIn('u.ra_branch_id', $branches)->orderByDesc('e.id')->limit(10)->get(['p.name', 'u.serial', 'e.now', 'e.note', 'e.created_at', 'w.name as who', 'b.name as branch']);
    }
}
