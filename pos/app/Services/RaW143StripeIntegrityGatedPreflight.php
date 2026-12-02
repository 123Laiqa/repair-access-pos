<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** F15: inspect exactly the mock pages consumed by F13; never invokes Stripe. */
final class RaW143StripeIntegrityGatedPreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, callable $makeMockClient, int $pageLimit = 20, int $pageSize = 100): array
    {
        if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new RuntimeException('Integrity-gated preflight request rejected.');
        }
        try {
            $pages = ['charges'=>[], 'refunds'=>[], 'disputes'=>[]];
            $factory = static function () use ($makeMockClient, &$pages): object {
                $original = $makeMockClient();
                if (!is_object($original) || $original instanceof \Stripe\StripeClient) {
                    throw new RuntimeException('Mock evidence client required.');
                }
                $wrapped = new \stdClass();
                foreach (['charges','refunds','disputes'] as $kind) {
                    if (!isset($original->{$kind}) || !is_object($original->{$kind}) || !is_callable([$original->{$kind}, 'all'])) {
                        throw new RuntimeException('Missing mock evidence service.');
                    }
                    $service = $original->{$kind};
                    $wrapped->{$kind} = new class($service, $kind, $pages) {
                        public function __construct(private object $service, private string $kind, private array &$pages) {}
                        public function all(array $params): mixed
                        {
                            $response = $this->service->all($params);
                            // F3 accepts array or Stripe-like resources with toArray().
                            $page = is_array($response) ? $response : (is_object($response) && method_exists($response, 'toArray') ? $response->toArray() : null);
                            if (!is_array($page) || !is_array($page['data'] ?? null)) {
                                throw new RuntimeException('Malformed mock evidence page.');
                            }
                            $items = [];
                            foreach ($page['data'] as $item) {
                                $value = is_array($item) ? $item : (is_object($item) && method_exists($item, 'toArray') ? $item->toArray() : null);
                                if (!is_array($value)) throw new RuntimeException('Malformed mock evidence item.');
                                $items[] = $value;
                            }
                            $this->pages[$this->kind][] = ['data'=>$items, 'has_more'=>$page['has_more'] ?? null];
                            return $response;
                        }
                    };
                }
                return $wrapped;
            };
            $result = (new RaW143StripeEncryptedEvidencePreflight($this->connection, $this->encrypter))
                ->inspect($shopId, $attemptId, $factory, $pageLimit, $pageSize);
            $adapter = new RaW143StripeDatabaseReadAdapter($this->connection);
            $attempt = $adapter->loadAttempt($shopId, $attemptId);
            if (!is_array($attempt)) throw new RuntimeException('Attempt unavailable.');
            $integrity = (new RaW143StripeEvidenceIntegrityGate())->inspect($attempt, $pages['charges'], $pages['refunds'], $pages['disputes']);
            $baseConsistent = ($result['audit']['snapshot_consistent'] ?? false) === true;
            $integrityConsistent = ($integrity['snapshot_consistent'] ?? false) === true;
            $result['audit']['snapshot_consistent'] = $baseConsistent && $integrityConsistent;
            $result['audit']['blockers'] = array_values(array_unique(array_merge(
                $result['audit']['blockers'] ?? [], $integrity['blockers'] ?? []
            )));
            $result['integrity_gate_applied_to_consumed_pages'] = true;
            $result['integrity_snapshot_consistent'] = $integrityConsistent;
            $result['mock_evidence_only'] = true;
            $result['network_requests_performed'] = false;
            foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
                'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
                'handover_authorized','live_payments_enabled'] as $flag) $result[$flag] = false;
            return $result;
        } catch (\Throwable $e) {
            throw new RuntimeException('Integrity-gated preflight failed closed.');
        }
    }
}
