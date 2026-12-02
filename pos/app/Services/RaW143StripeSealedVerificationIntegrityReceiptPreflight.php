<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F28: minimal offline integrity receipt from the F27 gate; never a Stripe attestation. */
final class RaW143StripeSealedVerificationIntegrityReceiptPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedReceipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $r = (new RaW143StripeSealedVerificationResultIntegrityGate($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedReceipt, $pageLimit, $pageSize);
            $keys = ['integrity_gate_version', 'upstream_hardening_version', 'identity',
                'evidence_fingerprint_version', 'evidence_fingerprint_sha256', 'evidence_item_counts',
                'max_items_per_kind', 'sealed_verification_result_integrity_gate_passed',
                'fresh_offline_evidence_matched', 'supplied_evidence_untrusted',
                'integrity_gate_proves_authenticity', 'integrity_gate_proves_completeness',
                'read_only_preflight', 'network_requests_performed', 'database_origin_proven',
                'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized',
                'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'];
            if (array_keys($r) !== $keys
                || $r['integrity_gate_version'] !== 'w143-f27-v1'
                || $r['upstream_hardening_version'] !== 'w143-f26-v1'
                || $r['identity'] !== $expected
                || $r['evidence_fingerprint_version'] !== 'w143-f19-v1'
                || !is_string($r['evidence_fingerprint_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $r['evidence_fingerprint_sha256'])
                || !is_array($r['evidence_item_counts'])
                || array_keys($r['evidence_item_counts']) !== ['charges', 'refunds', 'disputes']
                || $r['max_items_per_kind'] !== $pageLimit * $pageSize) {
                throw new RuntimeException('Invalid integrity result.');
            }
            foreach ($r['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $r['max_items_per_kind']) {
                    throw new RuntimeException('Invalid evidence counts.');
                }
            }
            foreach (['sealed_verification_result_integrity_gate_passed', 'fresh_offline_evidence_matched',
                'supplied_evidence_untrusted', 'read_only_preflight'] as $flag) {
                if ($r[$flag] !== true) { throw new RuntimeException('Integrity prerequisite missing.'); }
            }
            foreach (['integrity_gate_proves_authenticity', 'integrity_gate_proves_completeness',
                'network_requests_performed', 'database_origin_proven', 'authenticated_retrieval_proven',
                'stripe_filter_scope_proven', 'financial_settlement_verified', 'stock_release_authorized',
                'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'] as $flag) {
                if ($r[$flag] !== false) { throw new RuntimeException('Forbidden authority claim.'); }
            }
            // Deliberately allowlisted: never expose pages, upstream audits or decrypted secrets.
            return [
                'receipt_version' => 'w143-f28-v1',
                'integrity_gate_version' => 'w143-f27-v1',
                'identity' => $expected,
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $r['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $r['evidence_item_counts'],
                'max_items_per_kind' => $r['max_items_per_kind'],
                'offline_integrity_checks_passed' => true,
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
            throw new RuntimeException('Sealed verification integrity receipt preflight failed closed.');
        }
    }
}
