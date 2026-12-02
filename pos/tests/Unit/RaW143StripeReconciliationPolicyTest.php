<?php

namespace Tests\Unit;

use App\Services\RaW143StripeReconciliationPolicy;
use PHPUnit\Framework\TestCase;

final class RaW143StripeReconciliationPolicyTest extends TestCase
{
    private function completeEvidence(): array
    {
        $true = ['server_retrieved', 'shop_matches', 'attempt_matches', 'session_matches',
            'intent_matches', 'amount_matches', 'currency_gbp', 'checkout_complete',
            'checkout_paid', 'intent_succeeded', 'intent_amount_received_matches',
            'refunds_checked', 'disputes_checked', 'charges_checked'];
        $false = ['refunded', 'partially_refunded', 'disputed', 'chargeback',
            'payment_reversed', 'evidence_conflict', 'duplicate_intent', 'unresolved_payment_event'];
        return array_merge(array_fill_keys($true, true), array_fill_keys($false, false), ['mode' => 'test']);
    }

    public function test_empty_evidence_fails_closed(): void
    {
        $result = (new RaW143StripeReconciliationPolicy())->evaluate([]);
        self::assertFalse($result['evidence_consistent']);
        self::assertNotEmpty($result['blockers']);
    }

    public function test_complete_claimed_evidence_never_certifies_settlement(): void
    {
        $result = (new RaW143StripeReconciliationPolicy())->evaluate($this->completeEvidence());
        self::assertTrue($result['evidence_consistent']);
        self::assertFalse($result['financial_settlement_verified']);
        self::assertFalse($result['handover_authorized']);
        self::assertFalse($result['stock_release_authorized']);
        self::assertFalse($result['stock_consumption_authorized']);
        self::assertFalse($result['authoritative_retrieval_implemented']);
    }

    public function test_refunds_disputes_and_chargebacks_block(): void
    {
        foreach (['refunded', 'partially_refunded', 'disputed', 'chargeback', 'payment_reversed'] as $flag) {
            $evidence = $this->completeEvidence();
            $evidence[$flag] = true;
            self::assertFalse((new RaW143StripeReconciliationPolicy())->evaluate($evidence)['evidence_consistent'], $flag);
        }
    }

    public function test_missing_reversal_review_blocks(): void
    {
        foreach (['refunds_checked', 'disputes_checked', 'charges_checked'] as $flag) {
            $evidence = $this->completeEvidence();
            unset($evidence[$flag]);
            self::assertFalse((new RaW143StripeReconciliationPolicy())->evaluate($evidence)['evidence_consistent'], $flag);
        }
    }

    public function test_identity_mismatch_and_duplicate_intent_block(): void
    {
        foreach (['shop_matches', 'attempt_matches', 'session_matches', 'intent_matches', 'amount_matches', 'currency_gbp'] as $flag) {
            $evidence = $this->completeEvidence();
            $evidence[$flag] = false;
            self::assertFalse((new RaW143StripeReconciliationPolicy())->evaluate($evidence)['evidence_consistent'], $flag);
        }
        $evidence = $this->completeEvidence();
        $evidence['duplicate_intent'] = true;
        self::assertFalse((new RaW143StripeReconciliationPolicy())->evaluate($evidence)['evidence_consistent']);
    }

    public function test_unresolved_payment_event_blocks(): void
    {
        $evidence = $this->completeEvidence();
        $evidence['unresolved_payment_event'] = true;
        self::assertFalse((new RaW143StripeReconciliationPolicy())->evaluate($evidence)['evidence_consistent']);
    }

    public function test_live_mode_is_rejected(): void
    {
        $evidence = $this->completeEvidence();
        $evidence['mode'] = 'live';
        $result = (new RaW143StripeReconciliationPolicy())->evaluate($evidence);
        self::assertFalse($result['evidence_consistent']);
        self::assertFalse($result['live_payments_enabled']);
    }

    public function test_conflicting_or_unknown_reversal_flags_block(): void
    {
        $evidence = $this->completeEvidence();
        unset($evidence['refunded']);
        $evidence['evidence_conflict'] = true;
        self::assertFalse((new RaW143StripeReconciliationPolicy())->evaluate($evidence)['evidence_consistent']);
    }
}
