<?php

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

/**
 * W143-E2: test-only, read-only retrieval boundary.
 * The caller supplies an authenticated Stripe SDK client. No persistence.
 * Deliberately cannot certify settlement or release reservations.
 */
final class RaW143StripeTestRetriever
{
    public function retrieve(array $attempt, object $client): array
    {
        $sessionId = $attempt['stripe_checkout_session_id'] ?? null;
        $intentId = $attempt['stripe_payment_intent_id'] ?? null;
        if (($attempt['mode'] ?? null) !== 'test'
            || !is_int($attempt['id'] ?? null) || ($attempt['id'] ?? 0) <= 0
            || !is_int($attempt['ra_shop_id'] ?? null) || ($attempt['ra_shop_id'] ?? 0) <= 0
            || !is_string($sessionId) || !str_starts_with($sessionId, 'cs_test_')
            || !is_string($intentId) || !str_starts_with($intentId, 'pi_')) {
            throw new InvalidArgumentException('Invalid test-mode payment attempt.');
        }

        // The client must be obtained from RaStripePaymentService::clientForShop
        // in a separately reviewed integration. Do not accept browser snapshots.
        $session = $client->checkout->sessions->retrieve($sessionId, []);
        $intent = $client->paymentIntents->retrieve($intentId, []);
        $sessionData = $this->snapshot($session);
        $intentData = $this->snapshot($intent);
        if (($sessionData['livemode'] ?? null) !== false
            || ($intentData['livemode'] ?? null) !== false
            || ($sessionData['id'] ?? null) !== $sessionId
            || ($intentData['id'] ?? null) !== $intentId) {
            throw new RuntimeException('Stripe identity or test mode mismatch.');
        }

        // Metadata is normalized only for the offline adapter; any conflicting
        // canonical/legacy metadata fails closed. No policy approval is implied.
        $sessionData['metadata'] = $this->normalizeMetadata($sessionData['metadata'] ?? [], true);
        $intentData['metadata'] = $this->normalizeMetadata($intentData['metadata'] ?? [], false);
        $result = (new RaW143StripeEvidenceAdapter())->evaluate($attempt, $sessionData, $intentData);
        $result['retrieval_performed'] = true;
        $result['retrieval_scope'] = 'session_and_intent_only';
        $result['authoritative_retrieval_implemented'] = false; // full charges/refunds/disputes/events not checked
        $result['stock_release_authorized'] = false;
        $result['handover_authorized'] = false;
        return $result;
    }

    private function snapshot(mixed $resource): array
    {
        if (is_array($resource)) {
            return $resource;
        }
        if (is_object($resource) && method_exists($resource, 'toArray')) {
            $data = $resource->toArray();
            if (is_array($data)) {
                return $data;
            }
        }
        throw new RuntimeException('Invalid Stripe SDK resource.');
    }

    private function normalizeMetadata(mixed $metadata, bool $session): array
    {
        if (!is_array($metadata)) {
            throw new RuntimeException('Invalid Stripe metadata.');
        }
        $keys = ['shop_id' => 'ra_shop_id', 'attempt_id' => 'ra_attempt_id'];
        if ($session) {
            $keys['checkout_token'] = 'ra_checkout_token';
        }
        foreach ($keys as $legacy => $canonical) {
            if (array_key_exists($legacy, $metadata) && array_key_exists($canonical, $metadata)
                && (string) $metadata[$legacy] !== (string) $metadata[$canonical]) {
                throw new RuntimeException('Conflicting Stripe metadata.');
            }
            if (array_key_exists($canonical, $metadata)) {
                $metadata[$legacy] = $metadata[$canonical];
            }
        }
        return $metadata;
    }
}
