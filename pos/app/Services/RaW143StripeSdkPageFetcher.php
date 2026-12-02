<?php
namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/** W143-F3: Stripe SDK list adapter. Caller must supply shop-scoped test client. */
final class RaW143StripeSdkPageFetcher
{
    public function fetch(object $client, string $kind, string $paymentIntentId, ?string $cursor, int $limit): array
    {
        if (!in_array($kind, ['charges', 'refunds', 'disputes'], true)
            || !preg_match('/^pi_[A-Za-z0-9]+$/D', $paymentIntentId)
            || $limit < 1 || $limit > 100
            || ($cursor !== null && !preg_match('/^(ch|re|dp)_[A-Za-z0-9]+$/D', $cursor))) {
            throw new InvalidArgumentException('Invalid test evidence listing parameters.');
        }
        $prefix = ['charges'=>'ch_', 'refunds'=>'re_', 'disputes'=>'dp_'][$kind];
        if ($cursor !== null && !str_starts_with($cursor, $prefix)) {
            throw new InvalidArgumentException('Pagination cursor does not match evidence kind.');
        }
        $params = ['payment_intent'=>$paymentIntentId, 'limit'=>$limit];
        if ($cursor !== null) $params['starting_after'] = $cursor;
        try {
            if (!isset($client->{$kind}) || !is_object($client->{$kind})
                || !is_callable([$client->{$kind}, 'all'])) {
                throw new RuntimeException('Stripe SDK listing service unavailable.');
            }
            $service = $client->{$kind};
            $response = $service->all($params);
        } catch (\Throwable $e) {
            throw new RuntimeException('Stripe evidence listing failed closed.', 0, $e);
        }
        $page = $this->arrayValue($response);
        if (!isset($page['data']) || !is_array($page['data']) || !array_is_list($page['data'])
            || !array_key_exists('has_more', $page) || !is_bool($page['has_more'])
            || count($page['data']) > $limit) {
            throw new RuntimeException('Malformed Stripe evidence collection.');
        }
        $items = [];
        foreach ($page['data'] as $resource) {
            $item = $this->arrayValue($resource);
            if (!is_string($item['id'] ?? null) || !str_starts_with($item['id'], $prefix)
                || ($item['livemode'] ?? null) !== false
                || ($item['payment_intent'] ?? null) !== $paymentIntentId) {
                throw new RuntimeException('Stripe evidence identity or mode mismatch.');
            }
            $items[] = $item;
        }
        return ['data'=>$items, 'has_more'=>$page['has_more']];
    }

    private function arrayValue(mixed $resource): array
    {
        if (is_array($resource)) return $resource;
        if (is_object($resource) && method_exists($resource, 'toArray')) {
            $data = $resource->toArray();
            if (is_array($data)) return $data;
        }
        throw new RuntimeException('Invalid Stripe SDK resource.');
    }
}
