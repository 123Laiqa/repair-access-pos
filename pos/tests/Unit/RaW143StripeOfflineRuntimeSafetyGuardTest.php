<?php
namespace Tests\Unit;

use App\Services\RaW143StripeOfflineRuntimeSafetyGuard;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeOfflineRuntimeSafetyGuardTest extends TestCase
{
    private function config(): array
    {
        return ['cache_store'=>'array','session_driver'=>'array','queue_connection'=>'sync',
            'network_enabled'=>false,'live_payments_enabled'=>false,'w84_handover_enabled'=>false];
    }

    private function connection(array $overrides = []): \Illuminate\Database\ConnectionInterface
    {
        $config = array_replace(['driver'=>'sqlite','database'=>':memory:','prefix'=>''], $overrides);
        // Capsule's connection URL parser consumes the URL before the guard can inspect it.
        // Preserve the raw configuration for this targeted rejection test.
        if (array_key_exists('url', $overrides)) {
            return new \Illuminate\Database\SQLiteConnection(
                new \PDO('sqlite::memory:'), ':memory:', '', $config
            );
        }
        $capsule = new Capsule();
        $capsule->addConnection($config);
        return $capsule->getConnection();
    }

    private function reject(string $env, array $cfg, array $db = []): void
    {
        try {
            (new RaW143StripeOfflineRuntimeSafetyGuard())->assertSafe($this->connection($db), $env, $cfg);
            self::fail('Expected fail-closed rejection.');
        } catch (RuntimeException $e) {
            self::assertSame('W143-F41 offline runtime safety guard failed closed.', $e->getMessage());
            self::assertNull($e->getPrevious());
        }
    }

    public function test_all_explicit_testing_invariants_pass(): void
    {
        (new RaW143StripeOfflineRuntimeSafetyGuard())->assertSafe($this->connection(), 'testing', $this->config());
        self::assertTrue(true);
    }

    public function test_production_environment_rejected(): void { $this->reject('production', $this->config()); }
    public function test_local_environment_rejected(): void { $this->reject('local', $this->config()); }
    public function test_empty_environment_rejected(): void { $this->reject('', $this->config()); }
    public function test_file_backed_sqlite_rejected(): void { $this->reject('testing', $this->config(), ['database'=>':memory:unsafe']); }
    public function test_sqlite_url_override_rejected(): void { $this->reject('testing', $this->config(), ['url'=>'sqlite:///:memory:']); }
    public function test_cache_file_rejected(): void { $x=$this->config();$x['cache_store']='file';$this->reject('testing',$x); }
    public function test_session_file_rejected(): void { $x=$this->config();$x['session_driver']='file';$this->reject('testing',$x); }
    public function test_queue_database_rejected(): void { $x=$this->config();$x['queue_connection']='database';$this->reject('testing',$x); }
    public function test_network_enabled_rejected(): void { $x=$this->config();$x['network_enabled']=true;$this->reject('testing',$x); }
    public function test_live_payments_enabled_rejected(): void { $x=$this->config();$x['live_payments_enabled']=true;$this->reject('testing',$x); }
    public function test_w84_enabled_rejected(): void { $x=$this->config();$x['w84_handover_enabled']=true;$this->reject('testing',$x); }
    public function test_missing_field_rejected(): void { $x=$this->config();unset($x['network_enabled']);$this->reject('testing',$x); }
    public function test_extra_field_rejected(): void { $x=$this->config();$x['extra']=true;$this->reject('testing',$x); }
    public function test_reordered_fields_rejected(): void { $x=$this->config();unset($x['cache_store']);$x['cache_store']='array';$this->reject('testing',$x); }
    public function test_boolean_string_rejected(): void { $x=$this->config();$x['network_enabled']='false';$this->reject('testing',$x); }
    public function test_integer_false_rejected(): void { $x=$this->config();$x['live_payments_enabled']=0;$this->reject('testing',$x); }
    public function test_null_field_rejected(): void { $x=$this->config();$x['w84_handover_enabled']=null;$this->reject('testing',$x); }
}
