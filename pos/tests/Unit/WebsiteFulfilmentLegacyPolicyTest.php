<?php

namespace Tests\Unit;

use App\Services\WebsiteFulfilment;
use PHPUnit\Framework\TestCase;

// Legacy/malformed Royal Mail policy values must come back as lists, never null and never "all products".
class WebsiteFulfilmentLegacyPolicyTest extends TestCase
{
    public function test_id_lists_are_normalised(): void
    {
        $this->assertSame([3, 7], WebsiteFulfilment::idList('[3,"7",3]'));
        foreach ([null, '', 'null', '{}', '{"all":true}', 'not json', '"5"', '[{"id":1}]'] as $bad) {
            $this->assertSame([], WebsiteFulfilment::idList($bad), var_export($bad, true));
        }
        $this->assertSame([2], WebsiteFulfilment::idList([2, 'x', null]));
    }

    public function test_postcode_area_lists_are_normalised(): void
    {
        $this->assertSame(['BT', 'KW15'], WebsiteFulfilment::stringList('[" bt","KW15",4,""]'));
        foreach ([null, '{}', 'nope'] as $bad) $this->assertSame([], WebsiteFulfilment::stringList($bad));
    }
}
