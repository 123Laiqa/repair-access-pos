<?php
namespace Tests\Unit;

use App\Services\RaW143StripeEvidenceAdapter;
use PHPUnit\Framework\TestCase;

final class RaW143StripeEvidenceAdapterTest extends TestCase
{
    private function fixtures(): array
    {
        $attempt = ['id'=>7,'ra_shop_id'=>3,'checkout_token'=>'token', 'mode'=>'test',
            'stripe_checkout_session_id'=>'cs_test_123','stripe_payment_intent_id'=>'pi_123',
            'amount_pence'=>1000,'currency'=>'gbp'];
        $session = ['id'=>'cs_test_123','livemode'=>false,'payment_intent'=>'pi_123',
            'metadata'=>['shop_id'=>'3','attempt_id'=>'7','checkout_token'=>'token'],
            'amount_total'=>1000,'currency'=>'gbp','status'=>'complete','payment_status'=>'paid'];
        $intent = ['id'=>'pi_123','livemode'=>false,'metadata'=>['shop_id'=>'3','attempt_id'=>'7'],
            'amount'=>1000,'amount_received'=>1000,'currency'=>'gbp','status'=>'succeeded'];
        $charges = [['payment_intent'=>'pi_123','currency'=>'gbp','paid'=>true,'captured'=>true,
            'status'=>'succeeded','amount'=>1000,'amount_captured'=>1000,'amount_refunded'=>0,
            'refunded'=>false,'disputed'=>false]];
        return [$attempt,$session,$intent,$charges];
    }
    public function test_consistent_snapshot_still_fails_closed(): void
    {
        $r = (new RaW143StripeEvidenceAdapter())->evaluate(...$this->fixtures());
        self::assertTrue($r['evidence']['shop_matches']);
        self::assertFalse($r['evidence']['server_retrieved']);
        self::assertFalse($r['policy']['evidence_consistent']);
        self::assertFalse($r['stock_release_authorized']);
        self::assertFalse($r['handover_authorized']);
    }
    public function test_empty_snapshots_fail_closed(): void
    {
        $r = (new RaW143StripeEvidenceAdapter())->evaluate([], [], []);
        self::assertFalse($r['policy']['evidence_consistent']);
        self::assertFalse($r['evidence']['intent_matches']);
    }
    public function test_live_mode_is_rejected(): void
    {
        $args = $this->fixtures(); $args[1]['livemode'] = true;
        $r = (new RaW143StripeEvidenceAdapter())->evaluate(...$args);
        self::assertSame('unknown', $r['evidence']['mode']);
        self::assertFalse($r['policy']['evidence_consistent']);
    }
    public function test_mismatched_intent_is_rejected(): void
    {
        $args = $this->fixtures(); $args[1]['payment_intent'] = 'pi_other';
        $r = (new RaW143StripeEvidenceAdapter())->evaluate(...$args);
        self::assertFalse($r['evidence']['intent_matches']);
    }
    public function test_refund_is_flagged(): void
    {
        $args = $this->fixtures(); $args[3][0]['amount_refunded'] = 500;
        $r = (new RaW143StripeEvidenceAdapter())->evaluate(...$args);
        self::assertTrue($r['evidence']['partially_refunded']);
    }
    public function test_dispute_is_flagged(): void
    {
        $args = $this->fixtures(); $args[3][0]['disputed'] = true;
        $r = (new RaW143StripeEvidenceAdapter())->evaluate(...$args);
        self::assertTrue($r['evidence']['disputed']);
    }
    public function test_missing_charge_details_are_not_accepted(): void
    {
        $args = $this->fixtures(); unset($args[3][0]['amount_refunded']);
        $r = (new RaW143StripeEvidenceAdapter())->evaluate(...$args);
        self::assertTrue($r['evidence']['evidence_conflict']);
    }
}
