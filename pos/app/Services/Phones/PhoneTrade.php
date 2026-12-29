<?php

namespace App\Services\Phones;

use App\Services\AgentPro\EvaVoice;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/** The switch for phones by IMEI, who may use it, and small helpers its pages share. */
final class PhoneTrade
{
    public const ROLES = ['owner', 'manager'];
    public const SALE_TYPES = ['Shop', 'Back Market', 'Wholesale'];
    public const TAXES = ['standard' => 'Standard', 'margin' => 'Margin', 'reverse' => 'Reverse charge'];

    public static function shop(int $shop): bool
    {
        return $shop > 0 && (EvaVoice::named((string) config('ra_phone_trade.shops'), $shop) || \App\Support\TestCopy::is($shop)) && Schema::hasTable('ra_sale_extras');
    }

    public static function for(?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, self::ROLES, true) && self::shop((int) $u->ra_shop_id);
    }

    public static function no(string $why, string $field = 'phones'): never
    {
        throw ValidationException::withMessages([$field => $why]);
    }

    /** "£1,250.5" => 125050. Null when nothing was typed. */
    public static function pence(?string $s, string $what = 'the price', string $field = 'phones'): ?int
    {
        $s = str_replace([',', '£', ' '], '', trim((string) $s));
        if ($s === '') return null;
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $s)) self::no("Type $what like 120 or 120.50.", $field);
        [$l, $r] = array_pad(explode('.', $s), 2, '');
        return (int) $l * 100 + (int) str_pad($r, 2, '0');
    }

    public static function money(?int $p): string
    {
        return $p === null ? '' : ($p < 0 ? '-' : '').'£'.number_format(abs($p) / 100, 2);
    }

    public static function clean(?string $s, int $max): string
    {
        return mb_substr(trim(preg_replace('/[\s\p{Cc}\p{Cf}]+/u', ' ', (string) $s) ?? ''), 0, $max);
    }

    /** The shop charges VAT, so each line needs to say how. */
    public static function vat(int $shop): bool
    {
        return DB::table('ra_tax_settings')->where('ra_shop_id', $shop)->value('vat_registration_status') === 'registered';
    }

    public static function audit(int $shop, int $user, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $user, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function event(int $shop, int $unit, ?int $user, string $kind, ?string $was, ?string $now, ?string $note = null): void
    {
        DB::table('ra_unit_events')->insert(['ra_shop_id' => $shop, 'ra_serial_unit_id' => $unit, 'user_id' => $user, 'kind' => $kind, 'was' => $was === null ? null : mb_substr($was, 0, 300),
            'now' => $now === null ? null : mb_substr($now, 0, 300), 'note' => $note === null ? null : mb_substr($note, 0, 300), 'created_at' => now()]);
    }
}
