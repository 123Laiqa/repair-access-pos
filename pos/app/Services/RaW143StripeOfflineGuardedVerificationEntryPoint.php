<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Config\Repository;
use RuntimeException;

/** W143-F42: guarded opt-in entry point; does not modify or secure direct F40 calls. */
final class RaW143StripeOfflineGuardedVerificationEntryPoint
{
    public function __construct(
        private ConnectionInterface $connection,
        private Encrypter $encrypter,
        private Application $application,
        private Repository $config
    ) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages,
        array $recordedEnvelope, array $recordedF24Receipt, array $recordedF28Receipt,
        array $recordedF32Receipt, array $recordedF35Receipt, array $recordedF38Receipt,
        int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $settings = [
                'cache_store' => $this->config->get('cache.default'),
                'session_driver' => $this->config->get('session.driver'),
                'queue_connection' => $this->config->get('queue.default'),
                'network_enabled' => $this->config->get('ra_w143.network_enabled'),
                'live_payments_enabled' => $this->config->get('ra_w143.live_payments_enabled'),
                'w84_handover_enabled' => $this->config->get('ra_w143.w84_handover_enabled'),
            ];
            (new RaW143StripeOfflineRuntimeSafetyGuard())->assertSafe(
                $this->connection, $this->application->environment(), $settings
            );
            return (new RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptVerificationResultIntegrityReceiptVerificationResultIntegrityGate($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope,
                    $recordedF24Receipt, $recordedF28Receipt, $recordedF32Receipt,
                    $recordedF35Receipt, $recordedF38Receipt, $pageLimit, $pageSize);
        } catch (\Throwable $e) {
            throw new RuntimeException('W143-F42 guarded offline verification failed closed.');
        }
    }
}
