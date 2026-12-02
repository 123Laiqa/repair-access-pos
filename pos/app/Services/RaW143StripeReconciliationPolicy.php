<?php

namespace App\Services;

/**
 * W143-C: pure, fail-closed diagnostic. Inputs must be gathered by an
 * independently reviewed authoritative Stripe retrieval implementation.
 * This class does NOT authenticate evidence or certify settlement.
 */
final class RaW143StripeReconciliationPolicy
{
    public function evaluate(array $evidence): array
    {
        $blockers = [];
        foreach (['server_retrieved', 'shop_matches', 'attempt_matches', 'session_matches',
            'intent_matches', 'amount_matches', 'currency_gbp', 'checkout_complete',
            'checkout_paid', 'intent_succeeded', 'intent_amount_received_matches',
            'refunds_checked', 'disputes_checked', 'charges_checked'] as $field) {
            if (($evidence[$field] ?? null) !== true) {
                $blockers[] = 'missing_or_failed_'.$field;
            }
        }
        foreach (['refunded', 'partially_refunded', 'disputed', 'chargeback',
            'payment_reversed', 'evidence_conflict', 'duplicate_intent',
            'unresolved_payment_event'] as $field) {
            if (!array_key_exists($field, $evidence) || $evidence[$field] !== false) {
                $blockers[] = 'unresolved_'.$field;
            }
        }
        if (($evidence['mode'] ?? null) !== 'test') {
            $blockers[] = 'test_mode_required';
        }
        return [
            'evidence_consistent' => $blockers === [],
            'blockers' => $blockers,
            'diagnostic_only' => true,
            'authoritative_retrieval_implemented' => false,
            'financial_settlement_verified' => false,
            'stock_release_authorized' => false,
            'stock_consumption_authorized' => false,
            'handover_authorized' => false,
            'live_payments_enabled' => false,
        ];
    }
}
