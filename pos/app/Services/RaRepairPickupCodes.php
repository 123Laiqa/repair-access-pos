<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Repair pickup codes. Only a keyed hash is stored. One active code per
 * repair: issuing a new one replaces the old. A code works once, expires,
 * names its collector, and locks after MAX_ATTEMPTS wrong entries.
 */
final class RaRepairPickupCodes
{
    public const MAX_ATTEMPTS = 5;
    public const DEFAULT_HOURS = 72;

    public function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_repair_pickup_codes')
            && RaShopFeatures::allows($shop, 'retail-repairs') && RaShopFeatures::allows($shop, 'repair-pickup-codes');
    }

    public static function hash(int $repairId, string $code): string
    {
        return hash_hmac('sha256', 'pickup:'.$repairId.':'.preg_replace('/\D/', '', $code), (string) config('app.key'));
    }

    public static function sameName(string $a, string $b): bool
    {
        $n = fn ($s) => preg_replace('/\s+/', ' ', mb_strtolower(trim($s)));
        return $n($a) !== '' && $n($a) === $n($b);
    }

    public function issue(object $repair, int $actor, string $collector, int $hours = self::DEFAULT_HOURS): array
    {
        if (!$this->enabled((int) $repair->ra_shop_id)) throw new HttpException(403, 'Repair pickup codes are switched off for this shop.');
        if (in_array($repair->status, ['collected', 'cancelled'], true)) throw new HttpException(409, 'This repair is already closed.');
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        return DB::transaction(function () use ($repair, $actor, $collector, $hours, $code) {
            DB::table('ra_repairs')->where('id', $repair->id)->lockForUpdate()->first();
            $replaced = DB::table('ra_repair_pickup_codes')->where('ra_shop_id', $repair->ra_shop_id)->where('ra_repair_id', $repair->id)
                ->whereIn('status', ['active', 'locked'])->update(['status' => 'replaced', 'updated_at' => now()]);
            $expires = now()->addHours($hours);
            $id = DB::table('ra_repair_pickup_codes')->insertGetId([
                'ra_shop_id' => $repair->ra_shop_id, 'ra_branch_id' => $repair->ra_branch_id, 'ra_repair_id' => $repair->id,
                'code_hash' => self::hash((int) $repair->id, $code), 'collector_name' => trim($collector), 'expires_at' => $expires,
                'status' => 'active', 'issued_by' => $actor, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $repair->ra_shop_id, 'action' => 'repair.pickup_code_issued',
                'details' => json_encode(['repair_id' => $repair->id, 'code_id' => $id, 'replaced' => $replaced, 'expires_at' => (string) $expires]),
                'created_at' => now(), 'updated_at' => now()]);
            return ['code' => $code, 'collector_name' => trim($collector), 'expires_at' => $expires->toIso8601String(), 'replaced' => $replaced];
        }, 3);
    }

    /**
     * Check a code before collection. Runs in its own transaction so that a
     * wrong entry is counted even though the collection itself is refused.
     */
    public function check(object $repair, string $code, string $receiver): object
    {
        $result = DB::transaction(function () use ($repair, $code, $receiver) {
            $row = DB::table('ra_repair_pickup_codes')->where('ra_shop_id', $repair->ra_shop_id)->where('ra_repair_id', $repair->id)
                ->whereIn('status', ['active', 'locked'])->orderByDesc('id')->lockForUpdate()->first();
            if (!$row) return ['error' => 'No pickup code has been issued for this repair. Issue one first.'];
            if ($row->status === 'locked') return ['error' => 'Too many wrong codes. Issue a new pickup code.'];
            if (now()->gte($row->expires_at)) return ['error' => 'This pickup code has expired. Issue a new one.'];
            if (!hash_equals($row->code_hash, self::hash((int) $repair->id, $code))) {
                $tries = (int) $row->failed_attempts + 1;
                DB::table('ra_repair_pickup_codes')->where('id', $row->id)->update(['failed_attempts' => $tries,
                    'status' => $tries >= self::MAX_ATTEMPTS ? 'locked' : 'active', 'updated_at' => now()]);
                return ['error' => $tries >= self::MAX_ATTEMPTS ? 'Too many wrong codes. Issue a new pickup code.'
                    : 'That pickup code is not right. '.(self::MAX_ATTEMPTS - $tries).' tries left.'];
            }
            if (!self::sameName($row->collector_name, $receiver)) return ['error' => 'This code was issued for '.$row->collector_name.'. Check who is collecting.'];
            return ['row' => $row];
        }, 3);
        if (isset($result['error'])) throw ValidationException::withMessages(['pickup_code' => $result['error']]);
        return $result['row'];
    }

    /** Call inside the collection transaction after check(): marks the code used exactly once. */
    public function consume(int $codeId, int $repairId, int $actor): void
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Pickup code use requires a transaction.');
        $done = DB::table('ra_repair_pickup_codes')->where('id', $codeId)->where('ra_repair_id', $repairId)->where('status', 'active')
            ->where('expires_at', '>', now())->update(['status' => 'used', 'used_by' => $actor, 'used_at' => now(), 'updated_at' => now()]);
        if ($done !== 1) throw new HttpException(409, 'The pickup code was used or replaced by another request.');
    }

    public function status(object $repair): ?array
    {
        $row = DB::table('ra_repair_pickup_codes')->where('ra_shop_id', $repair->ra_shop_id)->where('ra_repair_id', $repair->id)
            ->orderByDesc('id')->first();
        return $row ? ['status' => $row->status === 'active' && now()->gte($row->expires_at) ? 'expired' : $row->status,
            'collector_name' => $row->collector_name, 'expires_at' => (string) $row->expires_at,
            'failed_attempts' => (int) $row->failed_attempts] : null;
    }
}
