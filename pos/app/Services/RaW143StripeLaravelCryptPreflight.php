<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F12: Laravel encryption-backed, offline SDK preflight. No Stripe requests. */
final class RaW143StripeLaravelCryptPreflight
{
    public function __construct(
        private ConnectionInterface $connection,
        private Encrypter $encrypter
    ) {}

    public function inspect(int $shopId, int $attemptId): array
    {
        if ($shopId < 1 || $attemptId < 1) {
            throw new RuntimeException('Laravel Crypt preflight request rejected.');
        }
        try {
            $result = (new RaW143StripeSdkConstructionBoundary($this->connection))->inspect(
                $shopId,
                $attemptId,
                fn(string $ciphertext): string => $this->encrypter->decryptString($ciphertext)
            );
        } catch (\Throwable $e) {
            // Never chain errors that might include secret material.
            throw new RuntimeException('Laravel Crypt preflight failed closed.');
        }
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
            'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
            'handover_authorized','live_payments_enabled'] as $flag) {
            $result[$flag] = false;
        }
        $result['laravel_encryption_component_used'] = true;
        $result['read_only_preflight'] = true;
        $result['network_requests_performed'] = false;
        return $result;
    }
}
