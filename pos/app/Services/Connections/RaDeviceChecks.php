<?php

namespace App\Services\Connections;

use App\Services\Connections\Imei\{FakeImeiProvider, ImeiProvider};
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/** IMEI blacklist, lost or stolen and finance checks before buying a used phone or taking it in. */
final class RaDeviceChecks
{
    public const RESULTS = [
        'clear' => 'Clear: not reported lost, stolen or blocked',
        'blacklisted' => 'Blocked: reported lost or stolen',
        'finance_owed' => 'Finance still owed on this device',
        'unknown' => 'No record found for this IMEI',
        'error' => 'The check didn\'t complete. You weren\'t charged.',
    ];
    public const REASONS = ['buying' => 'Buying the device', 'repair' => 'Repair intake', 'selling' => 'Before selling', 'other' => 'Other'];

    public static ?ImeiProvider $provider = null;

    public static function available(): bool
    {
        return (bool) config('ra_connections.imei_checks_enabled') && Schema::hasTable('ra_device_checks');
    }

    public static function provider(): ImeiProvider
    {
        if (self::$provider) return self::$provider;
        return match (config('ra_connections.imei_provider')) {
            'fake' => new FakeImeiProvider(),
            default => throw new \RuntimeException('No IMEI provider is connected yet.'),
        };
    }

    /** 15 digits with a valid Luhn check digit. Spaces and dashes are ignored. */
    public static function normalise(string $raw): ?string
    {
        $d = preg_replace('/[\s-]+/', '', $raw);
        if (!preg_match('/^\d{15}$/', $d)) return null;
        $sum = 0;
        for ($i = 0; $i < 15; $i++) {
            $n = (int) $d[$i];
            if ($i % 2 === 1) { $n *= 2; if ($n > 9) $n -= 9; }
            $sum += $n;
        }
        return $sum % 10 === 0 ? $d : null;
    }

    public static function usedToday(int $shopId): int
    {
        return DB::table('ra_device_checks')->where('ra_shop_id', $shopId)->where('result', '!=', 'error')
            ->where('created_at', '>=', now('Europe/London')->startOfDay()->utc())->count();
    }

    public static function run(int $shopId, ?int $branchId, int $userId, string $rawImei, string $reason, ?int $repairId = null, ?int $intakeId = null): object
    {
        $imei = self::normalise($rawImei);
        if (!$imei) throw ValidationException::withMessages(['imei' => 'That isn\'t a valid IMEI. It has 15 digits; dial *#06# on the phone to see it.']);
        if (self::usedToday($shopId) >= (int) config('ra_connections.imei_daily_limit', 50)) {
            throw ValidationException::withMessages(['imei' => 'Your shop has used today\'s check limit. Please try again tomorrow.']);
        }
        if ($repairId !== null) abort_unless(DB::table('ra_repairs')->where('id', $repairId)->where('ra_shop_id', $shopId)->exists(), 404);
        if ($intakeId !== null) abort_unless(DB::table('ra_catalog_buy_intakes')->where('id', $intakeId)->where('ra_shop_id', $shopId)->exists(), 404);
        $p = self::provider();
        try {
            $r = $p->check($imei);
        } catch (\Throwable $e) {
            report($e);
            $r = ['result' => 'error', 'reference' => null, 'details' => ['error' => class_basename($e)]];
        }
        $result = array_key_exists($r['result'] ?? '', self::RESULTS) ? $r['result'] : 'error';
        $id = DB::table('ra_device_checks')->insertGetId(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId, 'user_id' => $userId, 'imei' => $imei,
            'reason' => $reason, 'ra_repair_id' => $repairId, 'ra_catalog_buy_intake_id' => $intakeId, 'provider' => $p->name(), 'result' => $result,
            'provider_reference' => $r['reference'] ?? null, 'details' => json_encode($r['details'] ?? []),
            'price_pence' => $result === 'error' ? 0 : (int) config('ra_connections.imei_price_pence', 0), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId, 'actor_id' => $userId, 'action' => 'device_check.run',
            'details' => json_encode(['check_id' => $id, 'imei_last4' => substr($imei, -4), 'result' => $result, 'reason' => $reason]), 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_device_checks')->where('id', $id)->first();
    }

    /** Latest check for an IMEI in this shop, for warnings on buyback and repair screens. */
    public static function latest(int $shopId, ?string $imei): ?object
    {
        $imei = $imei ? self::normalise($imei) : null;
        if (!$imei || !self::available()) return null;
        return DB::table('ra_device_checks')->where('ra_shop_id', $shopId)->where('imei', $imei)->where('result', '!=', 'error')->orderByDesc('id')->first();
    }
}
