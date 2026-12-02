<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F19: deterministic fingerprint of supplied, untrusted offline evidence. */
final class RaW143StripeSealedEvidenceFingerprintPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $result = (new RaW143StripeSealedScopeConsistencyPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $pageLimit, $pageSize);
            if (($result['sealed_array_only'] ?? null) !== true
                || ($result['expected_identity_matched_database'] ?? null) !== true
                || ($result['network_requests_performed'] ?? null) !== false) {
                throw new RuntimeException('Upstream sealed preflight incomplete.');
            }

            // F16 already enforces scalar evidence fields and bounded, ordered pages.
            // A separate byte limit prevents an unexpectedly large fingerprint input.
            $payload = json_encode(['identity' => $expected, 'pages' => $pages], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (strlen($payload) > 1048576) {
                throw new RuntimeException('Fingerprint input exceeds byte limit.');
            }
            $counts = [];
            foreach (['charges', 'refunds', 'disputes'] as $kind) {
                $counts[$kind] = 0;
                foreach ($pages[$kind] as $page) {
                    $counts[$kind] += count($page['data']);
                }
            }
            $result['evidence_fingerprint_sha256'] = hash('sha256', "W143-F19:untrusted-offline-evidence:v1\n" . $payload);
            $result['evidence_fingerprint_version'] = 'w143-f19-v1';
            $result['evidence_item_counts'] = $counts;
            $result['evidence_fingerprint_untrusted'] = true;
            $result['fingerprint_proves_authenticity'] = false;
            $result['fingerprint_proves_completeness'] = false;
            $result['read_only_preflight'] = true;
            $result['network_requests_performed'] = false;
            foreach (['database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                $result[$flag] = false;
            }
            return $result;
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed evidence fingerprint preflight failed closed.');
        }
    }
}
