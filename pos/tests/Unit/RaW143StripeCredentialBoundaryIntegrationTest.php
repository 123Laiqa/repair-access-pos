<?php
namespace Tests\Unit;

use App\Services\RaW143StripeCredentialBoundaryIntegration;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeCredentialBoundaryIntegrationTest extends TestCase
{
    private Capsule $capsule;
    private RaW143StripeCredentialBoundaryIntegration $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f10_test');
        $db = $this->capsule->getConnection('f10_test');
        $db->getSchemaBuilder()->create('ra_stripe_payment_attempts', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->string('stripe_payment_intent_id')->nullable(); $t->string('stripe_checkout_session_id')->nullable();
        });
        $db->getSchemaBuilder()->create('ra_stripe_settings', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->boolean('enabled'); $t->text('secret_key_encrypted')->nullable();
        });
        $db->table('ra_stripe_payment_attempts')->insert([
            ['id'=>17,'ra_shop_id'=>4,'mode'=>'test','stripe_payment_intent_id'=>'pi_ABC123','stripe_checkout_session_id'=>'cs_test_ABC123'],
            ['id'=>18,'ra_shop_id'=>5,'mode'=>'test','stripe_payment_intent_id'=>'pi_DEF456','stripe_checkout_session_id'=>'cs_test_DEF456'],
            ['id'=>19,'ra_shop_id'=>4,'mode'=>'live','stripe_payment_intent_id'=>'pi_LIVE123','stripe_checkout_session_id'=>'cs_live_LIVE123'],
        ]);
        $db->table('ra_stripe_settings')->insert([
            ['id'=>1,'ra_shop_id'=>4,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>'ciphertext-four'],
            ['id'=>2,'ra_shop_id'=>5,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>'ciphertext-five'],
            ['id'=>3,'ra_shop_id'=>4,'mode'=>'live','enabled'=>1,'secret_key_encrypted'=>'ciphertext-live'],
        ]);
        $this->subject = new RaW143StripeCredentialBoundaryIntegration($db);
    }

    private function client(): object
    {
        $client = new \stdClass();
        foreach (['charges','refunds','disputes'] as $kind) {
            $client->{$kind} = new class {
                public function all(array $params): array { return ['data'=>[], 'has_more'=>false]; }
            };
        }
        return $client;
    }

    private function evaluateScenario(int $shop=4, int $attempt=17, ?callable $decrypt=null, ?callable $builder=null): array
    {
        return $this->subject->evaluate($shop,$attempt,$decrypt ?? fn($cipher)=>'sk_test_VALID123', $builder ?? fn($secret)=>$this->client());
    }

    public function test_valid_scope_uses_decrypted_test_key_and_keeps_all_authorities_false(): void
    {
        $seen=[];
        $result=$this->evaluateScenario(decrypt:function($cipher)use(&$seen){$seen[]=['decrypt',$cipher];return 'sk_test_VALID123';},builder:function($secret)use(&$seen){$seen[]=['build',$secret];return $this->client();});
        self::assertSame([['decrypt','ciphertext-four'],['build','sk_test_VALID123']],$seen);
        self::assertSame(4,$result['shop_id']);
        self::assertTrue($result['credential_boundary_test_only']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($result[$flag]);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($result));
        self::assertStringNotContainsString('ciphertext-four',json_encode($result));
    }
    public function test_cross_shop_attempt_never_decrypts_or_builds(): void
    {
        $called=0;
        try{$this->evaluateScenario(attempt:18,decrypt:function()use(&$called){$called++;return 'sk_test_VALID';},builder:function()use(&$called){$called++;return $this->client();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertSame(0,$called);}
    }
    public function test_live_attempt_never_decrypts(): void
    {
        $called=false;
        try{$this->evaluateScenario(attempt:19,decrypt:function()use(&$called){$called=true;return 'sk_test_VALID';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_missing_attempt_never_decrypts(): void
    {
        $called=false;
        try{$this->evaluateScenario(attempt:999,decrypt:function()use(&$called){$called=true;return 'sk_test_VALID';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_disabled_settings_never_decrypts(): void
    {
        $this->capsule->getConnection('f10_test')->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);
        $called=false;
        try{$this->evaluateScenario(decrypt:function()use(&$called){$called=true;return 'sk_test_VALID';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_live_key_never_reaches_builder(): void
    {
        $called=false;
        try{$this->evaluateScenario(decrypt:fn()=> 'sk_live_DANGER',builder:function()use(&$called){$called=true;return $this->client();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_decrypt_failure_does_not_leak_exception(): void
    {
        try{$this->evaluateScenario(decrypt:fn()=>throw new RuntimeException('PRIVATE-KEY-SENTINEL'));self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertSame('Credential boundary integration failed closed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_builder_failure_does_not_leak_exception(): void
    {
        try{$this->evaluateScenario(builder:fn()=>throw new RuntimeException('PRIVATE-KEY-SENTINEL'));self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertSame('Credential boundary integration failed closed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_invalid_bounds_reject_before_decrypt(): void
    {
        $called=false;
        try{$this->subject->evaluate(4,17,function()use(&$called){$called=true;return 'sk_test_VALID';},fn()=> $this->client(),20,101);self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_no_database_mutation(): void
    {
        $db=$this->capsule->getConnection('f10_test');
        $before=$db->table('ra_stripe_payment_attempts')->get()->toJson();
        $this->evaluateScenario();
        self::assertSame($before,$db->table('ra_stripe_payment_attempts')->get()->toJson());
    }
}
