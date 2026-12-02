<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedCredentialPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedCredentialPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedCredentialPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f17_test');
        $db = $this->capsule->getConnection('f17_test');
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
            ['id'=>3,'ra_shop_id'=>4,'mode'=>'live','enabled'=>1,'secret_key_encrypted'=>$this->crypt->encryptString('sk_live_DANGER')],
        ]);
        $this->subject = new RaW143StripeSealedCredentialPreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f17_test'); }
    private function pages(): array
    {
        return [
            'charges'=>[['data'=>[['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>false]],
            'refunds'=>[['data'=>[],'has_more'=>false]],
            'disputes'=>[['data'=>[],'has_more'=>false]],
        ];
    }
    private function inspectSnapshot(?array $pages=null, int $shop=4, int $attempt=17, int $limit=20, int $size=100): array
    {
        return $this->subject->inspect($shop,$attempt,$pages ?? $this->pages(),$limit,$size);
    }
    private function rejects(int $shop=4, int $attempt=17, ?array $pages=null, int $limit=20, int $size=100): void
    {
        try { $this->inspectSnapshot($pages,$shop,$attempt,$limit,$size); self::fail('Expected rejection'); }
        catch (RuntimeException $e) {
            self::assertSame($shop<1 || $attempt<1 || $limit<1 || $limit>100 || $size<1 || $size>100
                ? 'Sealed credential preflight request rejected.' : 'Sealed credential preflight failed closed.', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }
    public function test_clean_sealed_evidence_remains_unauthorized(): void
    {
        $r=$this->inspectSnapshot();
        self::assertTrue($r['snapshot_consistent']);
        self::assertTrue($r['audit']['snapshot_consistent']);
        foreach (['sealed_array_only','no_client_or_callback_accepted','laravel_encryption_component_used','sdk_client_constructed_locally','supplied_evidence_untrusted','read_only_preflight'] as $flag) self::assertTrue($r[$flag]);
        self::assertFalse($r['network_requests_performed']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
        self::assertArrayNotHasKey('pages',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_negative_charge_amount_blocks(): void
    {
        $p=$this->pages(); $p['charges'][0]['data'][0]['amount']=-1;
        $r=$this->inspectSnapshot($p);
        self::assertFalse($r['snapshot_consistent']);
        self::assertContains('charge_invalid_amount',$r['audit']['blockers']);
    }
    public function test_pending_charge_blocks(): void
    {
        $p=$this->pages(); $p['charges'][0]['data'][0]['status']='pending';
        $r=$this->inspectSnapshot($p);
        self::assertFalse($r['snapshot_consistent']);
        self::assertContains('charge_status_not_succeeded',$r['audit']['blockers']);
    }
    public function test_refund_blocks(): void
    {
        $p=$this->pages(); $p['refunds'][0]['data'][]=['id'=>'re_123','payment_intent'=>'pi_ABC123','livemode'=>false,'charge'=>'ch_123'];
        $r=$this->inspectSnapshot($p);
        self::assertFalse($r['snapshot_consistent']);
        self::assertContains('refund_present',$r['audit']['blockers']);
    }
    public function test_incomplete_pagination_blocks(): void
    {
        $p=$this->pages(); $p['charges'][0]['has_more']=true;
        $r=$this->inspectSnapshot($p);
        self::assertFalse($r['snapshot_consistent']);
        self::assertContains('charges_pagination_incomplete',$r['audit']['blockers']);
    }
    public function test_cross_shop_rejected(): void { $this->rejects(4,18); }
    public function test_live_attempt_rejected(): void { $this->rejects(4,19); }
    public function test_missing_attempt_rejected(): void { $this->rejects(4,999); }
    public function test_invalid_shop_rejected(): void { $this->rejects(0,17); }
    public function test_disabled_test_settings_rejected(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]); $this->rejects();
    }
    public function test_corrupted_ciphertext_rejected(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad']); $this->rejects();
    }
    public function test_live_key_in_test_settings_rejected(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>$this->crypt->encryptString('sk_live_DANGER')]); $this->rejects();
    }
    public function test_wrong_encryption_key_rejected(): void
    {
        $other = new RaW143StripeSealedCredentialPreflight($this->db(), new Encrypter(random_bytes(32),'aes-256-cbc'));
        try { $other->inspect(4,17,$this->pages()); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame('Sealed credential preflight failed closed.',$e->getMessage()); self::assertNull($e->getPrevious()); }
    }
    public function test_object_evidence_rejected(): void
    {
        $p=$this->pages(); $p['charges'][0]['data'][0]['unexpected']=new \stdClass(); $this->rejects(pages:$p);
    }
    public function test_callable_evidence_rejected(): void
    {
        $p=$this->pages(); $p['charges'][0]['data'][0]['unexpected']=static fn()=>true; $this->rejects(pages:$p);
    }
    public function test_missing_evidence_kind_rejected(): void
    {
        $p=$this->pages(); unset($p['disputes']); $this->rejects(pages:$p);
    }
    public function test_invalid_page_bounds_rejected(): void { $this->rejects(limit:0); }
    public function test_no_database_mutation(): void
    {
        $beforeAttempts=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeSettings=$this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->inspectSnapshot();
        self::assertSame($beforeAttempts,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeSettings,$this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
