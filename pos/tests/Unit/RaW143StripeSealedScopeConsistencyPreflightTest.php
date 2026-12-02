<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedScopeConsistencyPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedScopeConsistencyPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedScopeConsistencyPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f18_test');
        $db = $this->capsule->getConnection('f18_test');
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
        $this->subject = new RaW143StripeSealedScopeConsistencyPreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f18_test'); }
    private function expected(): array { return ['shop_id'=>4,'attempt_id'=>17,'payment_intent_id'=>'pi_ABC123']; }
    private function pages(): array { return ['charges'=>[['data'=>[['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>false]],'refunds'=>[['data'=>[],'has_more'=>false]],'disputes'=>[['data'=>[],'has_more'=>false]]]; }
    private function inspectSnapshot(?array $expected=null, ?array $pages=null, int $shop=4, int $attempt=17): array
    { return $this->subject->inspect($shop,$attempt,$expected ?? $this->expected(),$pages ?? $this->pages()); }
    private function rejects(array $expected, ?array $pages=null, int $shop=4, int $attempt=17): void
    {
        try { $this->inspectSnapshot($expected,$pages,$shop,$attempt); self::fail('Expected rejection'); }
        catch (RuntimeException $e) {
            self::assertSame('Sealed scope consistency preflight failed closed.',$e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }
    public function test_clean_snapshot_has_scope_match_but_no_authority(): void
    {
        $r=$this->inspectSnapshot();
        self::assertTrue($r['snapshot_consistent']);
        self::assertTrue($r['expected_identity_matched_database']);
        self::assertTrue($r['supplied_expected_identity_untrusted']);
        self::assertTrue($r['scope_consistency_offline_only']);
        self::assertFalse($r['network_requests_performed']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
        self::assertArrayNotHasKey('pages',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_wrong_expected_shop_rejected(): void { $e=$this->expected();$e['shop_id']=5;$this->rejects($e); }
    public function test_wrong_expected_attempt_rejected(): void { $e=$this->expected();$e['attempt_id']=18;$this->rejects($e); }
    public function test_wrong_expected_intent_rejected(): void { $e=$this->expected();$e['payment_intent_id']='pi_WRONG';$this->rejects($e); }
    public function test_missing_expected_field_rejected(): void { $e=$this->expected();unset($e['payment_intent_id']);$this->rejects($e); }
    public function test_extra_expected_field_rejected(): void { $e=$this->expected();$e['extra']='x';$this->rejects($e); }
    public function test_expected_type_mismatch_rejected(): void { $e=$this->expected();$e['shop_id']='4';$this->rejects($e); }
    public function test_cross_shop_attempt_rejected(): void { $this->rejects($this->expected(),null,4,18); }
    public function test_live_attempt_rejected(): void { $e=['shop_id'=>4,'attempt_id'=>19,'payment_intent_id'=>'pi_LIVE123'];$this->rejects($e,null,4,19); }
    public function test_database_intent_changed_rejected(): void
    { $this->db()->table('ra_stripe_payment_attempts')->where('id',17)->update(['stripe_payment_intent_id'=>'pi_CHANGED']);$this->rejects($this->expected()); }
    public function test_disabled_settings_rejected(): void
    { $this->db()->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);$this->rejects($this->expected()); }
    public function test_bad_ciphertext_rejected(): void
    { $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad']);$this->rejects($this->expected()); }
    public function test_wrong_key_rejected(): void
    {
        $wrong = new RaW143StripeSealedScopeConsistencyPreflight($this->db(),new Encrypter(random_bytes(32),'aes-256-cbc'));
        try { $wrong->inspect(4,17,$this->expected(),$this->pages());self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame('Sealed scope consistency preflight failed closed.',$e->getMessage());self::assertNull($e->getPrevious()); }
    }
    public function test_mismatched_evidence_intent_is_blocked(): void
    {
        $p=$this->pages();$p['charges'][0]['data'][0]['payment_intent']='pi_OTHER';
        $r=$this->inspectSnapshot(pages:$p);
        self::assertFalse($r['snapshot_consistent']);
        self::assertContains('charge_identity_or_mode_mismatch',$r['audit']['blockers']);
    }
    public function test_refund_blocks_without_authority(): void
    {
        $p=$this->pages();$p['refunds'][0]['data'][]=['id'=>'re_123','payment_intent'=>'pi_ABC123','livemode'=>false,'charge'=>'ch_123'];
        $r=$this->inspectSnapshot(pages:$p);
        self::assertFalse($r['snapshot_consistent']);
        self::assertContains('refund_present',$r['audit']['blockers']);
        self::assertFalse($r['financial_settlement_verified']);
    }
    public function test_object_field_rejected(): void { $p=$this->pages();$p['charges'][0]['data'][0]['x']=new \stdClass();$this->rejects($this->expected(),$p); }
    public function test_no_database_mutation(): void
    {
        $beforeA=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeS=$this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->inspectSnapshot();
        self::assertSame($beforeA,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeS,$this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
