<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedEvidenceFingerprintPreflight;
use App\Services\RaW143StripeSealedFingerprintVerificationPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedFingerprintVerificationPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedFingerprintVerificationPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f20_test');
        $db = $this->capsule->getConnection('f20_test');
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
        $this->subject = new RaW143StripeSealedFingerprintVerificationPreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f20_test'); }
    private function expected(): array { return ['shop_id'=>4,'attempt_id'=>17,'payment_intent_id'=>'pi_ABC123']; }
    private function pages(): array
    {
        return ['charges'=>[['data'=>[['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>false]],
            'refunds'=>[['data'=>[],'has_more'=>false]],'disputes'=>[['data'=>[],'has_more'=>false]]];
    }
    private function recorded(): array
    {
        $r = (new RaW143StripeSealedEvidenceFingerprintPreflight($this->db(), $this->crypt))
            ->inspect(4,17,$this->expected(),$this->pages());
        return ['version'=>$r['evidence_fingerprint_version'],'sha256'=>$r['evidence_fingerprint_sha256']];
    }
    private function check(?array $pages=null, ?array $recorded=null, ?array $expected=null, int $shop=4, int $attempt=17): array
    {
        return $this->subject->inspect($shop,$attempt,$expected ?? $this->expected(),$pages ?? $this->pages(),$recorded ?? $this->recorded());
    }
    private function rejects(array $recorded, ?array $pages=null, ?array $expected=null, int $shop=4, int $attempt=17): void
    {
        try { $this->check($pages,$recorded,$expected,$shop,$attempt); self::fail('Expected rejection'); }
        catch (RuntimeException $e) {
            self::assertSame('Sealed fingerprint verification preflight failed closed.',$e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }
    public function test_identical_snapshot_matches_without_authority(): void
    {
        $r=$this->check();
        self::assertTrue($r['recorded_fingerprint_matched']);
        self::assertFalse($r['fingerprint_mismatch_detected']);
        self::assertTrue($r['snapshot_consistent']);
        foreach (['recorded_fingerprint_untrusted','fingerprint_comparison_offline_only','sealed_array_only','read_only_preflight'] as $f) self::assertTrue($r[$f]);
        foreach (['fingerprint_match_proves_authenticity','fingerprint_match_proves_completeness','fingerprint_match_authorizes_settlement','network_requests_performed','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled','database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven'] as $f) self::assertFalse($r[$f]);
        self::assertArrayNotHasKey('pages',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_changed_amount_reports_mismatch(): void
    {
        $p=$this->pages();$p['charges'][0]['data'][0]['amount']=500;
        $r=$this->check(pages:$p);
        self::assertFalse($r['recorded_fingerprint_matched']);self::assertTrue($r['fingerprint_mismatch_detected']);
    }
    public function test_changed_status_reports_mismatch_and_blocker(): void
    {
        $p=$this->pages();$p['charges'][0]['data'][0]['status']='pending';
        $r=$this->check(pages:$p);
        self::assertTrue($r['fingerprint_mismatch_detected']);self::assertFalse($r['snapshot_consistent']);
        self::assertContains('charge_status_not_succeeded',$r['audit']['blockers']);
    }
    public function test_matching_fingerprint_on_inconsistent_evidence_does_not_grant_authority(): void
    {
        $p=$this->pages();$p['charges'][0]['data'][0]['status']='pending';
        $prior=(new RaW143StripeSealedEvidenceFingerprintPreflight($this->db(),$this->crypt))->inspect(4,17,$this->expected(),$p);
        $r=$this->check($p,['version'=>'w143-f19-v1','sha256'=>$prior['evidence_fingerprint_sha256']]);
        self::assertTrue($r['recorded_fingerprint_matched']);self::assertFalse($r['snapshot_consistent']);self::assertFalse($r['financial_settlement_verified']);
    }
    public function test_wrong_digest_reports_mismatch(): void
    {
        $r=$this->check(recorded:['version'=>'w143-f19-v1','sha256'=>str_repeat('0',64)]);
        self::assertTrue($r['fingerprint_mismatch_detected']);self::assertFalse($r['recorded_fingerprint_matched']);
    }
    public function test_version_mismatch_rejected(): void { $x=$this->recorded();$x['version']='w143-f20-v2';$this->rejects($x); }
    public function test_uppercase_digest_rejected(): void { $x=$this->recorded();$x['sha256']=strtoupper($x['sha256']);$this->rejects($x); }
    public function test_short_digest_rejected(): void { $x=$this->recorded();$x['sha256']='abc';$this->rejects($x); }
    public function test_extra_recorded_field_rejected(): void { $x=$this->recorded();$x['extra']=true;$this->rejects($x); }
    public function test_missing_recorded_field_rejected(): void { $x=$this->recorded();unset($x['sha256']);$this->rejects($x); }
    public function test_recorded_field_order_rejected(): void { $x=$this->recorded();$this->rejects(['sha256'=>$x['sha256'],'version'=>$x['version']]); }
    public function test_wrong_expected_identity_rejected(): void { $x=$this->expected();$x['payment_intent_id']='pi_WRONG';$this->rejects($this->recorded(),expected:$x); }
    public function test_cross_shop_rejected(): void { $this->rejects($this->recorded(),shop:4,attempt:18); }
    public function test_live_attempt_rejected(): void { $this->rejects($this->recorded(),expected:['shop_id'=>4,'attempt_id'=>19,'payment_intent_id'=>'pi_LIVE'],shop:4,attempt:19); }
    public function test_bad_ciphertext_rejected(): void { $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad']);$this->rejects(['version'=>'w143-f19-v1','sha256'=>str_repeat('0',64)]); }
    public function test_malformed_evidence_rejected(): void { $p=$this->pages();$p['charges'][0]['data'][0]['x']=new \stdClass();$this->rejects($this->recorded(),pages:$p); }
    public function test_no_database_mutation(): void
    {
        $beforeA=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeS=$this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->check();
        self::assertSame($beforeA,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeS,$this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
