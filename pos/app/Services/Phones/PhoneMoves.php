<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\{DB, Schema};

/**
 * Where a phone is: Stock, QC, with a technician, not processed yet, or held back. Only phones in Stock can be sold: anywhere else the
 * IMEI's status changes and the branch count goes down by one, so the till, website and stock pages all agree without knowing about places.
 */
final class PhoneMoves
{
    /** status => name */
    public const PLACES = ['in_stock' => 'Stock', 'qc' => 'QC', 'technician' => 'Technician', 'unprocessed' => 'Unprocessed', 'held' => 'On hold'];

    /** A shop's own place is one of these with its own name: phones there can be sold, or can't. */
    public const SPOTS = ['in_stock', 'held'];

    public const RESULTS = ['Passed', 'Failed', 'Repaired', 'Not repaired'];

    /** @return list<string> every status that means the shop still has the phone */
    public static function owned(): array
    {
        return array_keys(self::PLACES);
    }

    public static function name(?string $status): string
    {
        return self::PLACES[$status] ?? ucfirst(str_replace('_', ' ', (string) $status));
    }

    /** One phone in or out of the branch count, with its line in the stock history. */
    public static function count(object $u, int $product, int $change, int $user, string $reason, ?int $sale = null): void
    {
        $at = ['ra_shop_id' => $u->ra_shop_id, 'ra_branch_id' => $u->ra_branch_id, 'ra_product_id' => $product];
        DB::table('ra_stocks')->insertOrIgnore($at + ['quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $ok = DB::table('ra_stocks')->where($at)->when($change < 0, fn ($q) => $q->where('quantity', '>=', -$change))->update(['quantity' => DB::raw('quantity + '.$change), 'updated_at' => now()]);
        if (!$ok) PhoneTrade::no("The stock count for $u->serial is wrong. Do a stock count for that product first. Nothing was changed.");
        DB::table('ra_stock_movements')->insert($at + ['user_id' => $user, 'ra_sale_id' => $sale, 'quantity_change' => $change, 'reason' => $reason, 'serial' => $u->serial, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Phones an online order is waiting for can't be moved off sale. */
    public static function free(int $shop, iterable $units): void
    {
        if (!Schema::hasTable('ra_stripe_stock_reservations')) return;
        $s = collect($units)->where('status', 'in_stock')->pluck('serial')->all();
        if ($s && $r = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('status', 'reserved')->whereIn('serial', $s)->value('serial')) PhoneTrade::no("$r is reserved for an online order. Nothing was changed.");
    }

    /** Puts one locked phone in a place. Returns false when it was already there. */
    public static function put(object $u, string $to, int $user, ?int $technician = null, ?string $note = null, ?string $who = null, ?string $spot = null): bool
    {
        $d = PhoneStock::detail((int) $u->ra_shop_id, (int) $u->id);
        $own = property_exists($d, 'spot');
        $at = $own && in_array($u->status, self::SPOTS, true) ? $d->spot : null;
        if ($u->status === $to && $at === $spot && ($to !== 'technician' || (int) $d->technician_id === (int) $technician)) return false;
        if ($u->status === $to); // from one place to another that counts the same
        elseif ($u->status === 'in_stock') self::count($u, (int) $u->ra_product_id, -1, $user, 'moved_to_'.$to);
        elseif ($to === 'in_stock') self::count($u, (int) $u->ra_product_id, 1, $user, 'moved_to_stock');
        DB::table('ra_serial_units')->where('id', $u->id)->update(['status' => $to, 'updated_at' => now()]);
        DB::table('ra_unit_details')->where('ra_serial_unit_id', $u->id)->update(['placed_at' => now(), 'technician_id' => $to === 'technician' ? $technician : null, 'hold_note' => $to === 'held' ? $note : null, 'updated_at' => now()] + ($own ? ['spot' => $spot] : []));
        PhoneTrade::event((int) $u->ra_shop_id, (int) $u->id, $user, 'move', $at ?? self::name($u->status), $spot ?? self::name($to), implode('. ', array_filter([$who, $note])) ?: null);
        $u->status = $to;
        return true;
    }

    /** The words that make up this phone's product, for giving it another grade or colour. */
    private static function words(int $shop, object $u): array
    {
        $k = DB::table('ra_phone_products')->where('ra_product_id', $u->ra_product_id)->first();
        if (!$k && $d = DB::table('ra_catalog_product_details as d')->join('ra_catalog_devices as v', 'v.id', '=', 'd.device_id')->where('d.product_id', $u->ra_product_id)->first(['v.brand as make', 'v.model', 'd.storage_gb', 'd.condition as grade', 'd.colour']))
            $k = (object) ['type' => 'Phone', 'make' => (string) $d->make, 'model' => $d->model, 'capacity' => $d->storage_gb ? ($d->storage_gb % 1024 ? $d->storage_gb.'GB' : ($d->storage_gb / 1024).'TB') : '', 'grade' => $d->grade, 'colour' => $d->colour];
        if (!$k) PhoneTrade::no("$u->serial has no make and model, so its grade or colour can't be changed here. Edit its product instead.", 'grade');
        return array_map('strval', array_intersect_key((array) $k, array_flip(['type', 'make', 'model', 'capacity', 'grade', 'colour', 'specs'])));
    }

    /**
     * Scans many phones to a place, and in the same scan changes grade or colour, adds a cost or extra info, and notes a test result. All or none.
     * $d: to, technician_id, grade, colour, pence, what, info, note, result, notes (IMEI => its own note)
     * @return array{0: int, 1: int} phones moved, phones changed in another way
     */
    public static function move(int $shop, array $branches, int $user, array $serials, array $d): array
    {
        $to = ($d['to'] ?? '') ?: null;
        $own = $to ? PhoneNames::place($shop, $to) : null;
        if ($own) $to = $own->sells ? 'in_stock' : 'held';
        elseif ($to && !isset(self::PLACES[$to])) PhoneTrade::no('Choose a place from the list.', 'to');
        $spot = $own?->name;
        $grade = PhoneTrade::clean($d['grade'] ?? '', 80); $colour = PhoneTrade::clean($d['colour'] ?? '', 80);
        $pence = $d['pence'] ?? null; $what = PhoneTrade::clean($d['what'] ?? '', 120); $info = PhoneTrade::clean($d['info'] ?? '', 300);
        $all = [($d['result'] ?? '') ?: null, PhoneTrade::clean($d['note'] ?? '', 250) ?: null];
        $each = []; foreach ((array) ($d['notes'] ?? []) as $s => $w) if (($w = PhoneTrade::clean($w ?? '', 200)) !== '') $each[strtoupper((string) $s)] = $w;
        if (!$to && $grade === '' && $colour === '' && !$pence && $info === '') PhoneTrade::no('Choose where they go, or something to change.', 'to');
        if ($pence && $what === '') PhoneTrade::no('Say what the cost was for, such as Screen.', 'what');
        $tech = null;
        if ($to === 'technician' && !empty($d['technician_id'])) $tech = DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->where('id', $d['technician_id'])->first(['id', 'name']) ?? PhoneTrade::no('Choose someone who works here.', 'technician_id');
        return DB::transaction(function () use ($shop, $branches, $user, $serials, $to, $grade, $colour, $pence, $what, $info, $all, $each, $tech, $spot) {
            $units = PhoneStock::units($shop, $branches, $serials);
            self::free($shop, $to === 'in_stock' && $grade === '' && $colour === '' ? [] : $units);
            $moved = $other = 0; $product = [];
            foreach ($units as $u) {
                $did = false; $note = implode('. ', array_filter([...$all, $each[strtoupper($u->serial)] ?? null])) ?: null;
                if ($grade !== '' || $colour !== '') {
                    $x = self::words($shop, $u);
                    $new = array_replace($x, array_filter(['grade' => $grade, 'colour' => $colour], 'strlen'));
                    $id = $product[PhoneStock::key($new)] ??= PhoneStock::product($shop, $new + ['sale' => (int) (DB::table('ra_unit_details')->where('ra_serial_unit_id', $u->id)->value('sale_pence') ?? DB::table('ra_products')->where('id', $u->ra_product_id)->value('price_pence'))]);
                    if ($id !== (int) $u->ra_product_id) {
                        if ($u->status === 'in_stock') { self::count($u, (int) $u->ra_product_id, -1, $user, 'grade_change'); self::count($u, $id, 1, $user, 'grade_change'); }
                        DB::table('ra_serial_units')->where('id', $u->id)->update(['ra_product_id' => $id, 'updated_at' => now()]);
                        // The same phone keeps its margin VAT record.
                        DB::table('ra_margin_evidence')->where('ra_shop_id', $shop)->where('serial', $u->serial)->where('ra_product_id', $u->ra_product_id)->whereNull('ra_sale_line_id')->update(['ra_product_id' => $id, 'updated_at' => now()]);
                        PhoneTrade::event($shop, (int) $u->id, $user, 'grade', trim($x['grade'].' '.$x['colour']) ?: 'None', trim($new['grade'].' '.$new['colour']), $to ? null : $note);
                        $u->ra_product_id = $id; $did = true;
                    }
                }
                if ($pence) { PhoneStock::cost($shop, (int) $u->id, $user, $pence, $what); $did = true; }
                if ($info !== '') { PhoneStock::set($shop, (int) $u->id, $user, 'info', $info); $did = true; }
                if ($to && self::put($u, $to, $user, $tech ? (int) $tech->id : null, $note, $tech ? 'With '.$tech->name : null, $spot)) $moved++;
                elseif ($did) $other++;
            }
            PhoneTrade::audit($shop, $user, 'phones.moved', ['phones' => $units->count(), 'to' => $spot ?? $to, 'moved' => $moved, 'grade' => $grade ?: null, 'colour' => $colour ?: null, 'cost_pence' => $pence]);
            return [$moved, $other];
        }, 3);
    }

    /** How many went to each technician, how many came back, and what was said about those. @return list<array> */
    public static function technicians(int $shop, array $branches, array $d): array
    {
        $rows = self::log($shop, $branches, ['to' => ''] + $d)->where(fn ($q) => $q->where('e.now', self::PLACES['technician'])->orWhere('e.was', self::PLACES['technician']))->orderBy('e.id')->limit(PhoneList::MAX)->get(['e.id', 'e.ra_serial_unit_id as unit', 'e.was', 'e.now', 'e.note']);
        // Who had it is written when it goes to them, so a phone that came back looks at the time before.
        $gave = [];
        foreach ($rows->pluck('unit')->unique()->chunk(500) as $some) foreach (DB::table('ra_unit_events')->where('ra_shop_id', $shop)->where('kind', 'move')->where('now', self::PLACES['technician'])->whereIn('ra_serial_unit_id', $some)->orderByDesc('id')->get(['id', 'ra_serial_unit_id', 'note']) as $e) $gave[$e->ra_serial_unit_id][] = $e;
        // Names can hold a full stop ("J. Smith"), so the shop's own staff are tried first, longest name first.
        $staff = DB::table('users')->where('ra_shop_id', $shop)->pluck('name')->sortByDesc(fn ($n) => mb_strlen($n))->all();
        $who = function (?string $note) use ($staff) {
            if (!preg_match('/^With (.+?)(?:\. |$)/u', (string) $note, $m)) return 'Nobody chosen';
            foreach ($staff as $n) if (preg_match('/^With '.preg_quote($n, '/').'(\. |$)/u', $note)) return $n;
            return $m[1];
        };
        $out = [];
        $add = function (string $n, string $k) use (&$out) { $out[$n] ??= ['name' => $n, 'given' => 0, 'back' => 0] + array_fill_keys(self::RESULTS, 0); $out[$n][$k]++; };
        foreach ($rows as $e) {
            if ($e->now === self::PLACES['technician']) $add($who($e->note), 'given');
            if ($e->was !== self::PLACES['technician']) continue;
            $n = $who(collect($gave[$e->unit] ?? [])->first(fn ($g) => $g->id < $e->id)?->note);
            $add($n, 'back');
            foreach (self::RESULTS as $r) if (preg_match('/(^|\. )'.$r.'(\.|$)/', (string) $e->note)) { $add($n, $r); break; }
        }
        return array_values(collect($out)->sortByDesc('given')->all());
    }

    public static function log(int $shop, array $branches, array $d)
    {
        $to = (string) ($d['to'] ?? '');
        $name = self::PLACES[$to] ?? PhoneNames::place($shop, $to)?->name;
        return DB::table('ra_unit_events as e')->join('ra_serial_units as u', 'u.id', '=', 'e.ra_serial_unit_id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('users as w', fn ($j) => $j->on('w.id', '=', 'e.user_id')->where('w.ra_shop_id', $shop))
            ->where('e.ra_shop_id', $shop)->where('e.kind', 'move')->whereIn('u.ra_branch_id', $branches)
            ->when($d['from'] ?? null, fn ($q, $v) => $q->where('e.created_at', '>=', self::day($v)))->when($d['until'] ?? null, fn ($q, $v) => $q->where('e.created_at', '<', self::day($v, 1)))
            ->when($name, fn ($q) => $q->where('e.now', $name))
            ->when(PhoneTrade::clean($d['q'] ?? '', 80), fn ($q, $v) => $q->where(fn ($x) => $x->where('u.serial', 'like', "%$v%")->orWhere('p.name', 'like', "%$v%")->orWhere('e.note', 'like', "%$v%")->orWhere('w.name', 'like', "%$v%")));
    }

    /** Midnight in the UK as the time the database holds. */
    public static function day(string $d, int $plus = 0): string
    {
        return \Carbon\CarbonImmutable::parse($d, 'Europe/London')->startOfDay()->addDays($plus)->utc()->format('Y-m-d H:i:s');
    }
}
