<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F7: explicit connection, read-only shop-scoped lookup. No Stripe calls. */
final class RaW143StripeDatabaseReadAdapter
{
    public function __construct(private ConnectionInterface $connection) {}

    public function loadAttempt(int $shopId, int $attemptId): ?array
    {
        if ($shopId < 1 || $attemptId < 1) {
            throw new RuntimeException('Invalid shop-scoped attempt lookup.');
        }
        try {
            $record = $this->connection->table('ra_stripe_payment_attempts')
                ->where('ra_shop_id', $shopId)
                ->where('id', $attemptId)
                ->where('mode', 'test')
                ->first();
        } catch (\Throwable $e) {
            throw new RuntimeException('Shop-scoped attempt lookup failed closed.', 0, $e);
        }
        if ($record === null) return null;
        $data = (array) $record;
        if ((string) ($data['ra_shop_id'] ?? '') !== (string) $shopId
            || (string) ($data['id'] ?? '') !== (string) $attemptId
            || ($data['mode'] ?? null) !== 'test') {
            throw new RuntimeException('Shop-scoped attempt identity mismatch.');
        }
        return $data;
    }

    public function loadSettings(int $shopId, string $mode = 'test'): ?array
    {
        if ($shopId < 1 || $mode !== 'test') {
            throw new RuntimeException('Only shop-scoped test settings may be read.');
        }
        try {
            $record = $this->connection->table('ra_stripe_settings')
                ->where('ra_shop_id', $shopId)
                ->where('mode', 'test')
                ->where('enabled', 1)
                ->first();
        } catch (\Throwable $e) {
            throw new RuntimeException('Shop-scoped settings lookup failed closed.', 0, $e);
        }
        if ($record === null) return null;
        $data = (array) $record;
        if ((string) ($data['ra_shop_id'] ?? '') !== (string) $shopId
            || ($data['mode'] ?? null) !== 'test'
            || (int) ($data['enabled'] ?? 0) !== 1
            || !is_string($data['secret_key_encrypted'] ?? null)
            || trim($data['secret_key_encrypted']) === '') {
            throw new RuntimeException('Shop-scoped test settings rejected.');
        }
        // F4 requires a strict boolean, whereas SQLite/MySQL often return 1/0.
        $data['enabled'] = true;
        return $data;
    }
}
