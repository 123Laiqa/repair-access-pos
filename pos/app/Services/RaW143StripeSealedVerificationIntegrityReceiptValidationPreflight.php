<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F29: verify an untrusted recorded F28 receipt against fresh offline evidence. */
final class RaW143StripeSealedVerificationIntegrityReceiptValidationPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedF24Receipt, array $recordedF28Receipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $keys = ['receipt_version', 'integrity_gate_version', 'identity', 'evidence_fingerprint_version', 'evidence_fingerprint_sha256', 'evidence_item_counts', 'max_items_per_kind', 'offline_integrity_checks_passed', 'receipt_untrusted', 'receipt_proves_authenticity', 'receipt_proves_completeness', 'read_only_preflight', 'network_requests_performed', 'database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven', 'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'];
            if (array_keys($recordedF28Receipt) !== $keys
                || $recordedF28Receipt['receipt_version'] !== 'w143-f28-v1'
                || $recordedF28Receipt['integrity_gate_version'] !== 'w143-f27-v1'
                || $recordedF28Receipt['evidence_fingerprint_version'] !== 'w143-f19-v1'
                || $recordedF28Receipt['identity'] !== $expected
                || !is_array($recordedF28Receipt['identity'])
                || !is_string($recordedF28Receipt['evidence_fingerprint_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $recordedF28Receipt['evidence_fingerprint_sha256'])
                || !is_array($recordedF28Receipt['evidence_item_counts'])
                || array_keys($recordedF28Receipt['evidence_item_counts']) !== ['charges','refunds','disputes']
                || !is_int($recordedF28Receipt['max_items_per_kind'])
                || $recordedF28Receipt['max_items_per_kind'] !== $pageLimit * $pageSize) {
                throw new RuntimeException('Recorded F28 receipt structure rejected.');
            }
            foreach ($recordedF28Receipt['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $recordedF28Receipt['max_items_per_kind']) {
                    throw new RuntimeException('Recorded evidence count rejected.');
                }
            }
            foreach (['offline_integrity_checks_passed', 'receipt_untrusted', 'read_only_preflight'] as $flag) {
                if ($recordedF28Receipt[$flag] !== true) throw new RuntimeException('Recorded safety flag rejected.');
            }
            foreach (['receipt_proves_authenticity', 'receipt_proves_completeness', 'network_requests_performed', 'database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven', 'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'] as $flag) {
                if ($recordedF28Receipt[$flag] !== false) throw new RuntimeException('Recorded authority flag rejected.');
            }
            if (!is_array($recordedEnvelope['counts'] ?? null)
                || !is_string($recordedEnvelope['sha256'] ?? null)
                || $recordedF28Receipt['evidence_item_counts'] !== $recordedEnvelope['counts']
                || !hash_equals($recordedF28Receipt['evidence_fingerprint_sha256'], $recordedEnvelope['sha256'])) {
                throw new RuntimeException('Recorded envelope mismatch.');
            }
            $fresh = (new RaW143StripeSealedVerificationIntegrityReceiptPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedF24Receipt, $pageLimit, $pageSize);
            if (array_keys($fresh) !== $keys
                || !hash_equals($fresh['evidence_fingerprint_sha256'], $recordedF28Receipt['evidence_fingerprint_sha256'])
                || $fresh !== $recordedF28Receipt) {
                throw new RuntimeException('Recorded F28 receipt differs from fresh offline evidence.');
            }
            return [
                'validation_version' => 'w143-f29-v1',
                'recorded_receipt_version' => 'w143-f28-v1',
                'identity' => $expected,
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $fresh['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $fresh['evidence_item_counts'],
                'max_items_per_kind' => $fresh['max_items_per_kind'],
                'recorded_receipt_matched_fresh_offline_evidence' => true,
                'recorded_receipt_untrusted' => true,
                'validation_proves_authenticity' => false,
                'validation_proves_completeness' => false,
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
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed verification integrity receipt validation preflight failed closed.');
        }
    }
}
