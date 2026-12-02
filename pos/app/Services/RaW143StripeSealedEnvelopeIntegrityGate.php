<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F23: fail-closed consistency gate for untrusted, sealed offline evidence. */
final class RaW143StripeSealedEnvelopeIntegrityGate
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recorded, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            $result = (new RaW143StripeSealedRecordedEnvelopeHardeningPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recorded, $pageLimit, $pageSize);

            foreach (['sealed_array_only', 'expected_identity_matched_database',
                'recorded_envelope_identity_matched', 'recorded_envelope_bounds_validated',
                'recorded_envelope_counts_matched', 'recorded_fingerprint_matched',
                'snapshot_consistent', 'read_only_preflight'] as $flag) {
                if (($result[$flag] ?? null) !== true) {
                    throw new RuntimeException('Offline consistency check failed.');
                }
            }
            foreach (['recorded_envelope_mismatch_detected', 'fingerprint_mismatch_detected',
                'network_requests_performed', 'database_origin_proven', 'authenticated_retrieval_proven',
                'stripe_filter_scope_proven', 'financial_settlement_verified', 'stock_release_authorized',
                'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'] as $flag) {
                if (($result[$flag] ?? null) !== false) {
                    throw new RuntimeException('Offline authority or mismatch invariant failed.');
                }
            }
            if (!is_array($result['audit'] ?? null)
                || !is_array($result['audit']['blockers'] ?? null)
                || count($result['audit']['blockers']) !== 0
                || ($result['evidence_fingerprint_version'] ?? null) !== 'w143-f19-v1'
                || !is_string($result['evidence_fingerprint_sha256'] ?? null)
                || !preg_match('/^[a-f0-9]{64}$/D', $result['evidence_fingerprint_sha256'])) {
                throw new RuntimeException('Offline audit failed.');
            }

            $result['sealed_envelope_integrity_gate_passed'] = true;
            $result['integrity_gate_offline_only'] = true;
            $result['integrity_gate_supplied_evidence_untrusted'] = true;
            $result['integrity_gate_proves_authenticity'] = false;
            $result['integrity_gate_proves_completeness'] = false;
            $result['integrity_gate_authorizes_settlement'] = false;
            $result['read_only_preflight'] = true;
            $result['network_requests_performed'] = false;
            foreach (['database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
                'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
                'handover_authorized', 'live_payments_enabled'] as $flag) {
                $result[$flag] = false;
            }
            return $result;
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed envelope integrity gate failed closed.');
        }
    }
}
