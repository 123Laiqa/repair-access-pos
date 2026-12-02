<?php
namespace App\Services;

use RuntimeException;

/** W143-F4: offline preflight only. No credentials, DB or network access. */
final class RaW143StripeShopScopeGate
{
    public function validate(int $shopId, int $attemptId, array $attempt, array $settings): array
    {
        if ($shopId < 1 || $attemptId < 1
            || !is_numeric($attempt['id'] ?? null) || (string) $attempt['id'] !== (string) $attemptId
            || !is_numeric($attempt['ra_shop_id'] ?? null) || (string) $attempt['ra_shop_id'] !== (string) $shopId
            || ($attempt['mode'] ?? null) !== 'test'
            || !is_string($attempt['stripe_payment_intent_id'] ?? null)
            || !preg_match('/^pi_[A-Za-z0-9]+$/D', $attempt['stripe_payment_intent_id'])
            || !is_string($attempt['stripe_checkout_session_id'] ?? null)
            || !preg_match('/^cs_test_[A-Za-z0-9]+$/D', $attempt['stripe_checkout_session_id'])
            || !is_numeric($settings['ra_shop_id'] ?? null) || (string) $settings['ra_shop_id'] !== (string) $shopId
            || ($settings['mode'] ?? null) !== 'test'
            || ($settings['enabled'] ?? null) !== true
            || !is_string($settings['secret_key_encrypted'] ?? null)
            || trim($settings['secret_key_encrypted']) === '') {
            throw new RuntimeException('Shop-scoped Stripe test evidence preflight rejected.');
        }
        return [
            'shop_id' => $shopId,
            'attempt_id' => $attemptId,
            'mode' => 'test',
            'stripe_payment_intent_id' => $attempt['stripe_payment_intent_id'],
            'stripe_checkout_session_id' => $attempt['stripe_checkout_session_id'],
            'offline_preflight_only' => true,
            'authenticated_retrieval_proven' => false,
            'financial_settlement_verified' => false,
            'stock_release_authorized' => false,
            'stock_consumption_authorized' => false,
            'handover_authorized' => false,
            'live_payments_enabled' => false,
        ];
    }
}
