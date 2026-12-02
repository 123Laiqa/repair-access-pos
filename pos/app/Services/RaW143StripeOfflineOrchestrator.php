<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/** W143-F5: injected-client, offline-only integration. No DB, credentials or network setup. */
final class RaW143StripeOfflineOrchestrator
{
    public function evaluate(
        int $shopId,
        int $attemptId,
        array $attempt,
        array $settings,
        object $client,
        int $pageLimit = 20,
        int $pageSize = 100
    ): array {
        // Always gate before invoking any client method.
        $scope = (new RaW143StripeShopScopeGate())->validate($shopId, $attemptId, $attempt, $settings);
        if ($pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new InvalidArgumentException('Invalid evidence pagination bounds.');
        }

        $fetcher = new RaW143StripeSdkPageFetcher();
        $fetch = static function (string $kind, string $intentId, ?string $cursor, int $limit) use ($client, $fetcher): array {
            return $fetcher->fetch($client, $kind, $intentId, $cursor, $limit);
        };
        try {
            $collected = (new RaW143StripePageCollector())->collect($attempt, $fetch, $pageLimit, $pageSize);
        } catch (\Throwable $e) {
            throw new RuntimeException('Offline evidence integration failed closed.', 0, $e);
        }

        // Deliberately do not return raw pages, secrets or a reusable client.
        return [
            'shop_id' => $scope['shop_id'],
            'attempt_id' => $scope['attempt_id'],
            'mode' => 'test',
            'audit' => $collected['audit'],
            'offline_preflight_only' => true,
            'injected_client_only' => true,
            'authenticated_retrieval_proven' => false,
            'stripe_filter_scope_proven' => false,
            'financial_settlement_verified' => false,
            'stock_release_authorized' => false,
            'stock_consumption_authorized' => false,
            'handover_authorized' => false,
            'live_payments_enabled' => false,
        ];
    }
}
