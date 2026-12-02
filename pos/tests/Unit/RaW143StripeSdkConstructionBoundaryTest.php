<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSdkConstructionBoundary;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSdkConstructionBoundaryTest extends TestCase
{
    private Capsule $capsule;
    private RaW143StripeSdkConstructionBoundary $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f11_test');
        $db = $this->capsule->getConnection('f11_test');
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
        $this->subject = new RaW143StripeSdkConstructionBoundary($db);
    }

    public function test_constructs_real_sdk_client_locally_without_exposing_it(): void
    {
        $seen = [];
        $r = $this->subject->inspect(4,17,function ($cipher) use (&$seen) { $seen[]=$cipher; return 'sk_test_VALID123'; });
        self::assertSame(['ciphertext-four'],$seen);
        self::assertTrue($r['sdk_client_constructed_locally']);
        self::assertFalse($r['network_requests_performed']);
        self::assertSame('test',$r['mode']);
        self::assertArrayNotHasKey('client',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
        self::assertStringNotContainsString('ciphertext-four',json_encode($r));
    }
    public function test_every_authority_remains_false(): void
    {
        $r=$this->subject->inspect(4,17,fn()=> 'sk_test_VALID123');
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
    }
    public function test_cross_shop_attempt_never_decrypts(): void
    {
        $called=false;
        try{$this->subject->inspect(4,18,function()use(&$called){$called=true;return 'sk_test_VALID123';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_live_attempt_never_decrypts(): void
    {
        $called=false;
        try{$this->subject->inspect(4,19,function()use(&$called){$called=true;return 'sk_test_VALID123';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_missing_attempt_never_decrypts(): void
    {
        $called=false;
        try{$this->subject->inspect(4,999,function()use(&$called){$called=true;return 'sk_test_VALID123';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_disabled_settings_never_decrypts(): void
    {
        $this->capsule->getConnection('f11_test')->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);
        $called=false;
        try{$this->subject->inspect(4,17,function()use(&$called){$called=true;return 'sk_test_VALID123';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_live_key_rejected_without_secret_in_exception(): void
    {
        try{$this->subject->inspect(4,17,fn()=> 'sk_live_PRIVATE-SENTINEL');self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertSame('SDK construction preflight failed closed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_decrypt_exception_is_sanitized(): void
    {
        try{$this->subject->inspect(4,17,fn()=>throw new RuntimeException('PRIVATE-SENTINEL'));self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertSame('SDK construction preflight failed closed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_invalid_shop_rejected_without_decrypt(): void
    {
        $called=false;
        try{$this->subject->inspect(0,17,function()use(&$called){$called=true;return 'sk_test_VALID123';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_preflight_does_not_mutate_database(): void
    {
        $db=$this->capsule->getConnection('f11_test');
        $beforeAttempts=$db->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeSettings=$db->table('ra_stripe_settings')->get()->toJson();
        $this->subject->inspect(4,17,fn()=> 'sk_test_VALID123');
        self::assertSame($beforeAttempts,$db->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeSettings,$db->table('ra_stripe_settings')->get()->toJson());
    }
}
