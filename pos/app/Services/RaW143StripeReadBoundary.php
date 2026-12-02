<?php
namespace App\Services;

use RuntimeException;

/** W143-F6: injectable, read-only boundary. No DB or network implementation. */
final class RaW143StripeReadBoundary
{
    /**
     * $loadAttempt($shopId,$attemptId): ?array
     * $loadSettings($shopId,'test'): ?array
     * $makeClient($shopId,'test'): object (mock only in this stage)
     */
    public function evaluate(
        int $shopId,
        int $attemptId,
        callable $loadAttempt,
        callable $loadSettings,
        callable $makeClient,
        int $pageLimit = 20,
        int $pageSize = 100
    ): array {
        if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new RuntimeException('Invalid read-only evidence request.');
        }
        try {
            $attempt = $loadAttempt($shopId, $attemptId);
            if (!is_array($attempt)) throw new RuntimeException('Attempt unavailable.');
            $settings = $loadSettings($shopId, 'test');
            if (!is_array($settings)) throw new RuntimeException('Settings unavailable.');
            // Critically, do not create a client until both records pass the gate.
            (new RaW143StripeShopScopeGate())->validate($shopId, $attemptId, $attempt, $settings);
            $client = $makeClient($shopId, 'test');
            if (!is_object($client)) throw new RuntimeException('Client unavailable.');
            $result = (new RaW143StripeOfflineOrchestrator())->evaluate(
                $shopId, $attemptId, $attempt, $settings, $client, $pageLimit, $pageSize
            );
        } catch (\Throwable $e) {
            throw new RuntimeException('Read-only shop evidence boundary failed closed.', 0, $e);
        }
        // This boundary cannot attest to loader origin or credential provenance.
        $result['database_origin_proven'] = false;
        $result['authenticated_retrieval_proven'] = false;
        $result['financial_settlement_verified'] = false;
        $result['stock_release_authorized'] = false;
        $result['stock_consumption_authorized'] = false;
        $result['handover_authorized'] = false;
        $result['live_payments_enabled'] = false;
        return $result;
    }
}
