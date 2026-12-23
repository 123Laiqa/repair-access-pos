<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Staff sales commissions. Each sale line is credited once to the employee who
 * made the sale, at the rate in force at that moment. A completed refund adds
 * a negative line per credited sale line for the refunded share, at the
 * original rate, so later rate changes never alter past pay.
 */
final class RaStaffCommissions
{
    public function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_staff_commission_lines')
            && RaShopFeatures::allows($shop, 'retail-checkout') && RaShopFeatures::allows($shop, 'staff-commissions');
    }

    public const TYPES = ['device' => 'Phones and devices', 'accessory' => 'Accessories', 'part' => 'Parts', 'repair' => 'Repairs'];

    /** What kind of sale a line is, for shops that pay a different rate per kind. Null uses the normal rate. */
    private static function kind(object $line): ?string
    {
        if ($line->sku === \App\Services\Till\RaTillExtras::REPAIR_SKU) return 'repair';
        $p = DB::table('ra_products')->where('id', $line->ra_product_id)->first();
        return $p ? \App\Services\RaTradeLines::lineOf($p, Schema::hasTable('ra_catalog_product_details') ? DB::table('ra_catalog_product_details')->where('product_id', $p->id)->value('channel') : null) : null;
    }

    /** A person's own rate comes before the rate for everyone, and a rate for one kind of sale before a general one. */
    public function rateFor(int $shop, int $user, ?CarbonImmutable $at = null, ?string $type = null): ?object
    {
        $at ??= CarbonImmutable::now();
        $base = fn () => DB::table('ra_staff_commission_rules')->where('ra_shop_id', $shop)->where('starts_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $at))->orderByDesc('starts_at')->orderByDesc('id');
        $find = fn (?int $who, ?string $kind) => $base()->where('user_id', $who)->where('sale_type', $kind)->first();
        return ($type ? $find($user, $type) : null) ?? $find($user, null) ?? ($type ? $find(null, $type) : null) ?? $find(null, null);
    }

    /** New rule from now; the previous rule for the same person (or the default) ends now. No backdating. */
    public function saveRule(int $shop, int $actor, ?int $user, int $rateBps, ?string $type = null): array
    {
        if ($user !== null && !DB::table('users')->where('id', $user)->where('ra_shop_id', $shop)->exists()) {
            throw ValidationException::withMessages(['user_id' => 'Employee not found in your shop.']);
        }
        return DB::transaction(function () use ($shop, $actor, $user, $rateBps, $type) {
            $now = now();
            $q = DB::table('ra_staff_commission_rules')->where('ra_shop_id', $shop)->whereNull('ends_at');
            $q->where('user_id', $user)->where('sale_type', $type);
            $q->lockForUpdate()->get();
            $q->update(['ends_at' => $now, 'updated_at' => $now]);
            $id = DB::table('ra_staff_commission_rules')->insertGetId(['ra_shop_id' => $shop, 'user_id' => $user, 'rate_bps' => $rateBps, 'sale_type' => $type,
                'starts_at' => $now, 'created_by' => $actor, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'staff_commission.rule_saved',
                'details' => json_encode(['rule_id' => $id, 'user_id' => $user, 'rate_bps' => $rateBps, 'sale_type' => $type]), 'created_at' => $now, 'updated_at' => $now]);
            return ['id' => $id, 'user_id' => $user, 'rate_bps' => $rateBps, 'sale_type' => $type, 'starts_at' => (string) $now];
        }, 3);
    }

    /** Stop one rate from now, so the next one down applies. Past sales keep what they earned. */
    public function endRule(int $shop, int $actor, int $id): void
    {
        DB::transaction(function () use ($shop, $actor, $id) {
            $rule = DB::table('ra_staff_commission_rules')->where('ra_shop_id', $shop)->where('id', $id)->whereNull('ends_at')->lockForUpdate()->first() ?? abort(404);
            DB::table('ra_staff_commission_rules')->where('id', $id)->update(['ends_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'staff_commission.rule_ended',
                'details' => json_encode(['rule_id' => $id, 'user_id' => $rule->user_id, 'rate_bps' => (int) $rule->rate_bps, 'sale_type' => $rule->sale_type]), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }

    public function rules(int $shop): array
    {
        return DB::table('ra_staff_commission_rules as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.ra_shop_id', $shop)->whereNull('r.ends_at')->orderBy('r.user_id')->orderBy('r.sale_type')
            ->get(['r.id', 'r.user_id', 'u.name as employee', 'r.sale_type', 'r.rate_bps', 'r.starts_at'])->map(fn ($r) => (array) $r)->all();
    }

    /** Call inside the checkout transaction. $sellerId defaults to the user who rang it up. */
    public function recordSale(int $shop, int $saleId, ?int $sellerId = null): int
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Commission recording requires a transaction.');
        if (!$this->enabled($shop)) return 0;
        $sale = DB::table('ra_sales')->where('ra_shop_id', $shop)->where('id', $saleId)->first();
        if (!$sale || $sale->status !== 'completed') return 0;
        $seller = $sellerId ?? (int) $sale->user_id;
        $at = CarbonImmutable::parse($sale->created_at);
        $byKind = DB::table('ra_staff_commission_rules')->where('ra_shop_id', $shop)->whereNotNull('sale_type')->exists();
        $rules = []; $count = 0;
        foreach (DB::table('ra_sale_lines')->where('ra_sale_id', $saleId)->orderBy('id')->get() as $line) {
            $basis = (int) $line->line_pence - (int) $line->vat_pence;
            if ($basis <= 0 || in_array($line->sku, \App\Services\Till\RaTillExtras::NO_POINTS, true)) continue;
            $kind = $byKind ? self::kind($line) : null;
            $rule = array_key_exists((string) $kind, $rules) ? $rules[(string) $kind] : $rules[(string) $kind] = $this->rateFor($shop, $seller, $at, $kind);
            if (!$rule || (int) $rule->rate_bps === 0) continue;
            $count += DB::table('ra_staff_commission_lines')->insertOrIgnore([
                'ra_shop_id' => $shop, 'ra_branch_id' => $sale->ra_branch_id, 'user_id' => $seller, 'ra_sale_id' => $saleId,
                'ra_sale_line_id' => $line->id, 'ra_sale_refund_id' => 0, 'type' => 'sale', 'basis_pence' => $basis,
                'rate_bps' => (int) $rule->rate_bps, 'commission_pence' => intdiv($basis * (int) $rule->rate_bps, 10000),
                'earned_at' => $sale->created_at, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return $count;
    }

    /**
     * Call inside the refund-completion transaction. Uses the refund's item
     * allocation when it has one, otherwise the refunded share of the sale.
     * The total taken back on a line never exceeds what that line earned.
     */
    public function onRefundCompleted(int $shop, int $refundId): int
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Commission adjustment requires a transaction.');
        if (!Schema::hasTable('ra_staff_commission_lines')) return 0;
        $refund = DB::table('ra_sale_refunds')->where('ra_shop_id', $shop)->where('id', $refundId)->first();
        if (!$refund || $refund->status !== 'completed') return 0;
        $credited = DB::table('ra_staff_commission_lines')->where('ra_shop_id', $shop)->where('ra_sale_id', $refund->ra_sale_id)
            ->where('type', 'sale')->lockForUpdate()->get();
        if ($credited->isEmpty()) return 0;
        $sale = DB::table('ra_sales')->where('id', $refund->ra_sale_id)->first();
        $allocations = Schema::hasTable('ra_refund_line_allocations')
            ? DB::table('ra_refund_line_allocations')->where('ra_sale_refund_id', $refundId)->get() : collect();
        $byLine = [];
        if ($allocations->isNotEmpty() && Schema::hasColumn('ra_refund_line_allocations', 'ra_sale_line_id')) {
            foreach ($allocations as $a) $byLine[(int) $a->ra_sale_line_id] = ($byLine[(int) $a->ra_sale_line_id] ?? 0) + (int) ($a->amount_pence ?? 0);
        }
        $count = 0;
        foreach ($credited as $c) {
            $lineGross = (int) DB::table('ra_sale_lines')->where('id', $c->ra_sale_line_id)->value('line_pence');
            $share = $byLine
                ? min(1.0, ($byLine[(int) $c->ra_sale_line_id] ?? 0) / max(1, $lineGross))
                : min(1.0, (int) $refund->amount_pence / max(1, (int) $sale->total_pence));
            $taken = -(int) DB::table('ra_staff_commission_lines')->where('ra_sale_line_id', $c->ra_sale_line_id)->where('type', 'return')->sum('commission_pence');
            $basisTaken = -(int) DB::table('ra_staff_commission_lines')->where('ra_sale_line_id', $c->ra_sale_line_id)->where('type', 'return')->sum('basis_pence');
            $commission = min((int) round((int) $c->commission_pence * $share), (int) $c->commission_pence - $taken);
            $basis = min((int) round((int) $c->basis_pence * $share), (int) $c->basis_pence - $basisTaken);
            if ($commission <= 0 && $basis <= 0) continue;
            $count += DB::table('ra_staff_commission_lines')->insertOrIgnore([
                'ra_shop_id' => $shop, 'ra_branch_id' => $c->ra_branch_id, 'user_id' => $c->user_id, 'ra_sale_id' => $c->ra_sale_id,
                'ra_sale_line_id' => $c->ra_sale_line_id, 'ra_sale_refund_id' => $refundId, 'type' => 'return',
                'basis_pence' => -max(0, $basis), 'rate_bps' => $c->rate_bps, 'commission_pence' => -max(0, $commission),
                'earned_at' => $refund->completed_at ?? now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        return $count;
    }

    /** Totals per employee for a pay period. Returns land in the period the refund completed. */
    public function report(int $shop, CarbonImmutable $from, CarbonImmutable $to, ?array $branches = null): array
    {
        $q = DB::table('ra_staff_commission_lines as l')->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->where('l.ra_shop_id', $shop)->where('l.earned_at', '>=', $from)->where('l.earned_at', '<', $to);
        if ($branches !== null) $q->whereIn('l.ra_branch_id', $branches);
        $rows = $q->groupBy('l.user_id', 'u.name')->select('l.user_id', 'u.name as employee')
            ->selectRaw("SUM(CASE WHEN l.type = 'sale' THEN l.basis_pence ELSE 0 END) AS sales_basis_pence")
            ->selectRaw("SUM(CASE WHEN l.type = 'sale' THEN l.commission_pence ELSE 0 END) AS earned_pence")
            ->selectRaw("SUM(CASE WHEN l.type = 'return' THEN l.commission_pence ELSE 0 END) AS returns_pence")
            ->selectRaw('SUM(l.commission_pence) AS net_pence')->orderBy('u.name')->get();
        $out = $rows->map(fn ($r) => ['user_id' => (int) $r->user_id, 'employee' => $r->employee, 'sales_basis_pence' => (int) $r->sales_basis_pence,
            'earned_pence' => (int) $r->earned_pence, 'returns_pence' => (int) $r->returns_pence, 'net_pence' => (int) $r->net_pence])->all();
        return ['from' => $from->toDateString(), 'to' => $to->subDay()->toDateString(), 'employees' => $out,
            'total_net_pence' => array_sum(array_column($out, 'net_pence'))];
    }

    public function assertSeller(int $shop, int $branch, int $user): void
    {
        $u = DB::table('users')->where('id', $user)->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('deleted_at')->first();
        if (!$u) throw ValidationException::withMessages(['sold_by_user_id' => 'Choose an active employee of this shop.']);
        if ($u->ra_role !== 'owner' && !DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('user_id', $user)->exists()) {
            throw ValidationException::withMessages(['sold_by_user_id' => 'That employee does not work at this branch.']);
        }
    }

    public function requireOn(int $shop): void
    {
        if (!$this->enabled($shop)) throw new HttpException(403, 'Staff commissions are switched off for this shop.');
    }
}
