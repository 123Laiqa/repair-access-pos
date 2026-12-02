<?php
namespace Tests\Unit;

use App\Services\RaW143StripeTestClientFactory;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeTestClientFactoryTest extends TestCase
{
    private function settings(): array
    {
        return ['ra_shop_id'=>4,'mode'=>'test','enabled'=>true,'secret_key_encrypted'=>'ciphertext-placeholder'];
    }

    private function create(?array $settings = null, ?callable $decrypt = null, ?callable $build = null, int $shop = 4, string $mode = 'test'): object
    {
        return (new RaW143StripeTestClientFactory())->create($shop,$mode,$settings ?? $this->settings(),$decrypt ?? fn($v) => 'sk_test_ABC123',$build ?? fn($key) => new \stdClass());
    }

    public function test_valid_test_configuration_builds_mock_client(): void
    {
        self::assertInstanceOf(\stdClass::class,$this->create());
    }
    public function test_encrypted_value_and_decrypted_key_are_passed_only_to_respective_callbacks(): void
    {
        $seen=[];
        $this->create(decrypt:function($v)use(&$seen){$seen[]=['decrypt',$v];return 'sk_test_ABC123';},build:function($v)use(&$seen){$seen[]=['build',$v];return new \stdClass();});
        self::assertSame([['decrypt','ciphertext-placeholder'],['build','sk_test_ABC123']],$seen);
    }
    public function test_wrong_shop_never_decrypts(): void
    {
        $s=$this->settings();$s['ra_shop_id']=5;$called=false;
        try{$this->create(settings:$s,decrypt:function()use(&$called){$called=true;return 'sk_test_ABC';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_live_mode_never_decrypts(): void
    {
        $called=false;
        try{$this->create(mode:'live',decrypt:function()use(&$called){$called=true;return 'sk_test_ABC';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_live_settings_never_decrypts(): void
    {
        $s=$this->settings();$s['mode']='live';$called=false;
        try{$this->create(settings:$s,decrypt:function()use(&$called){$called=true;return 'sk_test_ABC';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_disabled_settings_never_decrypts(): void
    {
        $s=$this->settings();$s['enabled']=false;$called=false;
        try{$this->create(settings:$s,decrypt:function()use(&$called){$called=true;return 'sk_test_ABC';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_empty_ciphertext_never_decrypts(): void
    {
        $s=$this->settings();$s['secret_key_encrypted']=' ';$called=false;
        try{$this->create(settings:$s,decrypt:function()use(&$called){$called=true;return 'sk_test_ABC';});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_live_key_never_reaches_builder(): void
    {
        $called=false;
        try{$this->create(decrypt:fn()=> 'sk_live_SECRET',build:function()use(&$called){$called=true;return new \stdClass();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_invalid_decrypted_key_never_reaches_builder(): void
    {
        $called=false;
        try{$this->create(decrypt:fn()=> 'sk_test_bad key',build:function()use(&$called){$called=true;return new \stdClass();});self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertFalse($called);}
    }
    public function test_decrypt_failure_does_not_expose_secret(): void
    {
        try{$this->create(decrypt:fn()=>throw new RuntimeException('SECRET-SENTINEL'));self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertSame('Test credential decryption failed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_builder_failure_does_not_expose_secret(): void
    {
        try{$this->create(build:fn()=>throw new RuntimeException('SECRET-SENTINEL'));self::fail('Expected rejection');}
        catch(RuntimeException $e){self::assertSame('Test client construction failed.',$e->getMessage());self::assertNull($e->getPrevious());}
    }
    public function test_non_object_builder_result_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->create(build:fn()=>null);
    }
}
