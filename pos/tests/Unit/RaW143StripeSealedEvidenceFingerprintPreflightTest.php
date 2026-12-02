<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedEvidenceFingerprintPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedEvidenceFingerprintPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedEvidenceFingerprintPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f19_test');
        $db = $this->capsule->getConnection('f19_test');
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
            ['id'=>18,'ra_shop_id'=>5,'mode'=>'test','stripe_payment_intent_id'=>'pi_OTHER','stripe_checkout_session_id'=>'cs_test_OTHER'],
            ['id'=>19,'ra_shop_id'=>4,'mode'=>'live','stripe_payment_intent_id'=>'pi_LIVE','stripe_checkout_session_id'=>'cs_live_LIVE'],
        ]);
        $db->table('ra_stripe_settings')->insert([
            ['id'=>1,'ra_shop_id'=>4,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>$this->crypt->encryptString('sk_test_VALID123')],
            ['id'=>2,'ra_shop_id'=>5,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>$this->crypt->encryptString('sk_test_OTHER456')],
        ]);
        $this->subject = new RaW143StripeSealedEvidenceFingerprintPreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f19_test'); }
    private function expected(): array { return ['shop_id'=>4,'attempt_id'=>17,'payment_intent_id'=>'pi_ABC123']; }
    private function pages(): array
    {
        return ['charges'=>[['data'=>[['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>false]],
            'refunds'=>[['data'=>[],'has_more'=>false]],'disputes'=>[['data'=>[],'has_more'=>false]]];
    }
    private function inspectSnapshot(?array $expected=null, ?array $pages=null, int $shop=4, int $attempt=17): array
    { return $this->subject->inspect($shop,$attempt,$expected ?? $this->expected(),$pages ?? $this->pages()); }
    private function rejects(array $expected, array $pages, int $shop=4, int $attempt=17): void
    {
        try { $this->subject->inspect($shop,$attempt,$expected,$pages); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame('Sealed evidence fingerprint preflight failed closed.',$e->getMessage()); self::assertNull($e->getPrevious()); }
    }
    public function test_clean_fingerprint_has_no_authority(): void
    {
        $r=$this->inspectSnapshot();
        self::assertTrue($r['snapshot_consistent']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$r['evidence_fingerprint_sha256']);
        self::assertSame('w143-f19-v1',$r['evidence_fingerprint_version']);
        self::assertSame(['charges'=>1,'refunds'=>0,'disputes'=>0],$r['evidence_item_counts']);
        self::assertTrue($r['evidence_fingerprint_untrusted']);
        self::assertFalse($r['fingerprint_proves_authenticity']);
        self::assertFalse($r['fingerprint_proves_completeness']);
        self::assertFalse($r['network_requests_performed']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
        self::assertArrayNotHasKey('pages',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_identical_snapshots_have_same_fingerprint(): void
    { self::assertSame($this->inspectSnapshot()['evidence_fingerprint_sha256'],$this->inspectSnapshot()['evidence_fingerprint_sha256']); }
    public function test_evidence_field_change_changes_fingerprint(): void
    {
        $p=$this->pages(); $p['charges'][0]['data'][0]['amount']=500;
        self::assertNotSame($this->inspectSnapshot()['evidence_fingerprint_sha256'],$this->inspectSnapshot(pages:$p)['evidence_fingerprint_sha256']);
    }
    public function test_inconsistent_evidence_still_gets_untrusted_fingerprint(): void
    {
        $p=$this->pages(); $p['charges'][0]['data'][0]['status']='pending';
        $r=$this->inspectSnapshot(pages:$p);
        self::assertFalse($r['snapshot_consistent']); self::assertContains('charge_status_not_succeeded',$r['audit']['blockers']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$r['evidence_fingerprint_sha256']);
        self::assertFalse($r['financial_settlement_verified']);
    }
    public function test_refund_changes_counts_and_blocks(): void
    {
        $p=$this->pages(); $p['refunds'][0]['data'][]=['id'=>'re_123','payment_intent'=>'pi_ABC123','livemode'=>false,'charge'=>'ch_123'];
        $r=$this->inspectSnapshot(pages:$p);
        self::assertSame(1,$r['evidence_item_counts']['refunds']); self::assertFalse($r['snapshot_consistent']);
    }
    public function test_wrong_expected_intent_rejected(): void
    { $e=$this->expected();$e['payment_intent_id']='pi_WRONG';$this->rejects($e,$this->pages()); }
    public function test_cross_shop_rejected(): void
    { $this->rejects($this->expected(),$this->pages(),4,18); }
    public function test_live_attempt_rejected(): void
    { $this->rejects(['shop_id'=>4,'attempt_id'=>19,'payment_intent_id'=>'pi_LIVE'],$this->pages(),4,19); }
    public function test_object_evidence_rejected(): void
    { $p=$this->pages();$p['charges'][0]['data'][0]['x']=new \stdClass();$this->rejects($this->expected(),$p); }
    public function test_invalid_pagination_rejected(): void
    { $p=$this->pages();unset($p['disputes']);$this->rejects($this->expected(),$p); }
    public function test_disabled_settings_rejected(): void
    { $this->db()->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);$this->rejects($this->expected(),$this->pages()); }
    public function test_bad_ciphertext_rejected(): void
    { $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad']);$this->rejects($this->expected(),$this->pages()); }
    public function test_byte_limit_rejected(): void
    { $p=$this->pages();$p['charges'][0]['data'][0]['large']=str_repeat('x',1048576);$this->rejects($this->expected(),$p); }
    public function test_no_database_mutation(): void
    {
        $beforeA=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeS=$this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->inspectSnapshot();
        self::assertSame($beforeA,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeS,$this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
