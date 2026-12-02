<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F22: bounded recorded-envelope validation; offline, read-only, no authority. */
final class RaW143StripeSealedRecordedEnvelopeHardeningPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recorded, int $pageLimit = 20, int $pageSize = 100): array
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
            if (array_keys($recorded) !== ['version', 'sha256', 'identity', 'counts']
                || ($recorded['version'] ?? null) !== 'w143-f19-v1'
                || !is_string($recorded['sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $recorded['sha256'])
                || !is_array($recorded['identity'] ?? null)
                || array_keys($recorded['identity']) !== ['shop_id', 'attempt_id', 'payment_intent_id']
                || $recorded['identity'] !== $expected
                || !is_array($recorded['counts'] ?? null)
                || array_keys($recorded['counts']) !== ['charges', 'refunds', 'disputes']) {
                throw new RuntimeException('Invalid recorded envelope.');
            }
            $maxItems = $pageLimit * $pageSize;
            foreach ($recorded['counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > $maxItems) {
                    throw new RuntimeException('Recorded count exceeds pagination bounds.');
                }
            }
            $result = (new RaW143StripeSealedRecordedEnvelopePreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recorded, $pageLimit, $pageSize);
            if (($result['sealed_array_only'] ?? null) !== true
                || ($result['expected_identity_matched_database'] ?? null) !== true
                || ($result['recorded_envelope_identity_matched'] ?? null) !== true
                || ($result['network_requests_performed'] ?? null) !== false
                || ($result['read_only_preflight'] ?? null) !== true) {
                throw new RuntimeException('Upstream verification incomplete.');
            }
            $result['recorded_envelope_bounds_validated'] = true;
            $result['recorded_envelope_max_items_per_kind'] = $maxItems;
            $result['recorded_envelope_hardening_offline_only'] = true;
            $result['recorded_envelope_hardening_untrusted'] = true;
            $result['hardening_proves_authenticity'] = false;
            $result['hardening_proves_completeness'] = false;
            $result['read_only_preflight'] = true;
            $result['network_requests_performed'] = false;
            foreach (['database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                $result[$flag] = false;
            }
            return $result;
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed recorded envelope hardening preflight failed closed.');
        }
    }
}
