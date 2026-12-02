<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F20: compare a supplied, untrusted F19 digest against fresh offline evidence. */
final class RaW143StripeSealedFingerprintVerificationPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    /** $recorded has exactly version and sha256, both untrusted caller inputs. */
    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recorded, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if (array_keys($recorded) !== ['version', 'sha256']
                || ($recorded['version'] ?? null) !== 'w143-f19-v1'
                || !is_string($recorded['sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $recorded['sha256'])) {
                throw new RuntimeException('Recorded fingerprint rejected.');
            }

            $result = (new RaW143StripeSealedEvidenceFingerprintPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $pageLimit, $pageSize);
            if (($result['evidence_fingerprint_version'] ?? null) !== $recorded['version']
                || !is_string($result['evidence_fingerprint_sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $result['evidence_fingerprint_sha256'])
                || ($result['sealed_array_only'] ?? null) !== true
                || ($result['network_requests_performed'] ?? null) !== false) {
                throw new RuntimeException('Fresh fingerprint preflight incomplete.');
            }

            $matched = hash_equals($recorded['sha256'], $result['evidence_fingerprint_sha256']);
            $result['recorded_fingerprint_matched'] = $matched;
            $result['fingerprint_mismatch_detected'] = !$matched;
            $result['recorded_fingerprint_untrusted'] = true;
            $result['fingerprint_comparison_offline_only'] = true;
            $result['fingerprint_match_proves_authenticity'] = false;
            $result['fingerprint_match_proves_completeness'] = false;
            $result['fingerprint_match_authorizes_settlement'] = false;
            $result['read_only_preflight'] = true;
            $result['network_requests_performed'] = false;
            foreach (['database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                $result[$flag] = false;
            }
            return $result;
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed fingerprint verification preflight failed closed.');
        }
    }
}
