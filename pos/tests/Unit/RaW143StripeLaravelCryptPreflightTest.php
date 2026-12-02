<?php
namespace Tests\Unit;

use App\Services\RaW143StripeLaravelCryptPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeLaravelCryptPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeLaravelCryptPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], 'f12_test');
        $db = $this->capsule->getConnection('f12_test');
        $db->getSchemaBuilder()->create('ra_stripe_payment_attempts', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->string('stripe_payment_intent_id')->nullable(); $t->string('stripe_checkout_session_id')->nullable();
        });
        $db->getSchemaBuilder()->create('ra_stripe_settings', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->boolean('enabled'); $t->text('secret_key_encrypted')->nullable();
        });
        // Isolated test key, never the production APP_KEY.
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
        $this->subject = new RaW143StripeLaravelCryptPreflight($db, $this->crypt);
    }

    private function db(): \Illuminate\Database\ConnectionInterface
    {
        return $this->capsule->getConnection('f12_test');
    }

    private function rejects(int $shop, int $attempt): void
    {
        try {
            $this->subject->inspect($shop, $attempt);
            self::fail('Expected rejection');
        } catch (RuntimeException $e) {
            self::assertNull($e->getPrevious());
        }
    }

    public function test_real_laravel_encryption_decrypts_and_constructs_sdk_locally(): void
    {
        $r = $this->subject->inspect(4,17);
        self::assertSame(4, $r['shop_id']);
        self::assertSame(17, $r['attempt_id']);
        self::assertTrue($r['laravel_encryption_component_used']);
        self::assertTrue($r['sdk_client_constructed_locally']);
        self::assertFalse($r['network_requests_performed']);
        self::assertArrayNotHasKey('client', $r);
        self::assertStringNotContainsString('sk_test_VALID123', json_encode($r));
    }

    public function test_all_authorities_stay_disabled(): void
    {
        $r = $this->subject->inspect(4,17);
        foreach (['database_origin_proven','authenticated_retrieval_proven','stripe_filter_scope_proven',
            'financial_settlement_verified','stock_release_authorized','stock_consumption_authorized',
            'handover_authorized','live_payments_enabled'] as $flag) {
            self::assertFalse($r[$flag]);
        }
    }

    public function test_cross_shop_attempt_rejected(): void { $this->rejects(4,18); }
    public function test_live_attempt_rejected(): void { $this->rejects(4,19); }
    public function test_missing_attempt_rejected(): void { $this->rejects(4,999); }
    public function test_invalid_shop_rejected(): void { $this->rejects(0,17); }

    public function test_disabled_settings_rejected(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);
        $this->rejects(4,17);
    }

    public function test_corrupted_ciphertext_fails_closed_without_leaking(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'bad-ciphertext']);
        try {
            $this->subject->inspect(4,17);
            self::fail('Expected rejection');
        } catch (RuntimeException $e) {
            self::assertSame('Laravel Crypt preflight failed closed.', $e->getMessage());
            self::assertNull($e->getPrevious());
            self::assertStringNotContainsString('bad-ciphertext', $e->getMessage());
        }
    }

    public function test_live_secret_rejected_even_when_encrypted_as_test_settings(): void
    {
        $this->db()->table('ra_stripe_settings')->where('id',1)->update([
            'secret_key_encrypted'=>$this->crypt->encryptString('sk_live_DANGER')
        ]);
        $this->rejects(4,17);
    }

    public function test_wrong_encryption_key_fails_closed(): void
    {
        $wrong = new RaW143StripeLaravelCryptPreflight($this->db(), new Encrypter(random_bytes(32), 'aes-256-cbc'));
        try {
            $wrong->inspect(4,17);
            self::fail('Expected rejection');
        } catch (RuntimeException $e) {
            self::assertSame('Laravel Crypt preflight failed closed.', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    public function test_preflight_does_not_mutate_database(): void
    {
        $beforeAttempts = $this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeSettings = $this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->subject->inspect(4,17);
        self::assertSame($beforeAttempts, $this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeSettings, $this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
