<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Competitor gaps batch 4: promo codes and manual discounts at the till.
 * A discount lowers the unit price of each line before VAT is worked out, the same way price lists do,
 * so VAT, refunds, loyalty and commission all follow the price the customer actually paid.
 */
class RaTillDiscounts
{
    public const ROLES = ['manager', 'cashier'];

    public static function available(): bool
    {
        return (bool) config('ra_till_discounts.enabled') && Schema::hasTable('ra_sale_discounts');
    }

    public static function normaliseCode(?string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    public static function limit(int $shop, string $role): int
    {
        if ($role === 'owner') return 100;
        $row = DB::table('ra_discount_limits')->where('ra_shop_id', $shop)->where('role', $role)->value('max_percent');
        return (int) ($row ?? (config('ra_till_discounts.default_limits')[$role] ?? 0));
    }

    public static function saveLimits(int $shop, array $limits, int $userId): void
    {
        foreach (self::ROLES as $role) {
            $pct = max(0, min(100, (int) ($limits[$role] ?? 0)));
            $row = DB::table('ra_discount_limits')->where('ra_shop_id', $shop)->where('role', $role)->first();
            if ($row) DB::table('ra_discount_limits')->where('id', $row->id)->update(['max_percent' => $pct, 'updated_by' => $userId, 'updated_at' => now()]);
            else DB::table('ra_discount_limits')->insert(['ra_shop_id' => $shop, 'role' => $role, 'max_percent' => $pct, 'updated_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
        }
        self::audit($shop, $userId, 'discounts.limits_saved', array_intersect_key($limits, array_flip(self::ROLES)));
    }

    public static function savePromo(int $shop, array $d, int $userId): int
    {
        $code = self::normaliseCode($d['code']);
        if (!preg_match('/^[A-Z0-9_-]{3,30}$/', $code)) throw ValidationException::withMessages(['code' => 'Use 3 to 30 letters, numbers, dashes or underscores.']);
        if (DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->where('code', $code)->exists()) throw ValidationException::withMessages(['code' => 'That code already exists.']);
        $value = $d['kind'] === 'percent' ? (int) $d['value'] : (int) round(((float) $d['value']) * 100);
        if ($d['kind'] === 'percent' && ($value < 1 || $value > 100)) throw ValidationException::withMessages(['value' => 'A percentage is 1 to 100.']);
        if ($d['kind'] === 'amount' && $value < 1) throw ValidationException::withMessages(['value' => 'Enter the amount off each item.']);
        $id = DB::table('ra_promo_codes')->insertGetId(['ra_shop_id' => $shop, 'code' => $code, 'description' => trim((string) ($d['description'] ?? '')) ?: null,
            'kind' => $d['kind'], 'value' => $value, 'category' => trim((string) ($d['category'] ?? '')) ?: null,
            'min_spend_pence' => (int) round(((float) ($d['min_spend'] ?? 0)) * 100), 'starts_on' => $d['starts_on'] ?? null, 'ends_on' => $d['ends_on'] ?? null,
            'max_uses' => !empty($d['max_uses']) ? (int) $d['max_uses'] : null, 'active' => true, 'created_by' => $userId,
            'created_at' => now(), 'updated_at' => now()]);
        self::audit($shop, $userId, 'discounts.promo_created', ['promo_id' => $id, 'code' => $code]);
        return $id;
    }

    public static function togglePromo(int $shop, int $id, int $userId): void
    {
        $row = DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($row, 404);
        DB::table('ra_promo_codes')->where('id', $id)->update(['active' => !$row->active, 'updated_at' => now()]);
        self::audit($shop, $userId, 'discounts.promo_'.($row->active ? 'paused' : 'resumed'), ['promo_id' => $id]);
    }

    /**
     * Work out the discount for a counter sale and lower the in-memory unit prices.
     * Must run inside the sale transaction (the promo row is locked so its use limit holds).
     * Returns null when no discount was asked for, otherwise the record to save once the sale exists.
     */
    public static function apply(int $shop, object $user, Collection $products, array $items, array $input): ?array
    {
        $code = self::normaliseCode($input['promo_code'] ?? '');
        $pct = isset($input['discount_percent']) && $input['discount_percent'] !== '' && $input['discount_percent'] !== null ? (int) $input['discount_percent'] : null;
        if ($code === '' && !$pct) return null;
        if (!self::available()) throw ValidationException::withMessages(['promo_code' => 'Discounts are switched off.']);
        if ($code !== '' && $pct) throw ValidationException::withMessages(['discount_percent' => 'Use either a promo code or a manual discount, not both.']);
        if (DB::transactionLevel() < 1) throw new \LogicException('Discounts must be applied inside the sale transaction.');

        $before = 0;
        foreach ($items as $i) $before += (int) $products[(int) $i['product_id']]->price_pence * (int) $i['quantity'];
        $record = ['kind' => $pct ? 'manual' : 'promo', 'ra_promo_code_id' => null, 'code' => null, 'percent' => null, 'reason' => null,
            'before_pence' => $before, 'given_by' => (int) $user->id, 'given_by_role' => (string) $user->ra_role];

        if ($pct) {
            $reason = trim((string) ($input['discount_reason'] ?? ''));
            if ($pct < 1 || $pct > 100) throw ValidationException::withMessages(['discount_percent' => 'A discount is 1 to 100 percent.']);
            if (mb_strlen($reason) < 3) throw ValidationException::withMessages(['discount_reason' => 'Give a reason for the discount.']);
            $max = self::limit($shop, (string) $user->ra_role);
            if ($pct > $max) throw ValidationException::withMessages(['discount_percent' => "Your role can give up to {$max}%. Ask the owner or a manager to ring this sale."]);
            foreach ($products as $p) $p->price_pence = (int) $p->price_pence - intdiv((int) $p->price_pence * $pct + 50, 100);
            $record['percent'] = $pct; $record['reason'] = mb_substr($reason, 0, 200);
        } else {
            $promo = DB::table('ra_promo_codes')->where('ra_shop_id', $shop)->where('code', $code)->lockForUpdate()->first();
            $today = now('Europe/London')->toDateString();
            $why = match (true) {
                !$promo || !$promo->active => 'That promo code is not valid.',
                $promo->starts_on && $today < $promo->starts_on => 'That promo code has not started yet.',
                $promo->ends_on && $today > $promo->ends_on => 'That promo code has ended.',
                $promo->max_uses !== null && $promo->uses >= $promo->max_uses => 'That promo code has been used up.',
                $before < (int) $promo->min_spend_pence => 'That promo code needs a spend of £'.number_format($promo->min_spend_pence / 100, 2).'.',
                default => null,
            };
            if ($why) throw ValidationException::withMessages(['promo_code' => $why]);
            $hit = false;
            foreach ($products as $p) {
                if ($promo->category && mb_strtolower(trim((string) $p->category)) !== mb_strtolower($promo->category)) continue;
                $off = $promo->kind === 'percent' ? intdiv((int) $p->price_pence * (int) $promo->value + 50, 100) : min((int) $promo->value, (int) $p->price_pence);
                $p->price_pence = (int) $p->price_pence - $off;
                $hit = $hit || $off > 0;
            }
            if (!$hit) throw ValidationException::withMessages(['promo_code' => 'That promo code does not apply to anything in this cart.']);
            $record['ra_promo_code_id'] = (int) $promo->id; $record['code'] = $promo->code;
            $record['percent'] = $promo->kind === 'percent' ? (int) $promo->value : null;
        }
        return $record;
    }

    /** Save the discount on the finished sale. $after is the sale total the customer paid. */
    public static function record(int $shop, int $branch, int $saleId, array $record, int $after): void
    {
        DB::table('ra_sale_discounts')->insert($record + ['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_sale_id' => $saleId,
            'discount_pence' => max(0, $record['before_pence'] - $after), 'created_at' => now(), 'updated_at' => now()]);
        if ($record['ra_promo_code_id']) DB::table('ra_promo_codes')->where('id', $record['ra_promo_code_id'])->increment('uses', 1, ['updated_at' => now()]);
        self::audit($shop, $record['given_by'], 'sale.discounted', ['sale_id' => $saleId, 'kind' => $record['kind'], 'code' => $record['code'],
            'percent' => $record['percent'], 'discount_pence' => max(0, $record['before_pence'] - $after)]);
    }

    public static function forSale(int $saleId): ?object
    {
        return Schema::hasTable('ra_sale_discounts') ? DB::table('ra_sale_discounts')->where('ra_sale_id', $saleId)->first() : null;
    }

    private static function audit(int $shop, ?int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
