<?php

namespace App\Services;

use App\Services\Verification\BusinessVerifier;
use App\Services\Verification\SandboxBusinessVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Business verification for new shops (brief 14 Dec 03:39).
 * - Only a verified RETAIL shop that is still pending is approved automatically.
 * - Trade and trade-and-retail applicants always wait for Super Admin approval.
 * - Failed or unclear checks leave the shop pending; nothing is rejected automatically.
 * - Only the sandbox provider exists; any other configured provider is treated as unavailable.
 */
class RaShopVerification
{
    public static ?\Closure $verifierFactory = null;   // tests

    public static function enabled(): bool
    {
        return (bool) config('ra_verification.enabled') && Schema::hasTable('ra_shop_verifications');
    }

    public function verifier(): ?BusinessVerifier
    {
        if (self::$verifierFactory) return (self::$verifierFactory)();
        return config('ra_verification.provider') === 'sandbox' ? new SandboxBusinessVerifier() : null;
    }

    /** Runs one check for a pending shop and applies the outcome. Safe to repeat. */
    public function check(int $shopId, ?string $companyNumber, ?string $postcode, string $source, ?int $actor = null): ?object
    {
        if (!self::enabled()) return null;
        $shop = DB::table('ra_shops')->find($shopId);
        if (!$shop) return null;
        $v = $this->verifier();
        $r = $v ? $v->verify(['shop_name' => $shop->name, 'company_number' => $companyNumber, 'postcode' => $postcode])
            : ['status' => 'needs_review', 'reference' => null, 'checks' => ['No verification service is switched on: a person needs to review this shop.']];
        if (!in_array($r['status'], ['verified', 'failed', 'needs_review'], true)) $r['status'] = 'needs_review';

        return DB::transaction(function () use ($shopId, $companyNumber, $postcode, $source, $actor, $r, $v) {
            $shop = DB::table('ra_shops')->where('id', $shopId)->lockForUpdate()->first();
            $retail = ($shop->business_mode ?? 'retail') === 'retail';
            $approve = $r['status'] === 'verified' && $retail && $shop->status === 'pending';
            $outcome = $approve ? 'auto_approved' : ($shop->status === 'pending' ? 'left_pending' : 'no_change');
            $id = DB::table('ra_shop_verifications')->insertGetId(['ra_shop_id' => $shopId, 'source' => $source, 'provider' => $v?->name() ?? 'none',
                'status' => $r['status'], 'company_number' => $companyNumber ? mb_substr(strtoupper(trim($companyNumber)), 0, 20) : null,
                'postcode' => $postcode ? mb_substr(strtoupper(trim($postcode)), 0, 12) : null, 'checks' => json_encode(array_values($r['checks'])),
                'reference' => $r['reference'], 'outcome' => $outcome, 'requested_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            if ($approve) {
                DB::table('ra_shops')->where('id', $shopId)->where('status', 'pending')->update(['status' => 'approved', 'reviewed_at' => now(),
                    'review_note' => 'Approved automatically: business verification passed ('.($v?->name() ?? 'none').').', 'updated_at' => now()]);
            } elseif ($shop->status === 'pending') {
                $why = !$retail ? 'Trade applicants are approved by the Repair Access team.'
                    : ($r['status'] === 'failed' ? 'Business verification did not pass. The Repair Access team will review your shop.'
                    : 'The Repair Access team will review your shop.');
                DB::table('ra_shops')->where('id', $shopId)->update(['review_note' => $why, 'updated_at' => now()]);
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shopId, 'action' => $approve ? 'shop.auto_approved' : 'shop.verification_checked',
                'details' => json_encode(['verification' => $id, 'status' => $r['status'], 'source' => $source]), 'created_at' => now(), 'updated_at' => now()]);
            return DB::table('ra_shop_verifications')->find($id);
        });
    }

    public static function latest(int $shopId): ?object
    {
        if (!Schema::hasTable('ra_shop_verifications')) return null;
        return DB::table('ra_shop_verifications')->where('ra_shop_id', $shopId)->orderByDesc('id')->first();
    }
}
