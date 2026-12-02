<?php

namespace App\Services;

/** W143-E: offline metadata compatibility checks; never certifies a payment. */
final class RaW143StripeMetadataCompatibility
{
    public function evaluate(array $attempt, array $session, array $intent): array
    {
        $shop = $this->positiveId($attempt['ra_shop_id'] ?? null);
        $id = $this->positiveId($attempt['id'] ?? null);
        $token = $attempt['checkout_token'] ?? null;
        $sessionMeta = $session['metadata'] ?? null;
        $intentMeta = $intent['metadata'] ?? null;

        $valid = $shop !== null && $id !== null && is_string($token) && $token !== ''
            && is_array($sessionMeta) && is_array($intentMeta)
            && $this->field($sessionMeta, 'ra_shop_id', 'shop_id', $shop)
            && $this->field($sessionMeta, 'ra_attempt_id', 'attempt_id', $id)
            && $this->field($sessionMeta, 'ra_checkout_token', 'checkout_token', $token)
            && $this->field($intentMeta, 'ra_shop_id', 'shop_id', $shop)
            && $this->field($intentMeta, 'ra_attempt_id', 'attempt_id', $id)
            && ($session['client_reference_id'] ?? null) === $id;

        return [
            'metadata_matches' => $valid,
            'diagnostic_only' => true,
            'authoritative_retrieval_implemented' => false,
            'financial_settlement_verified' => false,
            'stock_release_authorized' => false,
            'handover_authorized' => false,
        ];
    }

    private function positiveId(mixed $value): ?string
    {
        if (!is_int($value) && !is_string($value)) return null;
        $s = (string) $value;
        return preg_match('/^[1-9][0-9]*$/D', $s) ? $s : null;
    }

    private function field(array $meta, string $canonical, string $legacy, string $expected): bool
    {
        $a = $meta[$canonical] ?? null;
        $b = $meta[$legacy] ?? null;
        if ($a === null && $b === null) return false;
        if ($a !== null && (!is_string($a) || $a !== $expected)) return false;
        if ($b !== null && (!is_string($b) || $b !== $expected)) return false;
        return true;
    }
}
