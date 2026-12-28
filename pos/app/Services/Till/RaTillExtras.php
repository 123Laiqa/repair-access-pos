<?php

namespace App\Services\Till;

use App\Support\RaShopFeatures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Till lines with no stock (switch till-extras). In the basket a line is its own row here, sent as a negative product id, so
 * it can never be confused with a product. When sold, the receipt line keeps its name and price and points at one hidden,
 * switched-off product per kind. Records only: nothing is paid, ordered or unlocked from here.
 */
final class RaTillExtras
{
    public const REPAIR_SKU = 'RA-REPAIR-SERVICE';
    /** kind => [label, hidden product SKU, hidden product name] */
    public const KINDS = ['quick' => ['Quick item', 'RA-TILL-QUICK', 'Quick item'], 'bill' => ['Bill payment', 'RA-TILL-BILL', 'Bill payment'], 'fee' => ['Bill fee', 'RA-TILL-FEE', 'Bill payment fee'],
        'unlock' => ['Unlock', 'RA-TILL-UNLOCK', 'Unlocking'], 'order' => ['Special order', 'RA-TILL-ORDER', 'Special order'], 'repair' => ['Repair', self::REPAIR_SKU, 'Repair service']];
    /** Work that is still to do after the sale: kind => status => label. The first one is where a new job starts. */
    public const JOBS = ['bill' => ['todo' => 'To pay', 'done' => 'Paid', 'failed' => 'Not paid'],
        'unlock' => ['todo' => 'To send', 'sent' => 'Sent to supplier', 'done' => 'Unlocked', 'failed' => 'Not possible'],
        'order' => ['todo' => 'To order', 'sent' => 'Ordered', 'arrived' => 'Arrived', 'done' => 'Collected', 'failed' => 'Cancelled']];
    public const NO_POINTS = ['RA-TILL-BILL']; // money passed on for the customer earns no points or commission

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_till_extras') && RaShopFeatures::allows($shop, 'till-extras');
    }

    public static function add(int $shop, int $branch, int $user, string $kind, string $name, int $price, int $cost = 0, int $vat = 2000, array $details = [], ?int $repair = null): object
    {
        $id = DB::table('ra_till_extras')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $user, 'kind' => $kind, 'name' => mb_substr($name, 0, 160), 'price_pence' => $price,
            'cost_pence' => $cost, 'vat_bps' => $vat, 'ra_repair_id' => $repair, 'details' => $details ? json_encode($details) : null, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_till_extras')->where('id', $id)->first();
    }

    /** Unsold lines as the till's product rows. */
    public static function products(int $shop, array $branches, array $negativeIds, bool $lock = false): Collection
    {
        if (!$negativeIds || !Schema::hasTable('ra_till_extras')) return collect();
        return DB::table('ra_till_extras')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('id', array_map('abs', $negativeIds))->where('status', 'open')
            ->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->map(fn ($e) => self::asProduct($e))->keyBy('id');
    }

    public static function asProduct(object $e): object
    {
        return (object) ['id' => -(int) $e->id, 'name' => $e->name, 'sku' => self::KINDS[$e->kind][1], 'price_pence' => (int) $e->price_pence, 'cost_pence' => (int) $e->cost_pence, 'vat_bps' => (int) $e->vat_bps,
            'serialized' => 0, 'category' => null, 'publish_website' => 0, 'max_qty' => $e->kind === 'quick' ? 100 : 1, 'extra' => $e];
    }

    /** Lines for this sale, locked. Call inside the sale transaction. */
    public static function forSale(int $shop, int $branch, array $negativeIds, array $items, bool $many = false): Collection
    {
        if (!$negativeIds) return collect();
        if (DB::transactionLevel() < 1) throw new \LogicException('Till extras need the sale transaction.');
        $rows = $many || self::enabled($shop) ? self::products($shop, [$branch], $negativeIds, true) : collect();
        if ($rows->count() !== count(array_unique($negativeIds))) throw ValidationException::withMessages(['items' => 'A quick item, bill, unlock or repair in this basket was already sold or removed. Take it out and add it again.']);
        foreach ($items as $i) {
            $p = $rows->get((int) $i['product_id']);
            if ($p && (int) $i['quantity'] > $p->max_qty) throw ValidationException::withMessages(['items' => $p->name.' can only be sold once per line.']);
        }
        // At the till, one repair a receipt. The handover page can take several.
        if (!$many && $rows->where('extra.kind', 'repair')->count() > 1) throw ValidationException::withMessages(['items' => 'Take one repair per receipt. Finish this sale with one of them, then start another.']);
        foreach ($rows as $p) {
            if ($p->extra->kind !== 'repair') continue;
            $repair = DB::table('ra_repairs')->where('id', $p->extra->ra_repair_id)->where('ra_shop_id', $shop)->lockForUpdate()->first();
            $why = $repair ? self::repairProblem($repair) : 'That repair was not found.';
            if ($why === null && $p->price_pence > self::repairDue($repair)) $why = 'Repair #RA-R'.$repair->id.' has only £'.number_format(self::repairDue($repair) / 100, 2).' left to pay. Take it out and add it again.';
            if ($why !== null) throw ValidationException::withMessages(['items' => $why]);
        }
        return $rows;
    }

    /** Hidden product the receipt line points at. */
    public static function shell(int $shop, string $kind): int
    {
        [, $sku, $name] = self::KINDS[$kind];
        $find = fn () => DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->value('id');
        if ($id = $find()) return (int) $id;
        DB::table('ra_products')->insertOrIgnore(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'price_pence' => 0, 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 0, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
        return (int) $find();
    }

    /** After the receipt line is saved, in the same transaction. */
    public static function sold(int $shop, object $extra, int $sale, int $lineId): void
    {
        $status = array_key_first(self::JOBS[$extra->kind] ?? ['done' => 1]);
        $n = DB::table('ra_till_extras')->where('id', $extra->id)->where('status', 'open')->update(['status' => $status, 'ra_sale_id' => $sale, 'ra_sale_line_id' => $lineId, 'updated_at' => now()]);
        abort_unless($n === 1, 409, 'This line was sold in another basket.');
        // Its own cost, kept with the line for the profit reports.
        if ($extra->kind !== 'repair' && Schema::hasTable('ra_sale_line_costs')) DB::table('ra_sale_line_costs')->insertOrIgnore(['ra_sale_line_id' => $lineId, 'unit_cost_pence' => (int) $extra->cost_pence, 'estimated' => false, 'created_at' => now()]);
        if ($extra->kind !== 'repair') return;
        if (!DB::table('ra_repair_sale_links')->where('ra_repair_id', $extra->ra_repair_id)->exists()) DB::table('ra_repair_sale_links')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $extra->ra_branch_id, 'ra_repair_id' => $extra->ra_repair_id,
            'ra_sale_id' => $sale, 'linked_by' => $extra->user_id, 'evidence_reference' => 'TILL-'.$extra->id, 'reason' => 'Repair payment taken at the till', 'created_at' => now(), 'updated_at' => now()]);
        // Same status before and after: customers are only messaged when a status changes.
        $now = DB::table('ra_repairs')->where('id', $extra->ra_repair_id)->value('status');
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $extra->ra_repair_id, 'user_id' => $extra->user_id, 'old_status' => $now, 'new_status' => $now,
            'note' => '£'.number_format($extra->price_pence / 100, 2).' taken at the till, receipt #RA-'.str_pad((string) $sale, 6, '0', STR_PAD_LEFT).'.', 'created_at' => now(), 'updated_at' => now()]);
    }

    // ---- Repairs --------------------------------------------------------------------------------

    /** "#RA-R16", "16" or the ticket's own web name. */
    public static function findRepair(int $shop, array $branches, string $q): ?object
    {
        $q = trim($q);
        $base = DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches);
        if (preg_match('/^#?\s*(?:RA-)?R?-?0*(\d{1,12})$/i', $q, $m)) return $base->where('id', (int) $m[1])->first();
        $slug = basename(parse_url($q, PHP_URL_PATH) ?: '');
        return $slug !== '' ? $base->where('slug', $slug)->first() : null;
    }

    public static function repairProblem(object $r): ?string
    {
        $n = 'Repair #RA-R'.$r->id;
        if ($r->status === 'cancelled') return $n.' is cancelled.';
        if (DB::table('ra_repair_issued_invoices')->where('ra_repair_id', $r->id)->whereNotIn('status', ['cancelled', 'void', 'voided'])->exists()) return $n.' already has an invoice. Take the payment on the ticket.';
        if ((int) $r->quote_pence < 1) return $n.' has no price yet. Set the quote on the ticket first.';
        if (self::repairDue($r) < 1) return $n.' is already paid.';
        return null;
    }

    public static function repairPaid(object $r): int
    {
        $sales = DB::table('ra_sales as s')->where('s.ra_shop_id', $r->ra_shop_id)->where('s.status', 'completed')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_sale_voids as v')->whereColumn('v.ra_sale_id', 's.id')->where('v.status', '!=', 'rejected'));
        $till = DB::table('ra_till_extras')->where('ra_repair_id', $r->id)->whereNotNull('ra_sale_id')->get(['ra_sale_id', 'ra_sale_line_id', 'price_pence']);
        $ids = $till->pluck('ra_sale_id');
        $paid = 0;
        foreach ($till->whereIn('ra_sale_id', (clone $sales)->whereIn('s.id', $ids)->pluck('s.id')) as $t) {
            // Money given back for this repair, not for other things on the same receipt.
            $back = (int) DB::table('ra_sale_refunds as f')->where('f.ra_sale_id', $t->ra_sale_id)->whereIn('f.status', ['pending', 'completed'])
                ->where(fn ($q) => $q->whereNull('f.ra_sale_return_id')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('ra_sale_return_lines as l')->whereColumn('l.ra_sale_return_id', 'f.ra_sale_return_id')->where('l.ra_sale_line_id', $t->ra_sale_line_id)))->sum('f.amount_pence');
            $paid += max(0, (int) $t->price_pence - $back);
        }
        $paid += (int) (clone $sales)->whereNotIn('s.id', $ids)->whereIn('s.id', DB::table('ra_repair_sale_links')->where('ra_repair_id', $r->id)->select('ra_sale_id'))->sum('s.total_pence');
        return $paid;
    }

    public static function repairDue(object $r): int
    {
        return max(0, (int) $r->quote_pence - self::repairPaid($r));
    }

    /** The whole price was taken at the till, so the ticket can be handed over without a separate invoice. */
    public static function paidAtTill(object $r): ?int
    {
        if ((int) $r->quote_pence < 1 || !Schema::hasTable('ra_till_extras') || self::repairDue($r) > 0) return null;
        // A receipt with an unpaid balance is not paid yet.
        $sales = DB::table('ra_till_extras')->where('ra_repair_id', $r->id)->whereNotNull('ra_sale_id')->orderBy('ra_sale_id')->pluck('ra_sale_id');
        if ($sales->isEmpty() || DB::table('ra_sales')->whereIn('id', $sales)->whereColumn('paid_pence', '<', 'total_pence')->exists()) return null;
        return (int) $sales->last();
    }

    public static function repairReceipts(int $repair): Collection
    {
        return DB::table('ra_till_extras')->where('ra_repair_id', $repair)->whereNotNull('ra_sale_id')->orderBy('id')->get(['ra_sale_id', 'price_pence', 'updated_at']);
    }

    // ---- Other parts of the till ----------------------------------------------------------------

    /** Money on this sale that is only passed on for the customer. */
    public static function passedOn(int $sale): int
    {
        return (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->whereIn('sku', self::NO_POINTS)->sum('line_pence');
    }

    public static function quickItems(int $shop, bool $all = false): Collection
    {
        return DB::table('ra_till_quick_items')->where('ra_shop_id', $shop)->when(!$all, fn ($q) => $q->where('active', true))->orderBy('position')->orderBy('id')->get();
    }

    public static function toDo(int $shop, array $branches): int
    {
        return DB::table('ra_till_extras')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('kind', array_keys(self::JOBS))->whereNotIn('status', ['open', 'done', 'failed'])->count();
    }
}
