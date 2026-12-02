<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F33: recorded F32 receipt is untrusted; compare to fresh offline evidence. */
final class RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedF24Receipt, array $recordedF28Receipt, array $recordedF32Receipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $keys = [
                'receipt_version',
                'integrity_gate_version',
                'identity',
                'evidence_fingerprint_version',
                'evidence_fingerprint_sha256',
                'evidence_item_counts',
                'max_items_per_kind',
                'offline_validation_integrity_checks_passed',
                'recorded_receipt_matched_fresh_offline_evidence',
                'recorded_inputs_untrusted',
                'recorded_input_bounds_validated',
                'receipt_untrusted',
                'receipt_proves_authenticity',
                'receipt_proves_completeness',
                'read_only_preflight',
                'network_requests_performed',
                'database_origin_proven',
                'authenticated_retrieval_proven',
                'stripe_filter_scope_proven',
                'financial_settlement_verified',
                'stock_release_authorized',
                'stock_consumption_authorized',
                'handover_authorized',
                'live_payments_enabled'
            ];
            if (array_keys($recordedF32Receipt) !== $keys
                || $recordedF32Receipt['receipt_version'] !== 'w143-f32-v1'
                || $recordedF32Receipt['integrity_gate_version'] !== 'w143-f31-v1'
                || $recordedF32Receipt['identity'] !== $expected
                || !is_array($recordedF32Receipt['identity'])
                || $recordedF32Receipt['evidence_fingerprint_version'] !== 'w143-f19-v1'
                || !is_string($recordedF32Receipt['evidence_fingerprint_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $recordedF32Receipt['evidence_fingerprint_sha256'])
                || !is_array($recordedF32Receipt['evidence_item_counts'])
                || array_keys($recordedF32Receipt['evidence_item_counts']) !== ['charges','refunds','disputes']
                || !is_int($recordedF32Receipt['max_items_per_kind'])
                || $recordedF32Receipt['max_items_per_kind'] !== $pageLimit * $pageSize) {
                throw new RuntimeException('Recorded F32 receipt structure rejected.');
            }
            foreach ($recordedF32Receipt['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $recordedF32Receipt['max_items_per_kind'])
                    throw new RuntimeException('Recorded F32 count rejected.');
            }
            foreach (['offline_validation_integrity_checks_passed','recorded_receipt_matched_fresh_offline_evidence','recorded_inputs_untrusted','recorded_input_bounds_validated','receipt_untrusted','read_only_preflight'] as $flag) {
                if ($recordedF32Receipt[$flag] !== true) throw new RuntimeException('Required flag rejected.');
            }
            foreach (['receipt_proves_authenticity','receipt_proves_completeness','network_requests_performed','database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) {
                if ($recordedF32Receipt[$flag] !== false) throw new RuntimeException('Authority flag rejected.');
            }
            if (!is_array($recordedEnvelope['counts'] ?? null)
                || !is_string($recordedEnvelope['sha256'] ?? null)
                || $recordedF32Receipt['evidence_item_counts'] !== $recordedEnvelope['counts']
                || !hash_equals($recordedF32Receipt['evidence_fingerprint_sha256'], $recordedEnvelope['sha256'])) {
                throw new RuntimeException('Recorded envelope mismatch.');
            }
            $fresh = (new RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedF24Receipt, $recordedF28Receipt, $pageLimit, $pageSize);
            if (array_keys($fresh) !== $keys || $fresh !== $recordedF32Receipt) {
                throw new RuntimeException('Recorded F32 receipt differs from fresh offline evidence.');
            }
            return [
                'verification_version' => 'w143-f33-v1',
                'recorded_receipt_version' => 'w143-f32-v1',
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
            throw new RuntimeException('Sealed verification integrity receipt validation integrity receipt verification preflight failed closed.');
        }
    }
}
