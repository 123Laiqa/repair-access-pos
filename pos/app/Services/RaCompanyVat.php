<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Soft Access's own VAT on its service invoices (platform statements). Separate from each shop's VAT settings.
 * Off by default. Prices are stored net; VAT is added on statements issued on or after the HMRC effective date.
 * Statements keep the rate and number they were issued with, so changing these settings never rewrites them.
 */
final class RaCompanyVat
{
    public const STANDARD_BPS = 2000;

    public static function available(): bool
    {
        return Schema::hasTable('ra_company_vat_settings') && Schema::hasColumn('ra_platform_statements', 'vat_rate_bps');
    }

    public static function settings(): object
    {
        $row = self::available() ? DB::table('ra_company_vat_settings')->orderBy('id')->first() : null;
        return $row ?: (object) ['id' => null, 'vat_enabled' => false, 'vat_number' => null, 'effective_from' => null, 'rate_bps' => self::STANDARD_BPS, 'updated_at' => null];
    }

    /** The rate for a statement issued on $date (UK date), or null when VAT does not apply. */
    public static function rateOn(Carbon|string $date): ?int
    {
        $s = self::settings();
        if (!$s->vat_enabled || !$s->effective_from || !$s->vat_number) return null;
        $day = Carbon::parse($date)->format('Y-m-d');
        return $day >= Carbon::parse($s->effective_from)->format('Y-m-d') ? (int) $s->rate_bps : null;
    }

    /** VAT on a net amount, rounded to the nearest penny. */
    public static function vatOn(int $net, ?int $bps): int
    {
        return $bps ? (int) round($net * $bps / 10000) : 0;
    }

    /** "GB 123 4567 89" → "GB123456789"; accepts 9 or 12 digits, or GBGD/GBHA plus 3 digits. */
    public static function normaliseNumber(?string $v): ?string
    {
        $v = strtoupper(preg_replace('/[\s.-]+/', '', (string) $v));
        if ($v === '') return null;
        if (!str_starts_with($v, 'GB')) $v = 'GB'.$v;
        return preg_match('/^GB(\d{9}|\d{12}|GD\d{3}|HA\d{3})$/', $v) ? $v : throw ValidationException::withMessages(['vat_number' => 'Enter a UK VAT number, for example GB123456789.']);
    }

    public function save(int $actor, bool $enabled, ?string $number, ?string $effectiveFrom): object
    {
        abort_unless(self::available(), 404);
        $number = self::normaliseNumber($number);
        $from = $effectiveFrom ? Carbon::parse($effectiveFrom)->format('Y-m-d') : null;
        if ($enabled && !$number) throw ValidationException::withMessages(['vat_number' => 'Enter the VAT number before switching VAT on.']);
        if ($enabled && !$from) throw ValidationException::withMessages(['effective_from' => 'Enter the effective date of registration from HMRC.']);
        return DB::transaction(function () use ($actor, $enabled, $number, $from) {
            $before = self::settings();
            $row = ['vat_enabled' => $enabled, 'vat_number' => $number, 'effective_from' => $from, 'rate_bps' => self::STANDARD_BPS, 'updated_by' => $actor, 'updated_at' => now()];
            $before->id ? DB::table('ra_company_vat_settings')->where('id', $before->id)->update($row) : DB::table('ra_company_vat_settings')->insert($row + ['created_at' => now()]);
            DB::table('ra_platform_billing_audit')->insert(['actor_id' => $actor, 'action' => 'company_vat.changed', 'entity_type' => null, 'entity_id' => null,
                'details' => json_encode(['before' => ['vat_enabled' => (bool) $before->vat_enabled, 'vat_number' => $before->vat_number, 'effective_from' => $before->effective_from],
                    'after' => ['vat_enabled' => $enabled, 'vat_number' => $number, 'effective_from' => $from]]), 'created_at' => now()]);
            return self::settings();
        });
    }
}
