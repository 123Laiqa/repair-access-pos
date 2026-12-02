<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F17: read-only credential preflight plus supplied, sealed offline evidence. */
final class RaW143StripeSealedCredentialPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $pages, int $pageLimit = 20, int $pageSize = 100): array
    {
        if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new RuntimeException('Sealed credential preflight request rejected.');
        }
        try {
            $credential = (new RaW143StripeLaravelCryptPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId);
            if (($credential['sdk_client_constructed_locally'] ?? false) !== true
                || ($credential['network_requests_performed'] ?? true) !== false) {
                throw new RuntimeException('Credential preflight incomplete.');
            }
            $attempt = (new RaW143StripeDatabaseReadAdapter($this->connection))->loadAttempt($shopId, $attemptId);
            if (!is_array($attempt) || (string)($attempt['ra_shop_id'] ?? '') !== (string)$shopId
                || (string)($attempt['id'] ?? '') !== (string)$attemptId || ($attempt['mode'] ?? null) !== 'test') {
                throw new RuntimeException('Shop-scoped attempt unavailable.');
            }
            $audit = (new RaW143StripeSealedOfflineEvidenceBoundary())->inspect($attempt, $pages, $pageLimit, $pageSize);
            $result = [
                'shop_id' => $shopId,
                'attempt_id' => $attemptId,
                'mode' => 'test',
                'audit' => $audit,
                'snapshot_consistent' => ($audit['snapshot_consistent'] ?? false) === true,
                'sealed_array_only' => true,
                'no_client_or_callback_accepted' => true,
                'laravel_encryption_component_used' => true,
                'sdk_client_constructed_locally' => true,
                'supplied_evidence_untrusted' => true,
                'read_only_preflight' => true,
                'network_requests_performed' => false,
            ];
            foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
                'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
                'handover_authorized','live_payments_enabled'] as $flag) {
                $result[$flag] = false;
            }
            return $result;
        } catch (\Throwable $e) {
            // Never chain exceptions: cryptography and credential errors may expose secrets.
            throw new RuntimeException('Sealed credential preflight failed closed.');
        }
    }
}
