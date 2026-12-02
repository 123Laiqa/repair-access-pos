<?php
namespace Tests\Unit;

use App\Services\RaW143StripePageCollector;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;
use RuntimeException;

final class RaW143StripePageCollectorTest extends TestCase
{
    private function attempt(): array { return ['mode'=>'test', 'stripe_payment_intent_id'=>'pi_123']; }
    private function charge(): array { return ['id'=>'ch_1','payment_intent'=>'pi_123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]; }
    private function fetcher(): callable { return fn($kind,$pid,$cursor,$limit) => ['data'=>$kind==='charges'?[$this->charge()]:[], 'has_more'=>false]; }
    public function test_complete_mocked_pages_remain_unauthorized(): void {
        $r=(new RaW143StripePageCollector())->collect($this->attempt(),$this->fetcher());
        self::assertTrue($r['audit']['snapshot_consistent']);
        self::assertFalse($r['fetcher_authenticated_proven']);
        self::assertFalse($r['stripe_filter_scope_proven']);
        self::assertFalse($r['financial_settlement_verified']);
        self::assertFalse($r['stock_release_authorized']);
        self::assertFalse($r['handover_authorized']);
    }
    public function test_cursor_advances(): void {
        $calls=[];
        $fetch=function($kind,$pid,$cursor,$limit) use (&$calls) {
            $calls[]=[$kind,$cursor];
            if ($kind==='charges' && $cursor===null) return ['data'=>[['id'=>'ch_0','payment_intent'=>'pi_123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>true];
            return ['data'=>$kind==='charges'?[$this->charge()]:[], 'has_more'=>false];
        };
        $r=(new RaW143StripePageCollector())->collect($this->attempt(),$fetch);
        self::assertSame([['charges',null],['charges','ch_0'],['refunds',null],['disputes',null]],$calls);
        self::assertCount(2,$r['pages']['charges']);
    }
    public function test_live_attempt_rejected_before_fetch(): void {
        $this->expectException(InvalidArgumentException::class);
        (new RaW143StripePageCollector())->collect(['mode'=>'live','stripe_payment_intent_id'=>'pi_123'],fn()=>throw new RuntimeException('called'));
    }
    public function test_empty_nonterminal_page_rejected(): void {
        $this->expectException(RuntimeException::class);
        (new RaW143StripePageCollector())->collect($this->attempt(),fn()=>['data'=>[],'has_more'=>true]);
    }
    public function test_repeated_cursor_rejected(): void {
        $this->expectException(RuntimeException::class);
        (new RaW143StripePageCollector())->collect($this->attempt(),fn()=>['data'=>[['id'=>'ch_1']],'has_more'=>true]);
    }
    public function test_page_limit_rejected(): void {
        $this->expectException(RuntimeException::class);
        (new RaW143StripePageCollector())->collect($this->attempt(),fn()=>['data'=>[['id'=>'ch_1']],'has_more'=>true],1);
    }
    public function test_malformed_page_rejected(): void {
        $this->expectException(RuntimeException::class);
        (new RaW143StripePageCollector())->collect($this->attempt(),fn()=>['data'=>[],'has_more'=>'no']);
    }
    public function test_fetch_exception_fail_closed(): void {
        $this->expectException(RuntimeException::class);
        (new RaW143StripePageCollector())->collect($this->attempt(),fn()=>throw new RuntimeException('api down'));
    }
    public function test_oversized_page_rejected(): void {
        $this->expectException(RuntimeException::class);
        (new RaW143StripePageCollector())->collect($this->attempt(),fn()=>['data'=>[['id'=>'a'],['id'=>'b']],'has_more'=>false],20,1);
    }
    public function test_refund_blocker_preserved(): void {
        $fetch=fn($kind)=>['data'=>$kind==='charges'?[$this->charge()]:($kind==='refunds'?[['id'=>'re_1','payment_intent'=>'pi_123','charge'=>'ch_1','livemode'=>false]]:[]),'has_more'=>false];
        $r=(new RaW143StripePageCollector())->collect($this->attempt(),$fetch);
        self::assertContains('refund_present',$r['audit']['blockers']);
        self::assertFalse($r['stock_release_authorized']);
    }
}
