<?php
namespace Tests\Unit;

use App\Services\RaW143StripeDatabaseBoundaryIntegration;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeDatabaseBoundaryIntegrationTest extends TestCase
{
    private Capsule $capsule;
    private RaW143StripeDatabaseBoundaryIntegration $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f8_test');
        $db = $this->capsule->getConnection('f8_test');
        $schema = $db->getSchemaBuilder();
        $schema->create('ra_stripe_payment_attempts', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->string('stripe_payment_intent_id')->nullable(); $t->string('stripe_checkout_session_id')->nullable();
        });
        $schema->create('ra_stripe_settings', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->boolean('enabled'); $t->text('secret_key_encrypted')->nullable();
        });
        $db->table('ra_stripe_payment_attempts')->insert([
            ['id'=>17,'ra_shop_id'=>4,'mode'=>'test','stripe_payment_intent_id'=>'pi_ABC123','stripe_checkout_session_id'=>'cs_test_ABC123'],
            ['id'=>18,'ra_shop_id'=>5,'mode'=>'test','stripe_payment_intent_id'=>'pi_DEF456','stripe_checkout_session_id'=>'cs_test_DEF456'],
            ['id'=>19,'ra_shop_id'=>4,'mode'=>'live','stripe_payment_intent_id'=>'pi_LIVE123','stripe_checkout_session_id'=>'cs_live_LIVE123'],
        ]);
        $db->table('ra_stripe_settings')->insert([
            ['id'=>1,'ra_shop_id'=>4,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>'encrypted-placeholder'],
            ['id'=>2,'ra_shop_id'=>5,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>'encrypted-other'],
            ['id'=>3,'ra_shop_id'=>4,'mode'=>'live','enabled'=>1,'secret_key_encrypted'=>'live-placeholder'],
        ]);
        $this->service = new RaW143StripeDatabaseBoundaryIntegration($db);
    }

    private function client(?array &$calls = null, bool $charge = false): object
    {
        $client = new \stdClass();
        foreach (['charges','refunds','disputes'] as $kind) {
            $data = $kind === 'charges' && $charge
                ? [['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]] : [];
            $client->{$kind} = new class($kind, $data, $calls) {
                public function __construct(private string $kind, private array $data, private mixed &$calls) {}
                public function all(array $params): array { $this->calls[] = [$this->kind,$params]; return ['data'=>$this->data,'has_more'=>false]; }
            };
        }
        return $client;
    }

    private function evaluateScenario(int $shop=4, int $attempt=17, ?callable $factory=null, int $size=100): array
    {
        return $this->service->evaluate($shop,$attempt,$factory ?? fn()=> $this->client(),20,$size);
    }

    public function test_scoped_db_snapshot_is_read_only_and_never_authorizes(): void
    {
        $db=$this->capsule->getConnection('f8_test');
        $before=$db->table('ra_stripe_payment_attempts')->get()->toJson();
        $r=$this->evaluateScenario();
        self::assertSame(4,$r['shop_id']); self::assertSame(17,$r['attempt_id']);
        self::assertTrue($r['read_only_integration']);
        self::assertFalse($r['audit']['snapshot_consistent']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $key) self::assertFalse($r[$key]);
        self::assertSame($before,$db->table('ra_stripe_payment_attempts')->get()->toJson());
    }
    public function test_complete_mock_evidence_does_not_authorize(): void
    {
        $r=$this->evaluateScenario(factory:fn()=> $this->client(charge:true));
        self::assertTrue($r['audit']['snapshot_consistent']); self::assertFalse($r['financial_settlement_verified']); self::assertFalse($r['handover_authorized']);
    }
    public function test_client_is_created_only_after_scoped_reads(): void
    {
        $calls=0;
        $r=$this->evaluateScenario(factory:function($shop,$mode) use (&$calls) { $calls++; self::assertSame(4,$shop); self::assertSame('test',$mode); return $this->client(); });
        self::assertSame(1,$calls); self::assertSame('test',$r['mode']);
    }
    public function test_evidence_calls_are_filtered_to_payment_intent(): void
    {
        $calls=[]; $this->evaluateScenario(factory:function() use (&$calls) { return $this->client($calls); });
        self::assertCount(3,$calls);
        foreach ($calls as $call) self::assertSame(['payment_intent'=>'pi_ABC123','limit'=>100],$call[1]);
    }
    public function test_cross_shop_attempt_never_creates_client(): void
    {
        $called=false;
        try { $this->evaluateScenario(attempt:18,factory:function()use(&$called){$called=true;return $this->client();}); self::fail('Expected rejection'); }
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_live_attempt_never_creates_client(): void
    {
        $called=false;
        try { $this->evaluateScenario(attempt:19,factory:function()use(&$called){$called=true;return $this->client();}); self::fail('Expected rejection'); }
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_missing_attempt_never_creates_client(): void
    {
        $called=false;
        try { $this->evaluateScenario(attempt:999,factory:function()use(&$called){$called=true;return $this->client();}); self::fail('Expected rejection'); }
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_disabled_settings_never_creates_client(): void
    {
        $this->capsule->getConnection('f8_test')->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);
        $called=false;
        try { $this->evaluateScenario(factory:function()use(&$called){$called=true;return $this->client();}); self::fail('Expected rejection'); }
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_empty_key_never_creates_client(): void
    {
        $this->capsule->getConnection('f8_test')->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'']);
        $called=false;
        try { $this->evaluateScenario(factory:function()use(&$called){$called=true;return $this->client();}); self::fail('Expected rejection'); }
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_client_factory_error_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->evaluateScenario(factory:fn()=>throw new RuntimeException('Mock failure'));
    }
    public function test_malformed_client_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        $this->evaluateScenario(factory:fn()=>new \stdClass());
    }
    public function test_invalid_bounds_rejected_before_client(): void
    {
        $called=false;
        try { $this->evaluateScenario(factory:function()use(&$called){$called=true;return $this->client();},size:101);self::fail('Expected rejection'); }
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_invalid_shop_id_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);$this->evaluateScenario(shop:0);
    }
    public function test_wrong_shop_settings_never_creates_client(): void
    {
        $this->capsule->getConnection('f8_test')->table('ra_stripe_settings')->where('id',1)->delete();
        $called=false;
        try { $this->evaluateScenario(factory:function()use(&$called){$called=true;return $this->client();});self::fail('Expected rejection'); }
        catch(RuntimeException $e){self::assertFalse($called);}
    }
}
