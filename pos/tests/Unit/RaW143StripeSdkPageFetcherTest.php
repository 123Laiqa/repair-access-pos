<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSdkPageFetcher;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSdkPageFetcherTest extends TestCase
{
    private function client(string $kind, array $page, ?array &$captured = null): object
    {
        $service = new class($page, $captured) {
            public function __construct(private array $page, private mixed &$captured) {}
            public function all(array $params): array { $this->captured = $params; return $this->page; }
        };
        return (object) [$kind => $service];
    }
    private function item(string $kind): array
    {
        return ['id'=>['charges'=>'ch_123','refunds'=>'re_123','disputes'=>'dp_123'][$kind], 'payment_intent'=>'pi_123','livemode'=>false];
    }
    public function test_all_three_list_methods(): void
    {
        foreach (['charges','refunds','disputes'] as $kind) {
            $params = null;
            $r = (new RaW143StripeSdkPageFetcher())->fetch($this->client($kind, ['data'=>[$this->item($kind)],'has_more'=>false], $params),$kind,'pi_123',null,10);
            self::assertCount(1,$r['data']);
            self::assertSame(['payment_intent'=>'pi_123','limit'=>10],$params);
        }
    }
    public function test_cursor_is_passed(): void
    {
        $params = null;
        (new RaW143StripeSdkPageFetcher())->fetch($this->client('charges',['data'=>[],'has_more'=>false],$params),'charges','pi_123','ch_100',20);
        self::assertSame('ch_100',$params['starting_after']);
    }
    public function test_live_item_rejected(): void
    {
        $item=$this->item('charges'); $item['livemode']=true;
        $this->expectException(RuntimeException::class);
        (new RaW143StripeSdkPageFetcher())->fetch($this->client('charges',['data'=>[$item],'has_more'=>false]),'charges','pi_123',null,10);
    }
    public function test_wrong_payment_intent_rejected(): void
    {
        $item=$this->item('refunds'); $item['payment_intent']='pi_other';
        $this->expectException(RuntimeException::class);
        (new RaW143StripeSdkPageFetcher())->fetch($this->client('refunds',['data'=>[$item],'has_more'=>false]),'refunds','pi_123',null,10);
    }
    public function test_malformed_collection_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeSdkPageFetcher())->fetch($this->client('disputes',['data'=>[],'has_more'=>'no']),'disputes','pi_123',null,10);
    }
    public function test_invalid_cursor_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RaW143StripeSdkPageFetcher())->fetch(new \stdClass(),'charges','pi_123','re_1',10);
    }
    public function test_invalid_limit_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new RaW143StripeSdkPageFetcher())->fetch(new \stdClass(),'charges','pi_123',null,101);
    }
    public function test_sdk_error_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeSdkPageFetcher())->fetch(new \stdClass(),'charges','pi_123',null,10);
    }
    public function test_wrong_resource_prefix_rejected(): void
    {
        $item=$this->item('charges'); $item['id']='re_123';
        $this->expectException(RuntimeException::class);
        (new RaW143StripeSdkPageFetcher())->fetch($this->client('charges',['data'=>[$item],'has_more'=>false]),'charges','pi_123',null,10);
    }
    public function test_no_pagination_claim_is_made(): void
    {
        $r=(new RaW143StripeSdkPageFetcher())->fetch($this->client('charges',['data'=>[],'has_more'=>true]),'charges','pi_123',null,10);
        self::assertTrue($r['has_more']);
        self::assertSame([], $r['data']);
    }
}
