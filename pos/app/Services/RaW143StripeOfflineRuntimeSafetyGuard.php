<?php
namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** Explicit test-only runtime gate. Does not confer Stripe/payment authority. */
final class RaW143StripeOfflineRuntimeSafetyGuard
{
    public function assertSafe(ConnectionInterface $connection, string $environment, array $configuration): void
    {
        try {
            if ($environment !== 'testing'
                || $connection->getDriverName() !== 'sqlite'
                || $connection->getDatabaseName() !== ':memory:'
                || $connection->getConfig('database') !== ':memory:'
                || $connection->getConfig('driver') !== 'sqlite'
                || ($connection->getConfig('url') !== null && $connection->getConfig('url') !== '')
                || array_keys($configuration) !== ['cache_store', 'session_driver', 'queue_connection', 'network_enabled', 'live_payments_enabled', 'w84_handover_enabled']
                || $configuration['cache_store'] !== 'array'
                || $configuration['session_driver'] !== 'array'
                || $configuration['queue_connection'] !== 'sync'
                || $configuration['network_enabled'] !== false
                || $configuration['live_payments_enabled'] !== false
                || $configuration['w84_handover_enabled'] !== false) {
                throw new RuntimeException('Unsafe runtime.');
            }
        } catch (\Throwable $e) {
            throw new RuntimeException('W143-F41 offline runtime safety guard failed closed.');
        }
    }
}
