<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F39: strict offline verification of an untrusted recorded F38 receipt. */
final class RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptVerificationResultIntegrityReceiptVerificationPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedF24Receipt, array $recordedF28Receipt, array $recordedF32Receipt, array $recordedF35Receipt, array $recordedF38Receipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100 || $pageLimit > intdiv(10000, $pageSize)) {
                throw new RuntimeException('Invalid bounds.');
            }
            $keys = ['receipt_version','integrity_gate_version','upstream_verification_version','recorded_receipt_version','identity','evidence_fingerprint_version','evidence_fingerprint_sha256','evidence_item_counts','max_items_per_kind','offline_verification_integrity_checks_passed','recorded_receipt_matched_fresh_offline_evidence','recorded_receipt_untrusted','receipt_untrusted','receipt_proves_authenticity','receipt_proves_completeness','read_only_preflight','network_requests_performed','database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'];
            if (array_keys($recordedF38Receipt) !== $keys
                || $recordedF38Receipt['receipt_version'] !== 'w143-f38-v1'
                || $recordedF38Receipt['integrity_gate_version'] !== 'w143-f37-v1'
                || $recordedF38Receipt['upstream_verification_version'] !== 'w143-f36-v1'
                || $recordedF38Receipt['recorded_receipt_version'] !== 'w143-f35-v1'
                || !is_array($recordedF38Receipt['identity'])
                || $recordedF38Receipt['identity'] !== $expected
                || $recordedF38Receipt['evidence_fingerprint_version'] !== 'w143-f19-v1'
                || !is_string($recordedF38Receipt['evidence_fingerprint_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $recordedF38Receipt['evidence_fingerprint_sha256'])
                || !is_array($recordedF38Receipt['evidence_item_counts'])
                || array_keys($recordedF38Receipt['evidence_item_counts']) !== ['charges','refunds','disputes']
                || !is_int($recordedF38Receipt['max_items_per_kind'])
                || $recordedF38Receipt['max_items_per_kind'] !== $pageLimit * $pageSize) {
                throw new RuntimeException('Recorded F38 receipt rejected.');
            }
            foreach ($recordedF38Receipt['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $recordedF38Receipt['max_items_per_kind']) {
                    throw new RuntimeException('Invalid count.');
                }
            }
            foreach (['offline_verification_integrity_checks_passed','recorded_receipt_matched_fresh_offline_evidence','recorded_receipt_untrusted','receipt_untrusted','read_only_preflight'] as $flag) {
                if ($recordedF38Receipt[$flag] !== true) throw new RuntimeException('Missing safety invariant.');
            }
            foreach (['receipt_proves_authenticity','receipt_proves_completeness','network_requests_performed','database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) {
                if ($recordedF38Receipt[$flag] !== false) throw new RuntimeException('Forbidden authority claim.');
            }
            if (!is_string($recordedEnvelope['sha256'] ?? null)
                || !is_array($recordedEnvelope['counts'] ?? null)
                || !hash_equals($recordedF38Receipt['evidence_fingerprint_sha256'], $recordedEnvelope['sha256'])
                || $recordedF38Receipt['evidence_item_counts'] !== $recordedEnvelope['counts']) {
                throw new RuntimeException('Recorded envelope mismatch.');
            }
            $fresh = (new RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptVerificationResultIntegrityReceiptPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedF24Receipt, $recordedF28Receipt, $recordedF32Receipt, $recordedF35Receipt, $pageLimit, $pageSize);
            if (array_keys($fresh) !== $keys || $fresh !== $recordedF38Receipt) {
                throw new RuntimeException('Recorded F38 receipt differs from fresh offline evidence.');
            }
            return [
                'verification_version' => 'w143-f39-v1',
                'recorded_receipt_version' => 'w143-f38-v1',
                'identity' => $expected,
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $fresh['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $fresh['evidence_item_counts'],
                'max_items_per_kind' => $fresh['max_items_per_kind'],
                'recorded_receipt_matched_fresh_offline_evidence' => true,
                'recorded_receipt_untrusted' => true,
                'verification_proves_authenticity' => false,
                'verification_proves_completeness' => false,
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
            throw new RuntimeException('Sealed verification result integrity receipt verification preflight failed closed.');
        }
    }
}
