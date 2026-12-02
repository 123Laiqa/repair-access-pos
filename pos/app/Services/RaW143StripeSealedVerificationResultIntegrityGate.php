<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F27: fail-closed, offline-only integrity gate over the F26 result. */
final class RaW143StripeSealedVerificationResultIntegrityGate
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedReceipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
                throw new RuntimeException('Invalid bounds.');
            }
            if (array_keys($expected) !== ['shop_id', 'attempt_id', 'payment_intent_id']
                || !is_int($expected['shop_id']) || $expected['shop_id'] !== $shopId
                || !is_int($expected['attempt_id']) || $expected['attempt_id'] !== $attemptId
                || !is_string($expected['payment_intent_id'])
                || !preg_match('/^pi_[A-Za-z0-9]+$/D', $expected['payment_intent_id'])) {
                throw new RuntimeException('Invalid identity.');
            }
            $r = (new RaW143StripeSealedIntegrityReceiptVerificationHardeningPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedReceipt, $pageLimit, $pageSize);
            $keys = ['hardening_version', 'identity', 'evidence_fingerprint_version', 'evidence_fingerprint_sha256',
                'evidence_item_counts', 'receipt_and_envelope_matched_fresh_offline_evidence', 'recorded_inputs_untrusted',
                'recorded_input_bounds_validated', 'max_items_per_kind', 'hardening_proves_authenticity',
                'hardening_proves_completeness', 'read_only_preflight', 'network_requests_performed',
                'database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'];
            if (array_keys($r) !== $keys || ($r['hardening_version'] ?? null) !== 'w143-f26-v1'
                || ($r['identity'] ?? null) !== $expected
                || ($r['evidence_fingerprint_version'] ?? null) !== 'w143-f19-v1'
                || !is_string($r['evidence_fingerprint_sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $r['evidence_fingerprint_sha256'])
                || !is_array($r['evidence_item_counts'] ?? null)
                || array_keys($r['evidence_item_counts']) !== ['charges', 'refunds', 'disputes']
                || ($r['max_items_per_kind'] ?? null) !== $pageLimit * $pageSize) {
                throw new RuntimeException('Result structure invalid.');
            }
            if (!is_array($recordedEnvelope['counts'] ?? null)
                || !is_string($recordedEnvelope['sha256'] ?? null)
                || $r['evidence_item_counts'] !== $recordedEnvelope['counts']
                || !hash_equals($r['evidence_fingerprint_sha256'], $recordedEnvelope['sha256'])) {
                throw new RuntimeException('Result/envelope mismatch.');
            }
            foreach ($r['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $r['max_items_per_kind']) {
                    throw new RuntimeException('Invalid evidence count.');
                }
            }
            foreach (['receipt_and_envelope_matched_fresh_offline_evidence', 'recorded_inputs_untrusted',
                'recorded_input_bounds_validated', 'read_only_preflight'] as $flag) {
                if (($r[$flag] ?? null) !== true) {
                    throw new RuntimeException('Required invariant missing.');
                }
            }
            foreach (['hardening_proves_authenticity', 'hardening_proves_completeness', 'network_requests_performed',
                'database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                if (($r[$flag] ?? null) !== false) {
                    throw new RuntimeException('Forbidden authority invariant.');
                }
            }
            return [
                'integrity_gate_version' => 'w143-f27-v1',
                'upstream_hardening_version' => 'w143-f26-v1',
                'identity' => $expected,
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $r['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $r['evidence_item_counts'],
                'max_items_per_kind' => $r['max_items_per_kind'],
                'sealed_verification_result_integrity_gate_passed' => true,
                'fresh_offline_evidence_matched' => true,
                'supplied_evidence_untrusted' => true,
                'integrity_gate_proves_authenticity' => false,
                'integrity_gate_proves_completeness' => false,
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
            throw new RuntimeException('Sealed verification result integrity gate failed closed.');
        }
    }
}
