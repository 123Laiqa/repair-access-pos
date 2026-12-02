<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** W143-F18: explicit expected-identity consistency, read-only and offline. */
final class RaW143StripeSealedScopeConsistencyPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    /** $expected has exactly shop_id, attempt_id, payment_intent_id. */
    public function inspect(int $shopId, int $attemptId, array $expected, array $pages, int $pageLimit = 20, int $pageSize = 100): array
    {
        try {
            if ($shopId < 1 || $attemptId < 1 || array_keys($expected) !== ['shop_id', 'attempt_id', 'payment_intent_id']
                || !is_int($expected['shop_id']) || $expected['shop_id'] !== $shopId
                || !is_int($expected['attempt_id']) || $expected['attempt_id'] !== $attemptId
                || !is_string($expected['payment_intent_id'])
                || !preg_match('/^pi_[A-Za-z0-9]+$/D', $expected['payment_intent_id'])) {
                throw new RuntimeException('Expected identity rejected.');
            }
            $attempt = (new RaW143StripeDatabaseReadAdapter($this->connection))->loadAttempt($shopId, $attemptId);
            if (!is_array($attempt) || ($attempt['mode'] ?? null) !== 'test'
                || (string)($attempt['ra_shop_id'] ?? '') !== (string)$shopId
                || (string)($attempt['id'] ?? '') !== (string)$attemptId
                || ($attempt['stripe_payment_intent_id'] ?? null) !== $expected['payment_intent_id']) {
                throw new RuntimeException('Database identity mismatch.');
            }
            $result = (new RaW143StripeSealedCredentialPreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $pages, $pageLimit, $pageSize);
            if (($result['shop_id'] ?? null) !== $shopId || ($result['attempt_id'] ?? null) !== $attemptId
                || ($result['mode'] ?? null) !== 'test'
                || ($result['sealed_array_only'] ?? null) !== true
                || ($result['network_requests_performed'] ?? null) !== false) {
                throw new RuntimeException('Preflight identity mismatch.');
            }
            $result['expected_identity_matched_database'] = true;
            $result['supplied_expected_identity_untrusted'] = true;
            $result['scope_consistency_offline_only'] = true;
            foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
                'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
                'handover_authorized','live_payments_enabled'] as $flag) {
                $result[$flag] = false;
            }
            return $result;
        } catch (\Throwable $e) {
            throw new RuntimeException('Sealed scope consistency preflight failed closed.');
        }
    }
}
