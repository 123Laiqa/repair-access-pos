<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F30: bounded offline validation of recorded F28 receipt, never authorization. */
final class RaW143StripeSealedVerificationIntegrityReceiptValidationHardeningPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    private function assertScalarTree(array $input, int $depth, int &$budget): void
    {
        if ($depth > 8) throw new RuntimeException('Nesting limit.');
        foreach ($input as $item) {
            if (--$budget < 0) throw new RuntimeException('Complexity limit.');
            if (is_array($item)) $this->assertScalarTree($item, $depth + 1, $budget);
            elseif (!is_null($item) && !is_bool($item) && !is_int($item) && !is_string($item))
                throw new RuntimeException('Unsupported recorded value.');
        }
    }

    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, array $recordedEnvelope, array $recordedF24Receipt, array $recordedF28Receipt, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100)
                throw new RuntimeException('Invalid bounds.');
            if (array_keys($expected) !== ['shop_id', 'attempt_id', 'payment_intent_id']
                || !is_int($expected['shop_id']) || $expected['shop_id'] !== $shopId
                || !is_int($expected['attempt_id']) || $expected['attempt_id'] !== $attemptId
                || !is_string($expected['payment_intent_id'])
                || !preg_match('/^pi_[A-Za-z0-9]+$/D', $expected['payment_intent_id']))
                throw new RuntimeException('Invalid identity.');
            $budget = 512;
            foreach ([$recordedEnvelope, $recordedF24Receipt, $recordedF28Receipt] as $input)
                $this->assertScalarTree($input, 0, $budget);
            $json = json_encode(['envelope'=>$recordedEnvelope,'f24'=>$recordedF24Receipt,'f28'=>$recordedF28Receipt], JSON_THROW_ON_ERROR);
            if (strlen($json) > 16384) throw new RuntimeException('Recorded input size limit.');
            $r = (new RaW143StripeSealedVerificationIntegrityReceiptValidationPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $expected, $pages, $recordedEnvelope, $recordedF24Receipt, $recordedF28Receipt, $pageLimit, $pageSize);
            $keys = ['validation_version','recorded_receipt_version','identity','evidence_fingerprint_version',
                'evidence_fingerprint_sha256','evidence_item_counts','max_items_per_kind',
                'recorded_receipt_matched_fresh_offline_evidence','recorded_receipt_untrusted',
                'validation_proves_authenticity','validation_proves_completeness','read_only_preflight',
                'network_requests_performed','database_origin_proven','authenticated_retrieval_proven',
                'stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized',
                'stock_consumption_authorized','handover_authorized','live_payments_enabled'];
            if (array_keys($r) !== $keys || $r['validation_version'] !== 'w143-f29-v1'
                || $r['recorded_receipt_version'] !== 'w143-f28-v1' || $r['identity'] !== $expected
                || $r['evidence_fingerprint_version'] !== 'w143-f19-v1'
                || !is_string($r['evidence_fingerprint_sha256'])
                || !preg_match('/^[a-f0-9]{64}$/D', $r['evidence_fingerprint_sha256'])
                || !is_array($r['evidence_item_counts'])
                || array_keys($r['evidence_item_counts']) !== ['charges','refunds','disputes']
                || $r['max_items_per_kind'] !== $pageLimit * $pageSize
                || !is_string($recordedEnvelope['sha256'] ?? null)
                || !hash_equals($r['evidence_fingerprint_sha256'], $recordedEnvelope['sha256'])
                || $r['evidence_item_counts'] !== ($recordedEnvelope['counts'] ?? null))
                throw new RuntimeException('Validation result mismatch.');
            foreach ($r['evidence_item_counts'] as $count)
                if (!is_int($count) || $count < 0 || $count > $r['max_items_per_kind'])
                    throw new RuntimeException('Invalid counts.');
            foreach (['recorded_receipt_matched_fresh_offline_evidence','recorded_receipt_untrusted','read_only_preflight'] as $flag)
                if ($r[$flag] !== true) throw new RuntimeException('Safety invariant.');
            foreach (['validation_proves_authenticity','validation_proves_completeness','network_requests_performed',
                'database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
                'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
                'handover_authorized','live_payments_enabled'] as $flag)
                if ($r[$flag] !== false) throw new RuntimeException('Forbidden authority.');
            return [
                'hardening_version'=>'w143-f30-v1',
                'upstream_validation_version'=>'w143-f29-v1',
                'identity'=>$expected,
                'evidence_fingerprint_version'=>'w143-f19-v1',
                'evidence_fingerprint_sha256'=>$r['evidence_fingerprint_sha256'],
                'evidence_item_counts'=>$r['evidence_item_counts'],
                'max_items_per_kind'=>$r['max_items_per_kind'],
                'recorded_receipt_matched_fresh_offline_evidence'=>true,
                'recorded_inputs_untrusted'=>true,
                'recorded_input_bounds_validated'=>true,
                'hardening_proves_authenticity'=>false,
                'hardening_proves_completeness'=>false,
                'read_only_preflight'=>true,
                'network_requests_performed'=>false,
                'database_origin_proven'=>false,
                'authenticated_retrieval_proven'=>false,
                'stripe_filter_scope_proven'=>false,
                'financial_settlement_verified'=>false,
                'stock_release_authorized'=>false,
                'stock_consumption_authorized'=>false,
                'handover_authorized'=>false,
                'live_payments_enabled'=>false,
            ];
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed verification integrity receipt validation hardening preflight failed closed.');
        }
    }
}
