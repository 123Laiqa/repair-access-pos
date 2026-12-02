<?php

namespace Tests\Unit;

use App\Services\RaW143StripeLifecyclePolicy;
use PHPUnit\Framework\TestCase;

final class RaW143StripeLifecyclePolicyTest extends TestCase
{
    private RaW143StripeLifecyclePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new RaW143StripeLifecyclePolicy();
    }

    public function test_pending_requires_persisted_session(): void
    {
        self::assertFalse($this->policy->evaluate('initiating', 'checkout_pending')['allowed']);
        self::assertTrue($this->policy->evaluate('initiating', 'checkout_pending', ['session_persisted' => true])['allowed']);
    }

    public function test_redirect_cannot_certify_payment(): void
    {
        $result = $this->policy->evaluate('checkout_pending', 'verified_test', [
            'session_persisted' => true,
            'payment_status' => 'paid',
        ]);
        self::assertFalse($result['allowed']);
        self::assertFalse($result['financial_settlement_verified']);
    }

    public function test_reconciliation_requires_all_independent_evidence(): void
    {
        $evidence = [
            'stripe_server_retrieval' => true,
            'shop_attempt_session_amount_currency_match' => true,
            'reversal_dispute_refund_reviewed' => true,
            'authoritative_outcome' => 'verified_test',
        ];
        self::assertFalse($this->policy->evaluate('reconciliation_required', 'verified_test')['allowed']);
        $result = $this->policy->evaluate('reconciliation_required', 'verified_test', $evidence);
        self::assertTrue($result['allowed']);
        self::assertFalse($result['financial_settlement_verified']);
        self::assertFalse($result['handover_authorized']);
    }

    public function test_failed_or_cancelled_cannot_be_promoted_to_paid(): void
    {
        self::assertFalse($this->policy->evaluate('failed_verified', 'verified_test')['allowed']);
        self::assertFalse($this->policy->evaluate('cancelled_verified', 'verified_test')['allowed']);
    }

    public function test_unknown_state_and_self_transition_are_denied(): void
    {
        self::assertFalse($this->policy->evaluate('paid', 'verified_test')['allowed']);
        self::assertFalse($this->policy->evaluate('initiating', 'initiating')['allowed']);
    }

    public function test_reconciliation_does_not_release_stock(): void
    {
        $result = $this->policy->evaluate('checkout_pending', 'reconciliation_required');
        self::assertTrue($result['allowed']);
        self::assertFalse($result['stock_release_authorized']);
        self::assertFalse($result['live_payments_enabled']);
    }
}
