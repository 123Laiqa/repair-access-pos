<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F26: bounded, fail-closed offline receipt/envelope verification; no authority. */
final class RaW143StripeSealedIntegrityReceiptVerificationHardeningPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    private function assertScalarTree(array $value, int $depth, int &$remaining): void
    {
        if ($depth > 8) {
            throw new RuntimeException('Recorded nesting too deep.');
        }
        foreach ($value as $item) {
            if (--$remaining < 0) {
                throw new RuntimeException('Recorded input too complex.');
            }
            if (is_array($item)) {
                $this->assertScalarTree($item, $depth + 1, $remaining);
            } elseif (!is_null($item) && !is_bool($item) && !is_int($item) && !is_string($item)) {
                throw new RuntimeException('Recorded non-scalar rejected.');
            }
        }
    }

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
                throw new RuntimeException('Invalid expected identity.');
            }
            if (array_keys($recordedEnvelope) !== ['version', 'sha256', 'identity', 'counts']
                || ($recordedEnvelope['version'] ?? null) !== 'w143-f19-v1'
                || !is_string($recordedEnvelope['sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $recordedEnvelope['sha256'])
                || !is_array($recordedEnvelope['identity'] ?? null)
                || $recordedEnvelope['identity'] !== $expected
                || !is_array($recordedEnvelope['counts'] ?? null)
                || array_keys($recordedEnvelope['counts']) !== ['charges', 'refunds', 'disputes']) {
                throw new RuntimeException('Invalid recorded envelope.');
            }
            if (!is_array($recordedReceipt['identity'] ?? null)
                || !is_array($recordedReceipt['evidence_item_counts'] ?? null)
                || !is_string($recordedReceipt['evidence_fingerprint_sha256'] ?? null)
                || !is_string($recordedReceipt['evidence_fingerprint_version'] ?? null)
                || $recordedReceipt['identity'] !== $expected
                || $recordedReceipt['identity'] !== $recordedEnvelope['identity']
                || $recordedReceipt['evidence_fingerprint_version'] !== $recordedEnvelope['version']
                || !hash_equals($recordedEnvelope['sha256'], $recordedReceipt['evidence_fingerprint_sha256'])
                || $recordedReceipt['evidence_item_counts'] !== $recordedEnvelope['counts']) {
                throw new RuntimeException('Receipt/envelope mismatch.');
            }
            $maxItems = $pageLimit * $pageSize;
            foreach ($recordedEnvelope['counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $maxItems) {
                    throw new RuntimeException('Count exceeds pagination bounds.');
                }
            }
            // Reject objects and resources before JSON serialization (including JsonSerializable objects).
            $remaining = 512;
            $this->assertScalarTree($recordedEnvelope, 0, $remaining);
            $this->assertScalarTree($recordedReceipt, 0, $remaining);
            $encoded = json_encode(['envelope' => $recordedEnvelope, 'receipt' => $recordedReceipt], JSON_THROW_ON_ERROR);
            if (strlen($encoded) > 16384) {
                throw new RuntimeException('Recorded input too large.');
            }
            $verified = (new RaW143StripeSealedIntegrityReceiptVerificationPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedReceipt, $pageLimit, $pageSize);
            if (($verified['recorded_receipt_matched_fresh_offline_evidence'] ?? null) !== true
                || ($verified['recorded_receipt_untrusted'] ?? null) !== true
                || ($verified['read_only_preflight'] ?? null) !== true
                || ($verified['network_requests_performed'] ?? null) !== false
                || ($verified['identity'] ?? null) !== $expected
                || ($verified['evidence_item_counts'] ?? null) !== $recordedEnvelope['counts']
                || ($verified['evidence_fingerprint_sha256'] ?? null) !== $recordedEnvelope['sha256']) {
                throw new RuntimeException('Fresh verification invariant failed.');
            }
            foreach (['verification_proves_authenticity', 'verification_proves_completeness',
                'database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                if (($verified[$flag] ?? null) !== false) {
                    throw new RuntimeException('Authority invariant failed.');
                }
            }
            // Strict allowlist: no upstream audit, raw pages, credentials, or network client.
            return [
                'hardening_version' => 'w143-f26-v1',
                'identity' => $expected,
                'evidence_fingerprint_version' => 'w143-f19-v1',
                'evidence_fingerprint_sha256' => $recordedEnvelope['sha256'],
                'evidence_item_counts' => $recordedEnvelope['counts'],
                'receipt_and_envelope_matched_fresh_offline_evidence' => true,
                'recorded_inputs_untrusted' => true,
                'recorded_input_bounds_validated' => true,
                'max_items_per_kind' => $maxItems,
                'hardening_proves_authenticity' => false,
                'hardening_proves_completeness' => false,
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
            throw new RuntimeException('Sealed integrity receipt verification hardening preflight failed closed.');
        }
    }
}
