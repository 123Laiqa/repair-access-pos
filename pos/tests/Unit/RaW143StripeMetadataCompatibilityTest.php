<?php

namespace Tests\Unit;

use App\Services\RaW143StripeMetadataCompatibility;
use PHPUnit\Framework\TestCase;

final class RaW143StripeMetadataCompatibilityTest extends TestCase
{
    private function fixture(): array
    {
        return [
            ['id'=>7, 'ra_shop_id'=>3, 'checkout_token'=>'abc'],
            ['client_reference_id'=>'7', 'metadata'=>['ra_shop_id'=>'3','ra_attempt_id'=>'7','ra_checkout_token'=>'abc']],
            ['metadata'=>['ra_shop_id'=>'3','ra_attempt_id'=>'7']],
        ];
    }

    public function test_actual_create_checkout_metadata_is_recognized(): void
    {
        $r = (new RaW143StripeMetadataCompatibility())->evaluate(...$this->fixture());
        self::assertTrue($r['metadata_matches']);
        self::assertFalse($r['financial_settlement_verified']);
        self::assertFalse($r['stock_release_authorized']);
        self::assertFalse($r['handover_authorized']);
    }

    public function test_legacy_fixture_metadata_is_recognized(): void
    {
        [$a,$s,$i] = $this->fixture();
        $s['metadata'] = ['shop_id'=>'3','attempt_id'=>'7','checkout_token'=>'abc'];
        $i['metadata'] = ['shop_id'=>'3','attempt_id'=>'7'];
        self::assertTrue((new RaW143StripeMetadataCompatibility())->evaluate($a,$s,$i)['metadata_matches']);
    }

    public function test_conflicting_aliases_fail_closed(): void
    {
        [$a,$s,$i] = $this->fixture();
        $s['metadata']['shop_id'] = '999';
        self::assertFalse((new RaW143StripeMetadataCompatibility())->evaluate($a,$s,$i)['metadata_matches']);
    }

    public function test_missing_client_reference_fails_closed(): void
    {
        [$a,$s,$i] = $this->fixture();
        unset($s['client_reference_id']);
        self::assertFalse((new RaW143StripeMetadataCompatibility())->evaluate($a,$s,$i)['metadata_matches']);
    }

    public function test_wrong_checkout_token_fails_closed(): void
    {
        [$a,$s,$i] = $this->fixture();
        $s['metadata']['ra_checkout_token'] = 'wrong';
        self::assertFalse((new RaW143StripeMetadataCompatibility())->evaluate($a,$s,$i)['metadata_matches']);
    }

    public function test_empty_data_fails_closed(): void
    {
        self::assertFalse((new RaW143StripeMetadataCompatibility())->evaluate([],[],[])['metadata_matches']);
    }

    public function test_wrong_intent_shop_fails_closed(): void
    {
        [$a,$s,$i] = $this->fixture();
        $i['metadata']['ra_shop_id'] = '4';
        self::assertFalse((new RaW143StripeMetadataCompatibility())->evaluate($a,$s,$i)['metadata_matches']);
    }
}
