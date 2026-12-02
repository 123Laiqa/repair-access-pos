<?php

namespace App\Services;

/**
 * W143-D: fail-closed, offline snapshot adapter. This is NOT an authenticated
 * Stripe retriever. Only a separately reviewed retriever may supply snapshots.
 */
final class RaW143StripeEvidenceAdapter
{
    public function evaluate(array $attempt, array $session, array $intent, array $charges = [], array $refunds = [], array $disputes = []): array
    {
        $isTest = ($attempt['mode'] ?? null) === 'test'
            && ($session['livemode'] ?? null) === false
            && ($intent['livemode'] ?? null) === false;
        $shop = (string) ($attempt['ra_shop_id'] ?? '');
        $id = (string) ($attempt['id'] ?? '');
        $token = (string) ($attempt['checkout_token'] ?? '');
        $sid = (string) ($attempt['stripe_checkout_session_id'] ?? '');
        $pid = (string) ($attempt['stripe_payment_intent_id'] ?? '');
        $amount = $attempt['amount_pence'] ?? null;
        $validAmount = is_int($amount) && $amount > 0;
        $sessionMeta = $session['metadata'] ?? [];
        $intentMeta = $intent['metadata'] ?? [];
        $sessionIntent = $session['payment_intent'] ?? null;
        if (is_array($sessionIntent)) {
            $sessionIntent = $sessionIntent['id'] ?? null;
        }
        $identity = $shop !== '' && $id !== '' && $token !== ''
            && is_array($sessionMeta) && is_array($intentMeta)
            && (string) ($sessionMeta['shop_id'] ?? '') === $shop
            && (string) ($sessionMeta['attempt_id'] ?? '') === $id
            && (string) ($sessionMeta['checkout_token'] ?? '') === $token
            && (string) ($intentMeta['shop_id'] ?? '') === $shop
            && (string) ($intentMeta['attempt_id'] ?? '') === $id;
        $validSession = $sid !== '' && str_starts_with($sid, 'cs_test_')
            && ($session['id'] ?? null) === $sid;
        $validIntent = $pid !== '' && str_starts_with($pid, 'pi_')
            && ($intent['id'] ?? null) === $pid && $sessionIntent === $pid;
        $chargeChecked = $charges !== [];
        $chargeValid = $chargeChecked;
        $refunded = false;
        $partiallyRefunded = false;
        $disputed = false;
        $chargeback = false;
        foreach ($charges as $charge) {
            if (!is_array($charge) || ($charge['payment_intent'] ?? null) !== $pid
                || ($charge['currency'] ?? null) !== 'gbp'
                || ($charge['paid'] ?? null) !== true || ($charge['captured'] ?? null) !== true
                || ($charge['status'] ?? null) !== 'succeeded'
                || !$validAmount || ($charge['amount'] ?? null) !== $amount
                || ($charge['amount_captured'] ?? null) !== $amount
                || !isset($charge['amount_refunded']) || !is_int($charge['amount_refunded'])
                || !array_key_exists('refunded', $charge)
                || !array_key_exists('disputed', $charge)) {
                $chargeValid = false;
                continue;
            }
            $refunded = $refunded || $charge['refunded'] === true || $charge['amount_refunded'] >= $amount;
            $partiallyRefunded = $partiallyRefunded || ($charge['amount_refunded'] > 0 && $charge['amount_refunded'] < $amount);
            $disputed = $disputed || $charge['disputed'] === true;
        }
        // Empty lists are not evidence that refunds/disputes were exhaustively checked.
        // A separate authenticated retrieval layer must attest to pagination and scope.
        $evidence = [
            'server_retrieved' => false,
            'shop_matches' => $identity,
            'attempt_matches' => $identity,
            'session_matches' => $validSession,
            'intent_matches' => $validIntent,
            'amount_matches' => $validAmount && ($session['amount_total'] ?? null) === $amount
                && ($intent['amount'] ?? null) === $amount,
            'currency_gbp' => ($attempt['currency'] ?? null) === 'gbp'
                && ($session['currency'] ?? null) === 'gbp' && ($intent['currency'] ?? null) === 'gbp',
            'checkout_complete' => ($session['status'] ?? null) === 'complete',
            'checkout_paid' => ($session['payment_status'] ?? null) === 'paid',
            'intent_succeeded' => ($intent['status'] ?? null) === 'succeeded',
            'intent_amount_received_matches' => $validAmount && ($intent['amount_received'] ?? null) === $amount,
            'refunds_checked' => false,
            'disputes_checked' => false,
            'charges_checked' => false,
            'refunded' => $refunded,
            'partially_refunded' => $partiallyRefunded,
            'disputed' => $disputed,
            'chargeback' => $chargeback,
            'payment_reversed' => false,
            'evidence_conflict' => !$isTest || !$chargeValid,
            'duplicate_intent' => true, // requires independent DB uniqueness review
            'unresolved_payment_event' => true, // requires event reconciliation
            'mode' => $isTest ? 'test' : 'unknown',
        ];
        $result = (new RaW143StripeReconciliationPolicy())->evaluate($evidence);
        return ['evidence' => $evidence, 'policy' => $result,
            'snapshot_only' => true, 'authoritative_retrieval_implemented' => false,
            'stock_release_authorized' => false, 'handover_authorized' => false];
    }
}
