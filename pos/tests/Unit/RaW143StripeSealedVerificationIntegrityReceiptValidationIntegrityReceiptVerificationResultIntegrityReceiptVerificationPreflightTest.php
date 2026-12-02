<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedEvidenceFingerprintPreflight;
use App\Services\RaW143StripeSealedIntegrityReceiptPreflight;
use App\Services\RaW143StripeSealedVerificationIntegrityReceiptPreflight;
use App\Services\RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptVerificationPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptVerificationPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptVerificationPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f36_test');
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
        $this->subject = new RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptVerificationPreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f36_test'); }
    private function expected(): array { return ['shop_id'=>4,'attempt_id'=>17,'payment_intent_id'=>'pi_ABC123']; }
    private function pages(): array
    {
        return ['charges'=>[['data'=>[['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]],'has_more'=>false]],
            'refunds'=>[['data'=>[],'has_more'=>false]],'disputes'=>[['data'=>[],'has_more'=>false]]];
    }
    private function envelope(?array $pages=null): array
    {
        $p=$pages ?? $this->pages();
        $r=(new RaW143StripeSealedEvidenceFingerprintPreflight($this->db(),$this->crypt))->inspect(4,17,$this->expected(),$p);
        return ['version'=>$r['evidence_fingerprint_version'],'sha256'=>$r['evidence_fingerprint_sha256'],
            'identity'=>$this->expected(),'counts'=>$r['evidence_item_counts']];
    }
    private function f24(?array $pages=null): array
    {
        $p=$pages ?? $this->pages();
        return (new RaW143StripeSealedIntegrityReceiptPreflight($this->db(),$this->crypt))
            ->inspect(4,17,$this->expected(),$p,$this->envelope($p));
    }
    private function f28(?array $pages=null, int $pageLimit=20, int $pageSize=100): array
    {
        $p=$pages ?? $this->pages();
        return (new RaW143StripeSealedVerificationIntegrityReceiptPreflight($this->db(),$this->crypt))
            ->inspect(4,17,$this->expected(),$p,$this->envelope($p),$this->f24($p),$pageLimit,$pageSize);
    }
    private function f32(?array $pages=null, int $pageLimit=20, int $pageSize=100): array
    {
        $p=$pages ?? $this->pages();
        return (new \App\Services\RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptPreflight($this->db(),$this->crypt))
            ->inspect(4,17,$this->expected(),$p,$this->envelope($p),$this->f24($p),$this->f28($p,$pageLimit,$pageSize),$pageLimit,$pageSize);
    }
    private function f35(?array $pages=null, int $pageLimit=20, int $pageSize=100): array
    {
        $p=$pages ?? $this->pages();
        return (new \App\Services\RaW143StripeSealedVerificationIntegrityReceiptValidationIntegrityReceiptVerificationResultIntegrityReceiptPreflight($this->db(),$this->crypt))
            ->inspect(4,17,$this->expected(),$p,$this->envelope($p),$this->f24($p),$this->f28($p,$pageLimit,$pageSize),$this->f32($p,$pageLimit,$pageSize),$pageLimit,$pageSize);
    }

    private function check(?array $f28=null,?array $f32=null,?array $f35=null,?array $pages=null,?array $envelope=null,?array $f24=null,?array $expected=null,int $shop=4,int $attempt=17,int $pageLimit=20,int $pageSize=100): array
    {
        return $this->subject->inspect($shop,$attempt,$expected ?? $this->expected(),$pages ?? $this->pages(),
            $envelope ?? $this->envelope(),$f24 ?? $this->f24(),$f28 ?? $this->f28(pageLimit:$pageLimit,pageSize:$pageSize),
            $f32 ?? $this->f32(pageLimit:$pageLimit,pageSize:$pageSize),$f35 ?? $this->f35(pageLimit:$pageLimit,pageSize:$pageSize),$pageLimit,$pageSize);
    }
    private function rejects(array $f28,?array $f32=null,?array $f35=null,?array $pages=null,?array $envelope=null,?array $f24=null,?array $expected=null,int $shop=4,int $attempt=17,int $pageLimit=20,int $pageSize=100): void
    {
        try { $this->check($f28,$f32,$f35,$pages,$envelope,$f24,$expected,$shop,$attempt,$pageLimit,$pageSize); self::fail('Expected rejection'); }
        catch (RuntimeException $e) {
            self::assertSame('Sealed verification integrity receipt validation integrity receipt verification result integrity receipt verification preflight failed closed.',$e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    public function test_matching_f35_receipt_returns_non_authoritative_verification(): void
    {
        $r=$this->check();
        self::assertSame('w143-f36-v1',$r['verification_version']);
        self::assertSame('w143-f35-v1',$r['recorded_receipt_version']);
        self::assertSame($this->expected(),$r['identity']);
        self::assertSame(['charges'=>1,'refunds'=>0,'disputes'=>0],$r['evidence_item_counts']);
        self::assertSame(2000,$r['max_items_per_kind']);
        self::assertCount(21,$r);
        self::assertTrue($r['recorded_receipt_matched_fresh_offline_evidence']);
        self::assertTrue($r['recorded_receipt_untrusted']);
        self::assertTrue($r['read_only_preflight']);
        foreach (['verification_proves_authenticity','verification_proves_completeness','network_requests_performed',
            'database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
            'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
            'handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
        self::assertArrayNotHasKey('pages',$r);
        self::assertArrayNotHasKey('audit',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_deterministic(): void { self::assertSame($this->check(),$this->check()); }
    public function test_tight_page_bounds(): void { self::assertSame(1,$this->check(f28:$this->f28(pageLimit:1,pageSize:1),f32:$this->f32(pageLimit:1,pageSize:1),f35:$this->f35(pageLimit:1,pageSize:1),pageLimit:1,pageSize:1)['max_items_per_kind']); }
    public function test_changed_evidence_rejected(): void{ $p=$this->pages();$p['charges'][0]['data'][0]['amount']=500;$this->rejects($this->f28(),pages:$p); }
    public function test_wrong_recorded_digest_rejected():void { $x=$this->f28();$x['evidence_fingerprint_sha256']=str_repeat('0',64);$this->rejects($x); }
    public function test_wrong_envelope_digest_rejected():void { $x=$this->envelope();$x['sha256']=str_repeat('0',64);$this->rejects($this->f28(),envelope:$x); }
    public function test_wrong_count_rejected(): void { $x=$this->f28();$x['evidence_item_counts']['charges']=2;$this->rejects($x); }
    public function test_wrong_identity_rejected(): void {$x=$this->f28();$x['identity']['shop_id']=5;$this->rejects($x); }
    public function test_wrong_version_rejected(): void { $x=$this->f28();$x['receipt_version']='w143-f27-v1';$this->rejects($x); }
    public function test_wrong_gate_version_rejected(): void { $x=$this->f28();$x['integrity_gate_version']='bad';$this->rejects($x); }
    public function test_authority_claim_rejected(): void { $x=$this->f28();$x['stock_release_authorized']=true;$this->rejects($x); }
    public function test_required_flag_rejected(): void { $x=$this->f28();$x['receipt_untrusted']=false;$this->rejects($x); }
    public function test_extra_field_rejected(): void { $x=$this->f28();$x['extra']=true;$this->rejects($x); }
    public function test_reordered_fields_rejected(): void{ $x=$this->f28();$v=$x['receipt_version'];unset($x['receipt_version']);$x['receipt_version']=$v;$this->rejects($x); }
    public function test_cross_shop_rejected(): void { $this->rejects($this->f28(),shop:4,attempt:18); }
    public function test_live_attempt_rejected(): void { $this->rejects($this->f28(),shop:4,attempt:19); }
    public function test_bad_ciphertext_rejected(): void
    {
        $f28=$this->f28();$f32=$this->f32();$f35=$this->f35();$f24=$this->f24();$envelope=$this->envelope();
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad']);
        $this->rejects($f28,f32:$f32,f35:$f35,envelope:$envelope,f24:$f24);
    }
    public function test_no_database_mutation(): void
    {
        $a=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $s=$this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->check();
        self::assertSame($a,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($s,$this->db()->table('ra_stripe_settings')->get()->toJson());
    }

    public function test_recorded_f28_object_rejected(): void { $x=$this->f28(); $x['extra']=new \stdClass(); $this->rejects($x); }
    public function test_recorded_f24_object_rejected(): void { $x=$this->f24(); $x['extra']=new \stdClass(); $this->rejects($this->f28(),f24:$x); }
    public function test_recorded_envelope_object_rejected(): void { $x=$this->envelope(); $x['extra']=new \stdClass(); $this->rejects($this->f28(),envelope:$x); }
    public function test_oversized_recorded_f28_rejected(): void { $x=$this->f28(); $x['extra']=str_repeat('a',17000); $this->rejects($x); }
    public function test_oversized_recorded_f24_rejected(): void { $x=$this->f24(); $x['extra']=str_repeat('a',17000); $this->rejects($this->f28(),f24:$x); }
    public function test_nested_recorded_f28_rejected(): void { $x=$this->f28(); $x['extra']=[[[[[[[[[1]]]]]]]]]; $this->rejects($x); }
    public function test_nested_recorded_envelope_rejected(): void { $x=$this->envelope(); $x['extra']=[[[[[[[[[1]]]]]]]]]; $this->rejects($this->f28(),envelope:$x); }
    public function test_invalid_zero_page_limit_rejected(): void { $this->rejects($this->f28(),f32:$this->f32(),f35:$this->f35(),pageLimit:0); }
    public function test_invalid_page_size_rejected(): void { $this->rejects($this->f28(),f32:$this->f32(),f35:$this->f35(),pageSize:101); }
    public function test_invalid_shop_id_rejected(): void { $this->rejects($this->f28(),shop:0); }
    public function test_invalid_attempt_id_rejected(): void { $this->rejects($this->f28(),attempt:0); }
    public function test_excessive_complexity_rejected(): void { $x=$this->f28(); $x['extra']=array_fill(0,520,'x'); $this->rejects($x); }

    public function test_recorded_f32_digest_rejected(): void { $x=$this->f32();$x['evidence_fingerprint_sha256']=str_repeat('0',64);$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_count_rejected(): void { $x=$this->f32();$x['evidence_item_counts']['charges']=2;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_identity_rejected(): void { $x=$this->f32();$x['identity']['shop_id']=5;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_version_rejected(): void { $x=$this->f32();$x['receipt_version']='bad';$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_gate_version_rejected(): void { $x=$this->f32();$x['integrity_gate_version']='bad';$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_authority_rejected(): void { $x=$this->f32();$x['stock_release_authorized']=true;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_required_flag_rejected(): void { $x=$this->f32();$x['receipt_untrusted']=false;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_extra_field_rejected(): void { $x=$this->f32();$x['extra']=true;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_reordered_fields_rejected(): void { $x=$this->f32();$v=$x['receipt_version'];unset($x['receipt_version']);$x['receipt_version']=$v;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_missing_field_rejected(): void { $x=$this->f32();unset($x['receipt_untrusted']);$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_wrong_count_type_rejected(): void { $x=$this->f32();$x['evidence_item_counts']['charges']='1';$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_wrong_bounds_rejected(): void { $x=$this->f32();$x['max_items_per_kind']=1;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_false_authority_type_rejected(): void { $x=$this->f32();$x['live_payments_enabled']=0;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_true_flag_type_rejected(): void { $x=$this->f32();$x['read_only_preflight']=1;$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f32_digest_uppercase_rejected(): void { $x=$this->f32();$x['evidence_fingerprint_sha256']=strtoupper($x['evidence_fingerprint_sha256']);$this->rejects($this->f28(),f32:$x); }
    public function test_recorded_f35_digest_rejected(): void { $x=$this->f35();$x['evidence_fingerprint_sha256']=str_repeat('0',64);$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_count_rejected(): void { $x=$this->f35();$x['evidence_item_counts']['charges']=2;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_identity_rejected(): void { $x=$this->f35();$x['identity']['shop_id']=5;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_version_rejected(): void { $x=$this->f35();$x['receipt_version']='bad';$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_gate_version_rejected(): void { $x=$this->f35();$x['integrity_gate_version']='bad';$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_upstream_version_rejected(): void { $x=$this->f35();$x['upstream_verification_version']='bad';$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_recorded_version_rejected(): void { $x=$this->f35();$x['recorded_receipt_version']='bad';$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_authority_rejected(): void { $x=$this->f35();$x['stock_release_authorized']=true;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_required_flag_rejected(): void { $x=$this->f35();$x['receipt_untrusted']=false;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_extra_field_rejected(): void { $x=$this->f35();$x['extra']=true;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_missing_field_rejected(): void { $x=$this->f35();unset($x['receipt_untrusted']);$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_wrong_count_type_rejected(): void { $x=$this->f35();$x['evidence_item_counts']['charges']='1';$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_wrong_bounds_rejected(): void { $x=$this->f35();$x['max_items_per_kind']=1;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_false_authority_type_rejected(): void { $x=$this->f35();$x['live_payments_enabled']=0;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_true_flag_type_rejected(): void { $x=$this->f35();$x['read_only_preflight']=1;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_digest_uppercase_rejected(): void { $x=$this->f35();$x['evidence_fingerprint_sha256']=strtoupper($x['evidence_fingerprint_sha256']);$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_oversized_extra_rejected(): void { $x=$this->f35();$x['extra']=str_repeat('x',17000);$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_object_extra_rejected(): void { $x=$this->f35();$x['extra']=new \stdClass();$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_nested_extra_rejected(): void { $x=$this->f35();$x['extra']=[[[[[[[[[1]]]]]]]]];$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_count_negative_rejected(): void { $x=$this->f35();$x['evidence_item_counts']['charges']=-1;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_count_over_limit_rejected(): void { $x=$this->f35();$x['evidence_item_counts']['charges']=2001;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_wrong_fingerprint_version_rejected(): void { $x=$this->f35();$x['evidence_fingerprint_version']='bad';$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_wrong_receipt_untrusted_type_rejected(): void { $x=$this->f35();$x['recorded_receipt_untrusted']=1;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_wrong_digest_type_rejected(): void { $x=$this->f35();$x['evidence_fingerprint_sha256']=123;$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_wrong_counts_order_rejected(): void { $x=$this->f35();$x['evidence_item_counts']=['refunds'=>0,'charges'=>1,'disputes'=>0];$this->rejects($this->f28(),f35:$x); }
    public function test_recorded_f35_reordered_fields_rejected(): void { $x=$this->f35();$v=$x['receipt_version'];unset($x['receipt_version']);$x['receipt_version']=$v;$this->rejects($this->f28(),f35:$x); }
    public function test_f36_output_has_exact_allowlist(): void
    {
        self::assertSame(['verification_version','recorded_receipt_version','identity','evidence_fingerprint_version','evidence_fingerprint_sha256','evidence_item_counts','max_items_per_kind','recorded_receipt_matched_fresh_offline_evidence','recorded_receipt_untrusted','verification_proves_authenticity','verification_proves_completeness','read_only_preflight','network_requests_performed','database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'],array_keys($this->check()));
    }
    public function test_f36_no_authority_even_on_valid_evidence(): void
    {
        $r=$this->check();
        foreach (['financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
    }
    public function test_f36_result_never_contains_raw_evidence_or_secret(): void
    {
        $r=$this->check();
        foreach (['charges','refunds','disputes','pages','raw_pages','secret_key_encrypted','api_key','audit'] as $key) self::assertArrayNotHasKey($key,$r);
    }
    public function test_f36_digest_matches_recorded_envelope(): void
    {
        $r=$this->check();
        self::assertSame($this->envelope()['sha256'],$r['evidence_fingerprint_sha256']);
        self::assertSame($this->envelope()['counts'],$r['evidence_item_counts']);
    }
    public function test_f36_no_attestation_claims(): void
    {
        $r=$this->check();
        self::assertTrue($r['recorded_receipt_untrusted']);
        self::assertFalse($r['verification_proves_authenticity']);
        self::assertFalse($r['verification_proves_completeness']);
    }
}
