<?php
namespace App\Services;

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\ConnectionInterface;
use RuntimeException;

/** F13: combine real Laravel encryption/SDK local construction with MOCK evidence only. */
final class RaW143StripeEncryptedEvidencePreflight
{
    public function __construct(private ConnectionInterface $connection, private Encrypter $encrypter) {}

    public function inspect(int $shopId, int $attemptId, callable $makeMockEvidenceClient, int $pageLimit = 20, int $pageSize = 100): array
    {
        if ($shopId < 1 || $attemptId < 1 || $pageLimit < 1 || $pageLimit > 100 || $pageSize < 1 || $pageSize > 100) {
            throw new RuntimeException('Encrypted evidence preflight request rejected.');
        }
        try {
            // This constructs a real SDK object locally, but does not expose it to evidence fetching.
            $sdk = (new RaW143StripeLaravelCryptPreflight($this->connection, $this->encrypter))->inspect($shopId, $attemptId);
            if (($sdk['sdk_client_constructed_locally'] ?? false) !== true || ($sdk['network_requests_performed'] ?? true) !== false) {
                throw new RuntimeException('Local SDK preflight incomplete.');
            }
            // Only the caller's mock is passed into the collector. Never pass the SDK client here.
            $result = (new RaW143StripeCredentialBoundaryIntegration($this->connection))->evaluate(
                $shopId,
                $attemptId,
                fn(string $ciphertext): string => $this->encrypter->decryptString($ciphertext),
                static function (string $testSecret) use ($makeMockEvidenceClient): object {
                    $client = $makeMockEvidenceClient();
                    if (!is_object($client) || $client instanceof \Stripe\StripeClient) {
                        throw new RuntimeException('Mock-only evidence client required.');
                    }
                    return $client;
                },
                $pageLimit,
                $pageSize
            );
        } catch (\Throwable $e) {
            // No chained exceptions: decryptors or SDK failures may contain secrets.
            throw new RuntimeException('Encrypted evidence preflight failed closed.');
        }
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
            'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
            'handover_authorized','live_payments_enabled'] as $flag) {
            $result[$flag] = false;
        }
        $result['laravel_encryption_component_used'] = true;
        $result['sdk_client_constructed_locally'] = true;
        $result['mock_evidence_only'] = true;
        $result['network_requests_performed'] = false;
        $result['read_only_preflight'] = true;
        return $result;
    }
}
