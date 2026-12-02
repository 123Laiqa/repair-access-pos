<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedEvidenceFingerprintPreflight;
use App\Services\RaW143StripeSealedRecordedEnvelopePreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedRecordedEnvelopePreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedRecordedEnvelopePreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f21_test');
        $db = $this->capsule->getConnection('f21_test');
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
        $this->subject = new RaW143StripeSealedRecordedEnvelopePreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f21_test'); }
    private function expected(): array { return ['shop_id'=>4,'attempt_id'=>17,'payment_intent_id'=>'pi_ABC123']; }
    private function pages(): array { return ['charges'=>[['data'=>[['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>false]],'refunds'=>[['data'=>[],'has_more'=>false]],'disputes'=>[['data'=>[],'has_more'=>false]]]; }
    private function recorded(): array
    {
        $r = (new RaW143StripeSealedEvidenceFingerprintPreflight($this->db(), $this->crypt))
            ->inspect(4,17,$this->expected(),$this->pages());
        return ['version'=>$r['evidence_fingerprint_version'],'sha256'=>$r['evidence_fingerprint_sha256'],
            'identity'=>$this->expected(),'counts'=>$r['evidence_item_counts']];
    }
    private function check(?array $recorded=null, ?array $pages=null, ?array $expected=null, int $shop=4, int $attempt=17): array
    { return $this->subject->inspect($shop,$attempt,$expected ?? $this->expected(),$pages ?? $this->pages(),$recorded ?? $this->recorded()); }
    private function rejects(array $recorded, ?array $pages=null, ?array $expected=null, int $shop=4, int $attempt=17): void
    {
        try { $this->check($recorded,$pages,$expected,$shop,$attempt); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame('Sealed recorded envelope preflight failed closed.',$e->getMessage()); self::assertNull($e->getPrevious()); }
    }
    public function test_matching_envelope_has_no_authority(): void
    {
        $r=$this->check();
        self::assertTrue($r['recorded_envelope_identity_matched']);
        self::assertTrue($r['recorded_envelope_counts_matched']);
        self::assertFalse($r['recorded_envelope_mismatch_detected']);
        self::assertTrue($r['recorded_fingerprint_matched']);
        self::assertTrue($r['snapshot_consistent']);
        self::assertTrue($r['recorded_envelope_untrusted']);
        self::assertTrue($r['recorded_envelope_offline_only']);
        foreach (['envelope_proves_authenticity','envelope_proves_completeness','network_requests_performed','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled','database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven'] as $f) self::assertFalse($r[$f]);
        self::assertArrayNotHasKey('pages',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_changed_evidence_detects_digest_mismatch(): void
    { $p=$this->pages();$p['charges'][0]['data'][0]['amount']=500;$r=$this->check(pages:$p);self::assertTrue($r['recorded_envelope_mismatch_detected']);self::assertFalse($r['recorded_fingerprint_matched']); }
    public function test_changed_counts_detects_mismatch(): void
    { $x=$this->recorded();$x['counts']['charges']=2;$r=$this->check($x);self::assertFalse($r['recorded_envelope_counts_matched']);self::assertTrue($r['recorded_envelope_mismatch_detected']); }
    public function test_matching_inconsistent_evidence_still_blocked(): void
    { $p=$this->pages();$p['charges'][0]['data'][0]['status']='pending';$prior=(new RaW143StripeSealedEvidenceFingerprintPreflight($this->db(),$this->crypt))->inspect(4,17,$this->expected(),$p);$x=['version'=>'w143-f19-v1','sha256'=>$prior['evidence_fingerprint_sha256'],'identity'=>$this->expected(),'counts'=>$prior['evidence_item_counts']];$r=$this->check($x,$p);self::assertFalse($r['snapshot_consistent']);self::assertTrue($r['recorded_fingerprint_matched']);self::assertFalse($r['financial_settlement_verified']); }
    public function test_wrong_recorded_shop_rejected(): void { $x=$this->recorded();$x['identity']['shop_id']=5;$this->rejects($x); }
    public function test_wrong_recorded_attempt_rejected(): void { $x=$this->recorded();$x['identity']['attempt_id']=18;$this->rejects($x); }
    public function test_wrong_recorded_intent_rejected(): void { $x=$this->recorded();$x['identity']['payment_intent_id']='pi_WRONG';$this->rejects($x); }
    public function test_extra_recorded_field_rejected(): void { $x=$this->recorded();$x['extra']=true;$this->rejects($x); }
    public function test_missing_recorded_field_rejected(): void { $x=$this->recorded();unset($x['counts']);$this->rejects($x); }
    public function test_wrong_version_rejected(): void { $x=$this->recorded();$x['version']='v2';$this->rejects($x); }
    public function test_bad_digest_rejected(): void { $x=$this->recorded();$x['sha256']='ABC';$this->rejects($x); }
    public function test_negative_count_rejected(): void { $x=$this->recorded();$x['counts']['charges']=-1;$this->rejects($x); }
    public function test_string_count_rejected(): void { $x=$this->recorded();$x['counts']['charges']='1';$this->rejects($x); }
    public function test_cross_shop_rejected(): void { $this->rejects($this->recorded(),shop:4,attempt:18); }
    public function test_live_attempt_rejected(): void { $this->rejects($this->recorded(),shop:4,attempt:19); }
    public function test_bad_ciphertext_rejected(): void { $x=$this->recorded();$this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad']);$this->rejects($x); }
    public function test_object_evidence_rejected(): void { $x=$this->recorded();$p=$this->pages();$p['charges'][0]['data'][0]['x']=new \stdClass();$this->rejects($x,$p); }
    public function test_no_database_mutation(): void
    { $a=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();$s=$this->db()->table('ra_stripe_settings')->get()->toJson();$this->check();self::assertSame($a,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());self::assertSame($s,$this->db()->table('ra_stripe_settings')->get()->toJson()); }
}
