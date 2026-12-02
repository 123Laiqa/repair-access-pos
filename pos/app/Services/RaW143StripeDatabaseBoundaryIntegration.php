<?php
namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F8: read-only composition; injected client factory, no credentials or network setup. */
final class RaW143StripeDatabaseBoundaryIntegration
{
    public function __construct(private ConnectionInterface $connection) {}

    public function evaluate(
        int $shopId,
        int $attemptId,
        callable $makeClient,
        int $pageLimit = 20,
        int $pageSize = 100
    ): array {
        if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new RuntimeException('Invalid database boundary request.');
        }
        $adapter = new RaW143StripeDatabaseReadAdapter($this->connection);
        try {
            $result = (new RaW143StripeReadBoundary())->evaluate(
                $shopId,
                $attemptId,
                fn(int $shop, int $id): ?array => $adapter->loadAttempt($shop, $id),
                fn(int $shop, string $mode): ?array => $adapter->loadSettings($shop, $mode),
                $makeClient,
                $pageLimit,
                $pageSize
            );
        } catch (\Throwable $e) {
            throw new RuntimeException('Database boundary integration failed closed.', 0, $e);
        }
        // Connection is injected; its origin and authentication are not independently attested.
        $result['database_origin_proven'] = false;
        $result['authenticated_retrieval_proven'] = false;
        $result['stripe_filter_scope_proven'] = false;
        $result['financial_settlement_verified'] = false;
        $result['stock_release_authorized'] = false;
        $result['stock_consumption_authorized'] = false;
        $result['handover_authorized'] = false;
        $result['live_payments_enabled'] = false;
        $result['read_only_integration'] = true;
        return $result;
    }
}
