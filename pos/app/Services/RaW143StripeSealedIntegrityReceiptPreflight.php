<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F24: minimal offline receipt, never an authenticated Stripe attestation. */
final class RaW143StripeSealedIntegrityReceiptPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recorded, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $r = (new RaW143StripeSealedEnvelopeIntegrityGate($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recorded, $pageLimit, $pageSize);
            foreach (['sealed_envelope_integrity_gate_passed', 'snapshot_consistent',
                'recorded_fingerprint_matched', 'recorded_envelope_counts_matched',
                'expected_identity_matched_database', 'sealed_array_only', 'read_only_preflight'] as $flag) {
                if (($r[$flag] ?? null) !== true) {
                    throw new RuntimeException('Integrity prerequisite missing.');
                }
            }
            foreach (['network_requests_performed', 'database_origin_proven',
                'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized',
                'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'] as $flag) {
                if (($r[$flag] ?? null) !== false) {
                    throw new RuntimeException('Authority invariant failed.');
                }
            }
            if (($r['evidence_fingerprint_version'] ?? null) !== 'w143-f19-v1'
                || !is_string($r['evidence_fingerprint_sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $r['evidence_fingerprint_sha256'])
                || !is_array($r['evidence_item_counts'] ?? null)
                || array_keys($r['evidence_item_counts']) !== ['charges', 'refunds', 'disputes']
                || !is_array($r['audit']['blockers'] ?? null)
                || count($r['audit']['blockers']) !== 0) {
                throw new RuntimeException('Receipt prerequisite invalid.');
            }
            $counts = $r['evidence_item_counts'];
            $maxItems = $pageLimit * $pageSize;
            foreach ($counts as $count) {
                if (!is_int($count) || $count < 0 || $count > $maxItems) {
                    throw new RuntimeException('Receipt count invalid.');
                }
            }
            if (array_keys($expected) !== ['shop_id', 'attempt_id', 'payment_intent_id']
                || $expected['shop_id'] !== $shopId || $expected['attempt_id'] !== $attemptId
                || !is_string($expected['payment_intent_id'])
                || !preg_match('/^pi_[A-Za-z0-9]+$/D', $expected['payment_intent_id'])) {
                throw new RuntimeException('Receipt identity invalid.');
            }
            // Deliberately construct an allowlisted result; never return the upstream audit or secrets.
            return [
                'receipt_version' => 'w143-f24-v1',
                'identity' => ['shop_id' => $shopId, 'attempt_id' => $attemptId,
                    'payment_intent_id' => $expected['payment_intent_id']],
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $r['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $counts,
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
            throw new RuntimeException('Sealed integrity receipt preflight failed closed.');
        }
    }
}
