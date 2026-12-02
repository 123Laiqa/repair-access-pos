<?php
namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F10: scoped test credential composition, read-only and offline. */
final class RaW143StripeCredentialBoundaryIntegration
{
    public function __construct(private ConnectionInterface $connection) {}

    public function evaluate(int $shopId, int $attemptId, callable $decrypt, callable $buildClient, int $pageLimit = 20, int $pageSize = 100): array
    {
        if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new RuntimeException('Invalid credential boundary request.');
        }
        $adapter = new RaW143StripeDatabaseReadAdapter($this->connection);
        $makeClient = static function (int $scopedShop, string $mode) use ($adapter, $shopId, $decrypt, $buildClient): object {
            if ($scopedShop !== $shopId || $mode !== 'test') {
                throw new RuntimeException('Credential boundary scope rejected.');
            }
            $settings = $adapter->loadSettings($scopedShop, $mode);
            if (!is_array($settings)) {
                throw new RuntimeException('Credential boundary settings unavailable.');
            }
            return (new RaW143StripeTestClientFactory())->create($scopedShop, $mode, $settings, $decrypt, $buildClient);
        };
        try {
            $result = (new RaW143StripeDatabaseBoundaryIntegration($this->connection))->evaluate(
                $shopId, $attemptId, $makeClient, $pageLimit, $pageSize
            );
        } catch (\Throwable $e) {
            // Do not chain exceptions: upstream decryptors or builders may embed credentials.
            throw new RuntimeException('Credential boundary integration failed closed.');
        }
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
            'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
            'handover_authorized','live_payments_enabled'] as $key) {
            $result[$key] = false;
        }
        $result['read_only_integration'] = true;
        $result['credential_boundary_test_only'] = true;
        return $result;
    }
}
