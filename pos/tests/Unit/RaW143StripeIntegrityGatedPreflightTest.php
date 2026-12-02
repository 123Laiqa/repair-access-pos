<?php
namespace Tests\Unit;

use App\Services\RaW143StripeIntegrityGatedPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeIntegrityGatedPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeIntegrityGatedPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f15_test');
        $db = $this->capsule->getConnection('f15_test');
        $db->getSchemaBuilder()->create('ra_stripe_payment_attempts', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->string('stripe_payment_intent_id')->nullable(); $t->string('stripe_checkout_session_id')->nullable();
        });
        $db->getSchemaBuilder()->create('ra_stripe_settings', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->boolean('enabled'); $t->text('secret_key_encrypted')->nullable();
        });
        $this->crypt = new Encrypter(random_bytes(32), 'aes-256-cbc');
        $db->table('ra_stripe_payment_attempts')->insert([
            ['id'=>17,'ra_shop_id'=>4,'mode'=>'test','stripe_payment_intent_id'=>'pi_ABC123','stripe_checkout_session_id'=>'cs_test_ABC123'],
            ['id'=>18,'ra_shop_id'=>5,'mode'=>'test','stripe_payment_intent_id'=>'pi_DEF456','stripe_checkout_session_id'=>'cs_test_DEF456'],
            ['id'=>19,'ra_shop_id'=>4,'mode'=>'live','stripe_payment_intent_id'=>'pi_LIVE123','stripe_checkout_session_id'=>'cs_live_LIVE123'],
        ]);
        $db->table('ra_stripe_settings')->insert([
            ['id'=>1,'ra_shop_id'=>4,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>$this->crypt->encryptString('sk_test_VALID123')],
            ['id'=>2,'ra_shop_id'=>5,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>$this->crypt->encryptString('sk_test_OTHER456')],
        ]);
        $this->subject = new RaW143StripeIntegrityGatedPreflight($db, $this->crypt);
    }

    private function mock(?array $charge = null, ?array $refund = null): object
    {
        $charge ??= ['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0];
        $client = new \stdClass();
        foreach (['charges'=>[$charge], 'refunds'=>$refund===null?[]:[$refund], 'disputes'=>[]] as $kind=>$items) {
            $client->{$kind} = new class($items) {
                public function __construct(private array $items) {}
                public function all(array $params): array { return ['data'=>$this->items,'has_more'=>false]; }
            };
        }
        return $client;
    }
    private function inspect(?callable $factory=null): array
    {
        return $this->subject->inspect(4,17,$factory ?? fn()=> $this->mock());
    }
    private function rejects(int $shop, int $attempt, ?callable $factory=null): void
    {
        try { $this->subject->inspect($shop,$attempt,$factory ?? fn()=> $this->mock()); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertNull($e->getPrevious()); }
    }
    public function test_clean_mock_snapshot_passes_integrity_without_authority(): void
    {
        $r=$this->inspect();
        self::assertTrue($r['audit']['snapshot_consistent']);
        self::assertTrue($r['integrity_snapshot_consistent']);
        self::assertTrue($r['integrity_gate_applied_to_consumed_pages']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
        self::assertFalse($r['network_requests_performed']);
    }
    public function test_invalid_charge_amount_blocks_only_at_integrity_layer(): void
    {
        $charge=['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0,'amount'=>-1];
        $r=$this->inspect(fn()=> $this->mock($charge));
        self::assertFalse($r['audit']['snapshot_consistent']);
        self::assertFalse($r['integrity_snapshot_consistent']);
        self::assertContains('charge_invalid_amount',$r['audit']['blockers']);
    }
    public function test_pending_charge_blocks(): void
    {
        $charge=['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0,'status'=>'pending'];
        $r=$this->inspect(fn()=> $this->mock($charge));
        self::assertContains('charge_status_not_succeeded',$r['audit']['blockers']);
        self::assertFalse($r['audit']['snapshot_consistent']);
    }
    public function test_refund_stays_blocked(): void
    {
        $refund=['id'=>'re_123','payment_intent'=>'pi_ABC123','livemode'=>false,'charge'=>'ch_123'];
        $r=$this->inspect(fn()=> $this->mock(null,$refund));
        self::assertContains('refund_present',$r['audit']['blockers']);
        self::assertFalse($r['audit']['snapshot_consistent']);
    }
    public function test_cross_shop_attempt_rejected(): void { $this->rejects(4,18); }
    public function test_live_attempt_rejected(): void { $this->rejects(4,19); }
    public function test_disabled_settings_rejected(): void
    {
        $this->capsule->getConnection('f15_test')->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);
        $this->rejects(4,17);
    }
    public function test_invalid_shop_rejected(): void { $this->rejects(0,17); }
    public function test_real_sdk_mock_rejected(): void { $this->rejects(4,17,fn()=>new \Stripe\StripeClient('sk_test_VALID123')); }
    public function test_mock_exception_sanitized(): void
    {
        try { $this->inspect(fn()=>throw new RuntimeException('SECRET-SENTINEL')); self::fail('Expected rejection'); }
        catch (RuntimeException $e) {
            self::assertSame('Integrity-gated preflight failed closed.',$e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }
    public function test_no_database_mutation(): void
    {
        $db=$this->capsule->getConnection('f15_test');
        $before=$db->table('ra_stripe_payment_attempts')->get()->toJson();
        $this->inspect();
        self::assertSame($before,$db->table('ra_stripe_payment_attempts')->get()->toJson());
    }
}
