<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F25: strict equality of untrusted recorded F24 receipt and fresh offline F24 receipt. */
final class RaW143StripeSealedIntegrityReceiptVerificationPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedReceipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $keys = ['receipt_version', 'identity', 'evidence_fingerprint_version', 'evidence_fingerprint_sha256',
                'evidence_item_counts', 'offline_integrity_checks_passed', 'receipt_untrusted', 'receipt_proves_authenticity',
                'receipt_proves_completeness', 'read_only_preflight', 'network_requests_performed', 'database_origin_proven',
                'authenticated_retrieval_proven', 'stripe_filter_scope_proven', 'financial_settlement_verified',
                'stock_release_authorized', 'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'];
            if (array_keys($recordedReceipt) !== $keys
                || ($recordedReceipt['receipt_version'] ?? null) !== 'w143-f24-v1'
                || !is_array($recordedReceipt['identity'] ?? null)
                || array_keys($recordedReceipt['identity']) !== ['shop_id', 'attempt_id', 'payment_intent_id']
                || !is_int($recordedReceipt['identity']['shop_id'])
                || !is_int($recordedReceipt['identity']['attempt_id'])
                || !is_string($recordedReceipt['identity']['payment_intent_id'])
                || !preg_match('/^pi_[A-Za-z0-9]+$/D', $recordedReceipt['identity']['payment_intent_id'])
                || ($recordedReceipt['evidence_fingerprint_version'] ?? null) !== 'w143-f19-v1'
                || !is_string($recordedReceipt['evidence_fingerprint_sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $recordedReceipt['evidence_fingerprint_sha256'])
                || !is_array($recordedReceipt['evidence_item_counts'] ?? null)
                || array_keys($recordedReceipt['evidence_item_counts']) !== ['charges', 'refunds', 'disputes']) {
                throw new RuntimeException('Recorded receipt shape rejected.');
            }
            foreach ($recordedReceipt['evidence_item_counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > 10000) {
                    throw new RuntimeException('Recorded receipt counts rejected.');
                }
            }
            foreach (['offline_integrity_checks_passed', 'receipt_untrusted', 'read_only_preflight'] as $flag) {
                if ($recordedReceipt[$flag] !== true) {
                    throw new RuntimeException('Recorded receipt safety invariant rejected.');
                }
            }
            foreach (['receipt_proves_authenticity', 'receipt_proves_completeness', 'network_requests_performed',
                'database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                if ($recordedReceipt[$flag] !== false) {
                    throw new RuntimeException('Recorded receipt authority invariant rejected.');
                }
            }
            if ($recordedReceipt['identity'] !== $expected
                || $recordedReceipt['identity']['shop_id'] !== $shopId
                || $recordedReceipt['identity']['attempt_id'] !== $attemptId) {
                throw new RuntimeException('Recorded receipt identity rejected.');
            }
            $fresh = (new RaW143StripeSealedIntegrityReceiptPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $pageLimit, $pageSize);
            if (array_keys($fresh) !== $keys
                || !hash_equals($fresh['evidence_fingerprint_sha256'], $recordedReceipt['evidence_fingerprint_sha256'])
                || $fresh !== $recordedReceipt) {
                throw new RuntimeException('Recorded receipt does not match fresh offline evidence.');
            }
            // Return a fixed allowlist; no raw evidence, audit, credentials or upstream response.
            return [
                'verification_version' => 'w143-f25-v1',
                'receipt_version' => 'w143-f24-v1',
                'identity' => $fresh['identity'],
                'evidence_fingerprint_version' => $fresh['evidence_fingerprint_version'],
                'evidence_fingerprint_sha256' => $fresh['evidence_fingerprint_sha256'],
                'evidence_item_counts' => $fresh['evidence_item_counts'],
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
            throw new RuntimeException('Sealed integrity receipt verification preflight failed closed.');
        }
    }
}
