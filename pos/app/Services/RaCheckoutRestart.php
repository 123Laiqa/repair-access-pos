<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Lets a customer change their mind on a signed test website: another amount, Klarna instead of card, pay at store,
 * or simply trying again after an unpaid hold ran out. The unpaid hold is closed at Stripe first, then released, so
 * the customer's own abandoned attempt never blocks the time slot or the last item, and cannot be paid later.
 *
 * The request key is a random secret known only to the browser tab that made the hold. Only Stripe's own answer
 * releases a hold that reached Stripe; a hold that is paid, or still being checked, is never released.
 */
final class RaCheckoutRestart
{
    public function __construct(private RaCollectionOnlinePay $pay) {}

    /** @return array<string,mixed>|null what to tell the browser, or null to go on with the request as usual */
    public function before(int $shop, array $data): ?array
    {
        if (!in_array($data['type'] ?? null, ['repair', 'buy'], true) || !RaCollectionOnlinePay::normalEnabled($shop)) return null;
        $key = $data['key'] ?? null;
        $previous = $data['previous_key'] ?? null;
        if (($row = $this->row($shop, $key)) && ($answer = $this->same($shop, $row, $data))) return $answer;
        if ($previous !== $key && ($row = $this->row($shop, $previous)) && $row->status === 'awaiting_payment') {
            $state = $this->pay->release($shop, $row->reference);
            if ($state === 'paid') return ['paidRef' => $row->reference];
            if ($state !== 'expired') return self::busy();
        }
        return null;
    }

    /** After the payment form could not be opened: a hold Stripe has since closed or been paid needs a different answer. */
    public function after(int $shop, string $ref): ?array
    {
        $row = StorefrontRequests::table()->where('ra_shop_id', $shop)->where('reference', $ref)->first();
        $status = $row ? (RaCollectionOnlinePay::snapshot($row)['status'] ?? null) : null;
        return match ($status) { 'expired' => ['restart' => true], 'paid' => ['paidRef' => $ref], default => null };
    }

    /** The same details sent again with the same key. */
    private function same(int $shop, object $row, array $data): ?array
    {
        $p = RaCollectionOnlinePay::snapshot($row);
        if (($p['status'] ?? null) === 'expired' && $row->status === 'cancelled') return ['restart' => true];
        if ($row->status !== 'awaiting_payment') return null;
        $guest = $p['guest_fingerprint'] ?? null;
        $stuck = !empty($p['hosted_klarna']) !== !empty($data['hosted_klarna'])
            // No payment page was ever opened and it is too late to open one for this hold.
            || (empty($p['session_id']) && isset($p['expires_at']) && (int) $p['expires_at'] <= now()->addMinutes(30)->timestamp)
            // Signing in or out of a customer account starts a new website session; the old form cannot be reopened.
            || ($guest !== null && !hash_equals((string) $guest, RaInlineRepairCheckout::guestFingerprint()));
        if (!$stuck) return null;
        return match ($this->pay->release($shop, $row->reference)) {
            'paid' => ['paidRef' => $row->reference], 'expired' => ['restart' => true], default => self::busy(),
        };
    }

    private function row(int $shop, mixed $key): ?object
    {
        if (!is_string($key) || !preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $key)) return null;
        $row = DB::table('ra_storefront_requests')->where('ra_shop_id', $shop)->where('request_key', $key)->first();
        return $row && RaCollectionOnlinePay::owns($row) ? $row : null;
    }

    private static function busy(): array
    {
        return ['error' => 'A payment you started is still being checked. Please wait a minute and try again. Do not pay twice.'];
    }
}
