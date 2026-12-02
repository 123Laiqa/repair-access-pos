<?php

namespace App\Services;

/**
 * W143-B: pure diagnostic policy. No Stripe API calls, database writes,
 * stock release, payment certification, or handover authorization.
 */
final class RaW143StripeLifecyclePolicy
{
    public const STATES = [
        'initiating', 'checkout_pending', 'reconciliation_required',
        'verified_test', 'failed_verified', 'cancelled_verified',
    ];

    public function evaluate(string $from, string $to, array $evidence = []): array
    {
        $allowed = [
            'initiating' => ['checkout_pending', 'reconciliation_required'],
            'checkout_pending' => ['reconciliation_required'],
            'reconciliation_required' => ['verified_test', 'failed_verified', 'cancelled_verified'],
            'verified_test' => ['reconciliation_required'],
            'failed_verified' => [],
            'cancelled_verified' => [],
        ];

        $reasons = [];
        if (!in_array($from, self::STATES, true) || !in_array($to, self::STATES, true)) {
            $reasons[] = 'unknown_state';
        } elseif (!in_array($to, $allowed[$from], true)) {
            $reasons[] = 'transition_not_allowed';
        }

        if ($from === 'initiating' && $to === 'checkout_pending'
            && ($evidence['session_persisted'] ?? false) !== true) {
            $reasons[] = 'session_not_persisted';
        }

        if (in_array($to, ['verified_test', 'failed_verified', 'cancelled_verified'], true)) {
            if (($evidence['stripe_server_retrieval'] ?? false) !== true) {
                $reasons[] = 'stripe_retrieval_missing';
            }
            if (($evidence['shop_attempt_session_amount_currency_match'] ?? false) !== true) {
                $reasons[] = 'payment_identity_mismatch_or_unchecked';
            }
            if (($evidence['reversal_dispute_refund_reviewed'] ?? false) !== true) {
                $reasons[] = 'reversal_review_missing';
            }
            if (($evidence['authoritative_outcome'] ?? null) !== $to) {
                $reasons[] = 'authoritative_outcome_missing_or_mismatched';
            }
        }

        return [
            'allowed' => $reasons === [],
            'blockers' => $reasons,
            'diagnostic_only' => true,
            'financial_settlement_verified' => false,
            'stock_release_authorized' => false,
            'handover_authorized' => false,
            'live_payments_enabled' => false,
        ];
    }
}
