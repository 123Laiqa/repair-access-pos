<?php

namespace Tests\Unit;

use App\Services\RaW143StripeTestRetriever;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeTestRetrieverTest extends TestCase
{
    private function attempt(): array
    {
        return ['id' => 7, 'ra_shop_id' => 3, 'checkout_token' => 'token', 'mode' => 'test',
            'stripe_checkout_session_id' => 'cs_test_123', 'stripe_payment_intent_id' => 'pi_123',
            'amount_pence' => 1000, 'currency' => 'gbp'];
    }

    private function client(array $sessionChanges = [], array $intentChanges = []): object
    {
        $session = array_replace_recursive(['id' => 'cs_test_123', 'livemode' => false,
            'payment_intent' => 'pi_123', 'metadata' => ['ra_shop_id' => '3', 'ra_attempt_id' => '7', 'ra_checkout_token' => 'token'],
            'amount_total' => 1000, 'currency' => 'gbp', 'status' => 'complete', 'payment_status' => 'paid'], $sessionChanges);
        $intent = array_replace_recursive(['id' => 'pi_123', 'livemode' => false,
            'metadata' => ['ra_shop_id' => '3', 'ra_attempt_id' => '7'],
            'amount' => 1000, 'amount_received' => 1000, 'currency' => 'gbp', 'status' => 'succeeded'], $intentChanges);
        $resource = static fn(array $data): object => new class($data) {
            public function __construct(private array $data) {}
            public function toArray(): array { return $this->data; }
        };
        return (object) [
            'checkout' => (object) ['sessions' => new class($resource($session)) {
                public function __construct(private object $result) {}
                public function retrieve(string $id, array $options): object { return $this->result; }
            }],
            'paymentIntents' => new class($resource($intent)) {
                public function __construct(private object $result) {}
                public function retrieve(string $id, array $options): object { return $this->result; }
            },
        ];
    }

    public function test_valid_test_snapshots_still_fail_closed(): void
    {
        $r = (new RaW143StripeTestRetriever())->retrieve($this->attempt(), $this->client());
        self::assertTrue($r['retrieval_performed']);
        self::assertTrue($r['evidence']['shop_matches']);
        self::assertFalse($r['evidence']['server_retrieved']);
        self::assertFalse($r['policy']['evidence_consistent']);
        self::assertFalse($r['stock_release_authorized']);
        self::assertFalse($r['handover_authorized']);
    }

    public function test_live_attempt_rejected_before_client_call(): void
    {
        $a = $this->attempt(); $a['mode'] = 'live';
        $this->expectException(InvalidArgumentException::class);
        (new RaW143StripeTestRetriever())->retrieve($a, new \stdClass());
    }

    public function test_live_session_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeTestRetriever())->retrieve($this->attempt(), $this->client(['livemode' => true]));
    }

    public function test_live_intent_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeTestRetriever())->retrieve($this->attempt(), $this->client([], ['livemode' => true]));
    }

    public function test_conflicting_metadata_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeTestRetriever())->retrieve($this->attempt(), $this->client(['metadata' => ['shop_id' => '99']]));
    }

    public function test_wrong_session_id_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeTestRetriever())->retrieve($this->attempt(), $this->client(['id' => 'cs_test_other']));
    }

    public function test_wrong_intent_id_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new RaW143StripeTestRetriever())->retrieve($this->attempt(), $this->client([], ['id' => 'pi_other']));
    }
}
