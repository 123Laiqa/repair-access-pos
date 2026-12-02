<?php
namespace Tests\Unit;

use App\Services\RaW143StripeEncryptedEvidencePreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeEncryptedEvidencePreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeEncryptedEvidencePreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f13_test');
        $db = $this->capsule->getConnection('f13_test');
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
        $this->subject = new RaW143StripeEncryptedEvidencePreflight($db, $this->crypt);
    }

    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f13_test'); }
    private function mockClient(bool $charge = false): object
    {
        $client = new \stdClass();
        foreach (['charges','refunds','disputes'] as $kind) {
            $data = ($charge && $kind === 'charges') ? [['id'=>'ch_123','payment_intent'=>'pi_ABC123','livemode'=>false,'refunded'=>false,'disputed'=>false,'amount_refunded'=>0]] : [];
            $client->{$kind} = new class($data) {
                public function __construct(private array $data) {}
                public function all(array $params): array { return ['data'=>$this->data,'has_more'=>false]; }
            };
        }
        return $client;
    }
    private function inspect(int $shop=4, int $attempt=17, ?callable $factory=null): array
    {
        return $this->subject->inspect($shop, $attempt, $factory ?? fn()=> $this->mockClient());
    }
    private function reject(int $shop=4, int $attempt=17): void
    {
        try { $this->inspect($shop,$attempt); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame($shop < 1 || $attempt < 1 ? 'Encrypted evidence preflight request rejected.' : 'Encrypted evidence preflight failed closed.',$e->getMessage()); self::assertNull($e->getPrevious()); }
    }
    public function test_local_sdk_and_mock_evidence_preflight(): void
    {
        $r=$this->inspect();
        self::assertSame(4,$r['shop_id']); self::assertSame(17,$r['attempt_id']);
        self::assertTrue($r['laravel_encryption_component_used']);
        self::assertTrue($r['sdk_client_constructed_locally']);
        self::assertTrue($r['mock_evidence_only']);
        self::assertFalse($r['network_requests_performed']);
        self::assertFalse($r['audit']['snapshot_consistent']);
        self::assertArrayNotHasKey('client',$r);
        self::assertStringNotContainsString('sk_test_VALID123',json_encode($r));
    }
    public function test_complete_mock_charge_still_does_not_authorize(): void
    {
        $r=$this->inspect(factory:fn()=> $this->mockClient(true));
        self::assertTrue($r['audit']['snapshot_consistent']);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven','financial_settlement_verified','stock_release_authorized','stock_consumption_authorized','handover_authorized','live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
    }
    public function test_cross_shop_attempt_rejected(): void { $this->reject(4,18); }
    public function test_live_attempt_rejected(): void { $this->reject(4,19); }
    public function test_missing_attempt_rejected(): void { $this->reject(4,999); }
    public function test_invalid_shop_rejected(): void { $this->reject(0,17); }
    public function test_disabled_settings_rejected(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]); $this->reject();
    }
    public function test_corrupted_ciphertext_rejected(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad-cipher']); $this->reject();
    }
    public function test_live_key_in_test_settings_rejected(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>$this->crypt->encryptString('sk_live_DANGER')]); $this->reject();
    }
    public function test_wrong_encryption_key_rejected(): void
    {
        $wrong = new RaW143StripeEncryptedEvidencePreflight($this->db(),new Encrypter(random_bytes(32),'aes-256-cbc'));
        try {$wrong->inspect(4,17,fn()=> $this->mockClient());self::fail('Expected rejection');}
        catch (RuntimeException $e) {self::assertSame('Encrypted evidence preflight failed closed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_real_stripe_client_as_evidence_mock_rejected(): void
    {
        $this->rejectRealClient();
    }
    private function rejectRealClient(): void
    {
        try {$this->inspect(factory:fn()=> new \Stripe\StripeClient('sk_test_VALID123'));self::fail('Expected rejection');}
        catch (RuntimeException $e) {self::assertSame('Encrypted evidence preflight failed closed.',$e->getMessage());}
    }
    public function test_mock_factory_exception_sanitized(): void
    {
        try {$this->inspect(factory:fn()=> throw new RuntimeException('SECRET-SENTINEL'));self::fail('Expected rejection');}
        catch (RuntimeException $e) {self::assertSame('Encrypted evidence preflight failed closed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_no_database_mutation(): void
    {
        $a=$this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $s=$this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->inspect();
        self::assertSame($a,$this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($s,$this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
