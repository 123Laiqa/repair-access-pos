<?php

namespace Tests\Feature;

use App\Services\RaTestwebCatalogueUx;
use Tests\TestCase;

final class RaTestwebCatalogueUxTest extends TestCase
{
    public function test_exact_native_changes_fail_closed_on_unknown_templates(): void
    {
        $html = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $patched = RaTestwebCatalogueUx::render($html);
        $this->assertStringContainsString('ra signed testweb compatibility',$patched);
        $this->assertStringContainsString('data-ra-testweb-empty',$patched);
        $this->assertStringContainsString('data-ra-testweb-empty-home',$patched);
        $this->assertStringContainsString('raTestwebEmptyHome()??home()', $patched);
        $this->assertStringContainsString('raTestwebEmptyRepair()??repairDevices()', $patched);
        $this->assertStringContainsString('data-ra-testweb-empty-repair', $patched);
        $this->assertStringContainsString('Online repair prices are not listed yet', $patched);
        $this->assertStringContainsString('Array.isArray(p.askQuote)', $patched);
        $this->assertStringContainsString('catalogueLoaded&&', $patched);
        $this->assertStringContainsString('Browse items for enquiry', $patched);
        $this->assertStringContainsString('raTestwebStatusLink()', $patched);
        $this->assertStringContainsString('function raTestwebPricedSell()', $patched);
        $this->assertStringContainsString('A purchase and a sale are separate requests.', $patched);
        $this->assertStringNotContainsString('put its accepted value towards your next purchase', $patched);
        $this->assertStringNotContainsString('Put the accepted value of your old device towards something new.', $patched);
        $this->assertStringContainsString('compatibleDevices.some(device=>device&&exactId(device.id)&&String(device.id)===String(p.modelId))',$patched);
        $this->assertStringContainsString('Object.prototype.hasOwnProperty.call(item.branchStock,String(branch.id))',$patched);
        $this->assertStringContainsString('Online trade-in prices are not listed yet',$patched);
        $basket = fn(string $page) => substr($page, strpos($page,'function basket(){'), strpos($page,'function authGate(){') - strpos($page,'function basket(){'));
        $this->assertSame($basket($html), $basket($patched));
        $unexpected = str_replace('const related=accessoryProducts.filter(item=>item.id!==p.id).slice(0,4);','const related=[];',$html);
        $this->assertSame($unexpected,RaTestwebCatalogueUx::render($unexpected));
        $this->assertSame($patched,RaTestwebCatalogueUx::render($patched));
        $this->assertSame('<html>Custom</html>',RaTestwebCatalogueUx::render('<html>Custom</html>'));
    }
}
