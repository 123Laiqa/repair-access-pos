<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F31: strict read-only integrity gate over F30 output; not a Stripe attestation. */
final class RaW143StripeSealedVerificationIntegrityReceiptValidationResultIntegrityGate
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedF24Receipt, array $recordedF28Receipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $r = (new RaW143StripeSealedVerificationIntegrityReceiptValidationHardeningPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedF24Receipt, $recordedF28Receipt, $pageLimit, $pageSize);
            $keys = [
                'hardening_version','upstream_validation_version','identity','evidence_fingerprint_version',
                'evidence_fingerprint_sha256','evidence_item_counts','max_items_per_kind',
                'recorded_receipt_matched_fresh_offline_evidence','recorded_inputs_untrusted',
                'recorded_input_bounds_validated','hardening_proves_authenticity','hardening_proves_completeness',
                'read_only_preflight','network_requests_performed','database_origin_proven',
                'authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified',
                'stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'
            ];
            if (array_keys($r) !== $keys
                || $r['hardening_version'] !== 'w143-f30-v1'
                || $r['upstream_validation_version'] !== 'w143-f29-v1'
                || $r['identity'] !== $expected
                || $r['evidence_fingerprint_version'] !== 'w143-f19-v1'
                || !is_string($r['evidence_fingerprint_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $r['evidence_fingerprint_sha256'])
                || !is_array($r['evidence_item_counts'])
                || array_keys($r['evidence_item_counts']) !== ['charges','refunds','disputes']
                || !is_int($r['max_items_per_kind'])
                || $r['max_items_per_kind'] !== $pageLimit * $pageSize
                || !is_array($recordedEnvelope['counts'] ?? null)
                || !is_string($recordedEnvelope['sha256'] ?? null)
                || !hash_equals($r['evidence_fingerprint_sha256'], $recordedEnvelope['sha256'])
                || $r['evidence_item_counts'] !== $recordedEnvelope['counts']) {
                throw new RuntimeException('Invalid hardened validation result.');
            }
            foreach ($r['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $r['max_items_per_kind']) {
                    throw new RuntimeException('Invalid evidence count.');
                }
            }
            foreach (['recorded_receipt_matched_fresh_offline_evidence','recorded_inputs_untrusted',
                'recorded_input_bounds_validated','read_only_preflight'] as $flag) {
                if ($r[$flag] !== true) throw new RuntimeException('Required safety invariant missing.');
            }
            foreach (['hardening_proves_authenticity','hardening_proves_completeness',
                'network_requests_performed','database_origin_proven','authenticated_retrieval_proven',
                'stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized',
                'stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) {
                if ($r[$flag] !== false) throw new RuntimeException('Forbidden authority claim.');
            }
            // Strict allowlist: no pages, secrets, upstream audits or authority claims.
            return [
                'integrity_gate_version' => 'w143-f31-v1',
                'upstream_hardening_version' => 'w143-f30-v1',
                'identity' => $expected,
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $r['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $r['evidence_item_counts'],
                'max_items_per_kind' => $r['max_items_per_kind'],
                'hardened_validation_result_integrity_gate_passed' => true,
                'recorded_receipt_matched_fresh_offline_evidence' => true,
                'recorded_inputs_untrusted' => true,
                'recorded_input_bounds_validated' => true,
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
            throw new RuntimeException('Sealed verification integrity receipt validation result integrity gate failed closed.');
        }
    }
}
