<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedEvidenceFingerprintPreflight;
use App\Services\RaW143StripeSealedIntegrityReceiptPreflight;
use App\Services\RaW143StripeSealedIntegrityReceiptVerificationPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedIntegrityReceiptVerificationPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedIntegrityReceiptVerificationPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f25_test');
        $db = $this->db();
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
        $this->subject = new RaW143StripeSealedIntegrityReceiptVerificationPreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f25_test'); }
    private function expected(): array { return ['shop_id'=>4,'attempt_id'=>17,'payment_intent_id'=>'pi_ABC123']; }
    private function pages(): array
    {
        return ['charges'=>[['data'=>[['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>false]],
            'refunds'=>[['data'=>[],'has_more'=>false]],'disputes'=>[['data'=>[],'has_more'=>false]]];
    }
    private function envelope(?array $pages=null): array
    {
        $r=(new RaW143StripeSealedEvidenceFingerprintPreflight($this->db(),$this->crypt))
            ->inspect(4,17,$this->expected(),$pages ?? $this->pages());
        return ['version'=>$r['evidence_fingerprint_version'],'sha256'=>$r['evidence_fingerprint_sha256'],
            'identity'=>$this->expected(),'counts'=>$r['evidence_item_counts']];
    }
    private function receipt(?array $pages=null): array
    {
        $p=$pages ?? $this->pages();
        return (new RaW143StripeSealedIntegrityReceiptPreflight($this->db(),$this->crypt))
            ->inspect(4,17,$this->expected(),$p,$this->envelope($p));
    }
    private function check(?array $receipt=null,?array $pages=null,?array $envelope=null,?array $expected=null,int $shop=4,int $attempt=17,int $pageLimit=20,int $pageSize=100): array
    {
        return $this->subject->inspect($shop,$attempt,$expected ?? $this->expected(),$pages ?? $this->pages(),
            $envelope ?? $this->envelope(),$receipt ?? $this->receipt(),$pageLimit,$pageSize);
    }
    private function rejects(array $receipt,?array $pages=null,?array $envelope=null,?array $expected=null,int $shop=4,int $attempt=17,int $pageLimit=20,int $pageSize=100): void
    {
        try { $this->check($receipt,$pages,$envelope,$expected,$shop,$attempt,$pageLimit,$pageSize); self::fail('Expected rejection'); }
        catch (RuntimeException $e) {
            self::assertSame('Sealed integrity receipt verification preflight failed closed.',$e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }
    public function test_matching_receipt_returns_allowlisted_offline_result(): void
    {
        $r=$this->check();
        self::assertSame('w143-f25-v1',$r['verification_version']);
        self::assertTrue($r['recorded_receipt_matched_fresh_offline_evidence']);
        self::assertTrue($r['recorded_receipt_untrusted']);
        self::assertSame($this->expected(),$r['identity']);
        self::assertSame(['charges'=>1,'refunds'=>0,'disputes'=>0],$r['evidence_item_counts']);
        self::assertCount(20,$r);
        foreach (['verification_proves_authenticity','verification_proves_completeness','network_requests_performed',
            'database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
            'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
            'handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
        self::assertArrayNotHasKey('audit',$r);
        self::assertArrayNotHasKey('pages',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_repeat_is_deterministic(): void { self::assertSame($this->check(),$this->check()); }
    public function test_tight_page_bounds_pass(): void { self::assertTrue($this->check(pageLimit:1,pageSize:1)['recorded_receipt_matched_fresh_offline_evidence']); }
    public function test_changed_evidence_fails_closed(): void { $p=$this->pages();$p['charges'][0]['data'][0]['amount']=500;$this->rejects($this->receipt(),$p); }
    public function test_changed_receipt_digest_fails_closed(): void { $x=$this->receipt();$x['evidence_fingerprint_sha256']=str_repeat('0',64);$this->rejects($x); }
    public function test_changed_receipt_counts_fails_closed(): void { $x=$this->receipt();$x['evidence_item_counts']['charges']=2;$this->rejects($x); }
    public function test_changed_receipt_identity_fails_closed(): void { $x=$this->receipt();$x['identity']['shop_id']=5;$this->rejects($x); }
    public function test_extra_receipt_field_fails_closed(): void { $x=$this->receipt();$x['extra']=true;$this->rejects($x); }
    public function test_missing_receipt_field_fails_closed(): void { $x=$this->receipt();unset($x['receipt_untrusted']);$this->rejects($x); }
    public function test_reordered_receipt_field_fails_closed(): void { $x=$this->receipt();$first=$x['receipt_version'];unset($x['receipt_version']);$x['receipt_version']=$first;$this->rejects($x); }
    public function test_receipt_claiming_authority_fails_closed(): void { $x=$this->receipt();$x['financial_settlement_verified']=true;$this->rejects($x); }
    public function test_receipt_claiming_network_fails_closed(): void { $x=$this->receipt();$x['network_requests_performed']=true;$this->rejects($x); }
    public function test_receipt_wrong_version_fails_closed(): void { $x=$this->receipt();$x['receipt_version']='w143-f24-v2';$this->rejects($x); }
    public function test_bad_envelope_fails_closed(): void { $e=$this->envelope();$e['sha256']=str_repeat('0',64);$this->rejects($this->receipt(),envelope:$e); }
    public function test_matching_but_inconsistent_evidence_fails_closed(): void
    {
        $p=$this->pages();$p['charges'][0]['data'][0]['status']='pending';
        $this->rejects($this->receipt(),$p,$this->envelope($p));
    }
    public function test_cross_shop_fails_closed(): void { $this->rejects($this->receipt(),shop:4,attempt:18); }
    public function test_live_attempt_fails_closed(): void { $this->rejects($this->receipt(),shop:4,attempt:19); }
    public function test_malformed_object_evidence_fails_closed(): void { $p=$this->pages();$p['charges'][0]['data'][0]['x']=new \stdClass();$this->rejects($this->receipt(),$p); }
    public function test_bad_ciphertext_fails_closed(): void { $receipt=$this->receipt(); $envelope=$this->envelope(); $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad']); $this->rejects($receipt,envelope:$envelope); }
    public function test_no_database_mutation(): void
    {
        $beforeA=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeS=$this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->check();
        self::assertSame($beforeA,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeS,$this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
