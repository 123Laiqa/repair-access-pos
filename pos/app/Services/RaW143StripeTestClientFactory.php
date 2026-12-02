<?php
namespace App\Services;

use RuntimeException;

/** W143-F9: credential validation only. Injected decryptor/client builder; no DB or network. */
final class RaW143StripeTestClientFactory
{
    public function create(int $shopId, string $mode, array $settings, callable $decrypt, callable $buildClient): object
    {
        if ($shopId < 1 || $mode !== 'test'
            || !isset($settings['ra_shop_id'])
            || filter_var($settings['ra_shop_id'], FILTER_VALIDATE_INT) === false
            || (int) $settings['ra_shop_id'] !== $shopId
            || ($settings['mode'] ?? null) !== 'test'
            || !in_array($settings['enabled'] ?? null, [true, 1, '1'], true)
            || !is_string($settings['secret_key_encrypted'] ?? null)
            || trim($settings['secret_key_encrypted']) === '') {
            throw new RuntimeException('Test client configuration rejected.');
        }

        try {
            $secret = $decrypt($settings['secret_key_encrypted']);
        } catch (\Throwable $e) {
            throw new RuntimeException('Test credential decryption failed.');
        }
        if (!is_string($secret) || !preg_match('/^sk_test_[A-Za-z0-9_]+$/D', $secret)
            || strlen($secret) > 256) {
            throw new RuntimeException('Test credential validation failed.');
        }
        try {
            $client = $buildClient($secret);
        } catch (\Throwable $e) {
            throw new RuntimeException('Test client construction failed.');
        } finally {
            unset($secret);
        }
        if (!is_object($client)) {
            throw new RuntimeException('Test client construction rejected.');
        }
        return $client;
    }
}
