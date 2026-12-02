<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F35: minimal offline integrity receipt over F34. No Stripe attestation or authority. */
final class RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedF24Receipt, array $recordedF28Receipt, array $recordedF32Receipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
                throw new RuntimeException('Invalid bounds.');
            }
            $r = (new RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityGate($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedF24Receipt, $recordedF28Receipt, $recordedF32Receipt, $pageLimit, $pageSize);
            $keys = [
                'integrity_gate_version',
                'upstream_verification_version',
                'recorded_receipt_version',
                'identity',
                'evidence_fingerprint_version',
                'evidence_fingerprint_sha256',
                'evidence_item_counts',
                'max_items_per_kind',
                'verification_result_integrity_gate_passed',
                'recorded_receipt_matched_fresh_offline_evidence',
                'recorded_receipt_untrusted',
                'integrity_gate_proves_authenticity',
                'integrity_gate_proves_completeness',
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
            if (array_keys($r) !== $keys
                || $r['integrity_gate_version'] !== 'w143-f34-v1'
                || $r['upstream_verification_version'] !== 'w143-f33-v1'
                || $r['recorded_receipt_version'] !== 'w143-f32-v1'
                || !is_array($r['identity'])
                || $r['identity'] !== $expected
                || $r['evidence_fingerprint_version'] !== 'w143-f19-v1'
                || !is_string($r['evidence_fingerprint_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $r['evidence_fingerprint_sha256'])
                || !is_array($r['evidence_item_counts'])
                || array_keys($r['evidence_item_counts']) !== ['charges','refunds','disputes']
                || !is_int($r['max_items_per_kind'])
                || $r['max_items_per_kind'] !== $pageLimit * $pageSize
                || !is_string($recordedEnvelope['sha256'] ?? null)
                || !is_array($recordedEnvelope['counts'] ?? null)
                || !hash_equals($r['evidence_fingerprint_sha256'], $recordedEnvelope['sha256'])
                || $r['evidence_item_counts'] !== $recordedEnvelope['counts']) {
                throw new RuntimeException('Invalid F34 integrity result.');
            }
            foreach ($r['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $r['max_items_per_kind']) {
                    throw new RuntimeException('Invalid evidence counts.');
                }
            }
            foreach (['verification_result_integrity_gate_passed','recorded_receipt_matched_fresh_offline_evidence','recorded_receipt_untrusted','read_only_preflight'] as $flag) {
                if ($r[$flag] !== true) throw new RuntimeException('Missing required safety invariant.');
            }
            foreach (['integrity_gate_proves_authenticity','integrity_gate_proves_completeness','network_requests_performed','database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) {
                if ($r[$flag] !== false) throw new RuntimeException('Forbidden authority claim.');
            }
            return [
                'receipt_version' => 'w143-f35-v1',
                'integrity_gate_version' => 'w143-f34-v1',
                'upstream_verification_version' => 'w143-f33-v1',
                'recorded_receipt_version' => 'w143-f32-v1',
                'identity' => $expected,
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $r['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $r['evidence_item_counts'],
                'max_items_per_kind' => $r['max_items_per_kind'],
                'offline_verification_integrity_checks_passed' => true,
                'recorded_receipt_matched_fresh_offline_evidence' => true,
                'recorded_receipt_untrusted' => true,
                'receipt_untrusted' => true,
                'receipt_proves_authenticity' => false,
                'receipt_proves_completeness' => false,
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
            throw new RuntimeException('Sealed verification integrity receipt validation integrity receipt verification result integrity receipt preflight failed closed.');
        }
    }
}
