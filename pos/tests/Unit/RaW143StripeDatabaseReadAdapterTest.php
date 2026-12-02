<?php

namespace Tests\Unit;

use App\Services\RaW143StripeDatabaseReadAdapter;
use App\Services\RaW143StripeShopScopeGate;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeDatabaseReadAdapterTest extends TestCase
{
    private Capsule $capsule;
    private RaW143StripeDatabaseReadAdapter $adapter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver'=>'sqlite', 'database'=>':memory:', 'prefix'=>''], 'f7_test');
        $connection = $this->capsule->getConnection('f7_test');
        $schema = $connection->getSchemaBuilder();
        $schema->create('ra_stripe_payment_attempts', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('ra_shop_id');
            $table->string('mode');
            $table->string('stripe_payment_intent_id')->nullable();
            $table->string('stripe_checkout_session_id')->nullable();
        });
        $schema->create('ra_stripe_settings', function ($table) {
            $table->increments('id');
            $table->unsignedInteger('ra_shop_id');
            $table->string('mode');
            $table->boolean('enabled');
            $table->text('secret_key_encrypted')->nullable();
        });
        $connection->table('ra_stripe_payment_attempts')->insert([
            ['id'=>17,'ra_shop_id'=>4,'mode'=>'test','stripe_payment_intent_id'=>'pi_ABC123','stripe_checkout_session_id'=>'cs_test_ABC123'],
            ['id'=>18,'ra_shop_id'=>5,'mode'=>'test','stripe_payment_intent_id'=>'pi_DEF456','stripe_checkout_session_id'=>'cs_test_DEF456'],
            ['id'=>19,'ra_shop_id'=>4,'mode'=>'live','stripe_payment_intent_id'=>'pi_LIVE123','stripe_checkout_session_id'=>'cs_live_LIVE123'],
        ]);
        $connection->table('ra_stripe_settings')->insert([
            ['id'=>1,'ra_shop_id'=>4,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>'encrypted-placeholder'],
            ['id'=>2,'ra_shop_id'=>5,'mode'=>'test','enabled'=>1,'secret_key_encrypted'=>'encrypted-other'],
            ['id'=>3,'ra_shop_id'=>4,'mode'=>'live','enabled'=>1,'secret_key_encrypted'=>'live-placeholder'],
        ]);
        $this->adapter = new RaW143StripeDatabaseReadAdapter($connection);
    }

    public function test_own_test_attempt_loads(): void
    {
        $r=$this->adapter->loadAttempt(4,17);
        self::assertSame(17,$r['id']);
        self::assertSame(4,$r['ra_shop_id']);
        self::assertSame('test',$r['mode']);
    }
    public function test_cross_shop_attempt_hidden(): void { self::assertNull($this->adapter->loadAttempt(4,18)); }
    public function test_live_attempt_hidden(): void { self::assertNull($this->adapter->loadAttempt(4,19)); }
    public function test_missing_attempt_returns_null(): void { self::assertNull($this->adapter->loadAttempt(4,999)); }
    public function test_invalid_shop_or_attempt_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->adapter->loadAttempt(0,17);
    }
    public function test_own_enabled_test_settings_load(): void
    {
        $r=$this->adapter->loadSettings(4,'test');
        self::assertSame(4,$r['ra_shop_id']);
        self::assertTrue($r['enabled']);
        self::assertSame('encrypted-placeholder',$r['secret_key_encrypted']);
    }
    public function test_cross_shop_settings_not_returned(): void
    {
        $r=$this->adapter->loadSettings(5,'test');
        self::assertSame('encrypted-other',$r['secret_key_encrypted']);
        self::assertNotSame('encrypted-placeholder',$r['secret_key_encrypted']);
    }
    public function test_live_settings_request_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->adapter->loadSettings(4,'live');
    }
    public function test_disabled_settings_hidden(): void
    {
        $this->capsule->getConnection('f7_test')->table('ra_stripe_settings')->where('id',1)->update(['enabled'=>0]);
        self::assertNull($this->adapter->loadSettings(4));
    }
    public function test_empty_encrypted_secret_rejected(): void
    {
        $this->capsule->getConnection('f7_test')->table('ra_stripe_settings')->where('id',1)->update(['secret_key_encrypted'=>'']);
        $this->expectException(RuntimeException::class);
        $this->adapter->loadSettings(4);
    }
    public function test_loaded_records_pass_f4_scope_gate(): void
    {
        $r=(new RaW143StripeShopScopeGate())->validate(4,17,$this->adapter->loadAttempt(4,17),$this->adapter->loadSettings(4));
        self::assertSame(4,$r['shop_id']);
        self::assertFalse($r['handover_authorized']);
    }
    public function test_no_records_mutated_by_reads(): void
    {
        $db=$this->capsule->getConnection('f7_test');
        $before=$db->table('ra_stripe_payment_attempts')->count();
        $this->adapter->loadAttempt(4,17);
        $this->adapter->loadSettings(4);
        self::assertSame($before,$db->table('ra_stripe_payment_attempts')->count());
    }
}
