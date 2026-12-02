<?php
namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;
use Stripe\StripeClient;

/** W143-F11: offline SDK construction preflight only; never calls Stripe endpoints. */
final class RaW143StripeSdkConstructionBoundary
{
    public function __construct(private ConnectionInterface $connection) {}

    public function inspect(int $shopId, int $attemptId, callable $decrypt): array
    {
        if ($shopId < 1 || $attemptId < 1) {
            throw new RuntimeException('Invalid SDK construction preflight request.');
        }
        try {
            $adapter = new RaW143StripeDatabaseReadAdapter($this->connection);
            $attempt = $adapter->loadAttempt($shopId, $attemptId);
            if (!is_array($attempt)) {
                throw new RuntimeException('Attempt unavailable.');
            }
            $settings = $adapter->loadSettings($shopId, 'test');
            if (!is_array($settings)) {
                throw new RuntimeException('Settings unavailable.');
            }
            (new RaW143StripeShopScopeGate())->validate($shopId, $attemptId, $attempt, $settings);
            // StripeClient construction is local: no API request or credential authentication.
            $client = (new RaW143StripeTestClientFactory())->create(
                $shopId, 'test', $settings, $decrypt,
                static fn(string $secret): StripeClient => new StripeClient($secret)
            );
            if (!$client instanceof StripeClient) {
                throw new RuntimeException('Unexpected Stripe client type.');
            }
            unset($client, $settings, $attempt);
        } catch (\Throwable $e) {
            // Never chain credential-bearing exceptions into public error paths.
            throw new RuntimeException('SDK construction preflight failed closed.');
        }
        return [
            'shop_id' => $shopId,
            'attempt_id' => $attemptId,
            'mode' => 'test',
            'sdk_client_constructed_locally' => true,
            'read_only_preflight' => true,
            'network_requests_performed' => false,
            'database_origin_proven' => false,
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
