<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * The bank details a customer gives when the shop owes them on an exchange. They live only here, encrypted, never in the
 * request's own details, so receipts, emails, exports, logs and Eva cannot carry them. Nothing here sends money.
 */
final class RaExchangePayouts
{
    public const TABLE = 'ra_exchange_payouts';

    public static function ready(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /** UK details as typed, tidied. A message never repeats what was typed. */
    public static function clean(#[\SensitiveParameter] mixed $bank): array
    {
        $text = fn (string $k) => is_array($bank) && is_string($bank[$k] ?? null) ? trim($bank[$k]) : '';
        $name = preg_replace('/\s+/u', ' ', $text('name')) ?? '';
        $sort = preg_replace('/[\s-]+/', '', $text('sort')) ?? '';
        $account = preg_replace('/\s+/', '', $text('account')) ?? '';
        $why = match (true) {
            !preg_match('/^[\p{L}\p{N} .,\'’&()\/-]{2,80}$/uD', $name) => 'Enter the name on your bank account.',
            !preg_match('/^\d{6}$/D', $sort) => 'Enter your 6-digit sort code.',
            !preg_match('/^\d{8}$/D', $account) => 'Enter your 8-digit account number.',
            default => null,
        };
        if ($why) throw ValidationException::withMessages(['bank' => $why]);
        return ['name' => $name, 'sort' => $sort, 'account' => $account];
    }

    public static function keep(object $row, #[\SensitiveParameter] array $bank): void
    {
        DB::table(self::TABLE)->updateOrInsert(['request_id' => $row->id], ['ra_shop_id' => $row->ra_shop_id,
            'details_encrypted' => Crypt::encryptString(json_encode($bank, JSON_THROW_ON_ERROR)), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function has(object $row): bool
    {
        return self::ready() && self::row($row)->exists();
    }

    /** For the person who pays, after the device is checked. Who looked is recorded, what they saw is not. */
    public static function open(object $row, int $actor): ?array
    {
        if ($row->status !== 'payout_due' || !self::ready() || !($saved = self::row($row)->value('details_encrypted'))) return null;
        try {
            $bank = json_decode(Crypt::decryptString($saved), true, 8, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return null;
        }
        self::audit($row, $actor, 'exchange.bank_details_viewed');
        return $bank;
    }

    public static function forget(object $row, ?int $actor = null): void
    {
        if (self::ready() && self::row($row)->delete()) self::audit($row, $actor, 'exchange.bank_details_deleted');
    }

    /** Anything finished, cancelled or too old goes, whatever happened to the switch. */
    public static function tidy(): int
    {
        if (!self::ready()) return 0;
        $old = DB::table(self::TABLE)->where('created_at', '<', now()->subDays(max(1, (int) config('ra_exchange.bank_details_days', 30))))->pluck('id');
        $done = DB::table(self::TABLE.' as b')->leftJoin('ra_storefront_requests as r', 'r.id', '=', 'b.request_id')
            ->where(fn ($q) => $q->whereNull('r.id')->orWhereNotIn('r.status', ['pending_inspection', 'payout_due']))->pluck('b.id');
        $ids = $old->concat($done)->unique();
        return $ids->isEmpty() ? 0 : DB::table(self::TABLE)->whereIn('id', $ids)->delete();
    }

    /** Something other than Phone Labs' own switch still needs following up. */
    public static function left(): bool
    {
        return self::ready() && (DB::table(self::TABLE)->exists() || DB::table('ra_storefront_requests')->where('ra_shop_id', '<>', 3)
            ->where('kind', 'exchange')->where('status', 'checkout_open')->exists());
    }

    private static function row(object $row)
    {
        return DB::table(self::TABLE)->where('request_id', $row->id)->where('ra_shop_id', $row->ra_shop_id);
    }

    private static function audit(object $row, ?int $actor, string $action): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $row->ra_shop_id, 'action' => $action,
            'details' => json_encode(['request_id' => (int) $row->id, 'reference' => $row->reference]), 'created_at' => now(), 'updated_at' => now()]);
    }
}
