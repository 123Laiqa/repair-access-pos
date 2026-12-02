<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F21: compare untrusted recorded identity/counts and F19 digest; no authority. */
final class RaW143StripeSealedRecordedEnvelopePreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    /** Envelope exact order: version, sha256, identity, counts. */
    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recorded, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if (array_keys($recorded) !== ['version', 'sha256', 'identity', 'counts']
                || $recorded['version'] !== 'w143-f19-v1'
                || !is_string($recorded['sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $recorded['sha256'])
                || !is_array($recorded['identity']) || array_keys($recorded['identity']) !== ['shop_id', 'attempt_id', 'payment_intent_id']
                || !is_int($recorded['identity']['shop_id']) || !is_int($recorded['identity']['attempt_id'])
                || !is_string($recorded['identity']['payment_intent_id'])
                || !is_array($recorded['counts']) || array_keys($recorded['counts']) !== ['charges', 'refunds', 'disputes']) {
                throw new RuntimeException('Recorded envelope rejected.');
            }
            foreach ($recorded['counts'] as $count) {
                if (!is_int($count) || $count < 0 || $count > 10000) {
                    throw new RuntimeException('Recorded counts rejected.');
                }
            }
            if ($recorded['identity'] !== $expected
                || $recorded['identity']['shop_id'] !== $shopId
                || $recorded['identity']['attempt_id'] !== $attemptId) {
                throw new RuntimeException('Recorded identity mismatch.');
            }
            $result = (new RaW143StripeSealedFingerprintVerificationPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages,
                    ['version' => $recorded['version'], 'sha256' => $recorded['sha256']], $pageLimit, $pageSize);
            if (($result['sealed_array_only'] ?? null) !== true
                || ($result['network_requests_performed'] ?? null) !== false
                || !is_array($result['evidence_item_counts'] ?? null)) {
                throw new RuntimeException('Upstream envelope verification incomplete.');
            }
            $countsMatched = $recorded['counts'] === $result['evidence_item_counts'];
            $result['recorded_envelope_identity_matched'] = true;
            $result['recorded_envelope_counts_matched'] = $countsMatched;
            $result['recorded_envelope_mismatch_detected'] = !$countsMatched || ($result['fingerprint_mismatch_detected'] ?? true) !== false;
            $result['recorded_envelope_untrusted'] = true;
            $result['recorded_envelope_offline_only'] = true;
            $result['envelope_proves_authenticity'] = false;
            $result['envelope_proves_completeness'] = false;
            $result['read_only_preflight'] = true;
            $result['network_requests_performed'] = false;
            foreach (['database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                $result[$flag] = false;
            }
            return $result;
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed recorded envelope preflight failed closed.');
        }
    }
}
