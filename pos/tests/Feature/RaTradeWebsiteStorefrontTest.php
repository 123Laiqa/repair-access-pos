<?php

namespace Tests\Feature;

use App\Http\Controllers\RaDedicatedStorefrontController;
use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaWebsiteSections;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

// Trade website batch 3: the storefront Parts page (trade application, prices ex VAT, pay-on-account basket).
class RaTradeWebsiteStorefrontTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop;
    private RaShop $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Parts Phones', 'slug' => 'parts-phones', 'contact_email' => 'p@example.test', 'status' => 'approved']);
        $branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Parts High St', 'is_active' => true]);
        $this->other = RaShop::create(['name' => 'Other Parts', 'slug' => 'other-parts', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->other->id, 'name' => 'Other High St', 'is_active' => true]);
        StorefrontTenant::use($this->shop->id, $branch->id);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function sections(?int $shop = null): mixed
    {
        return app(RaDedicatedStorefrontController::class)->profileFor($shop ?? $this->shop->id)['websiteSections'] ?? null;
    }

    private function flags(bool $website, bool $parts): void
    {
        Config::set('ra_trade_website.enabled', $website);
        Config::set('ra_trade_website.parts_section_enabled', $parts);
    }

    public function test_parts_is_published_only_with_both_flags_and_the_shops_choice(): void
    {
        $this->flags(true, true);
        RaWebsiteSections::set($this->shop->id, 'parts', true);
        $this->assertSame(['repair', 'buy', 'sell', 'accessories', 'parts'], $this->sections());
        $this->assertTrue(RaWebsiteSections::states($this->shop->id)['parts']['published']);

        $this->flags(true, false);
        $this->assertSame(['repair', 'buy', 'sell', 'accessories'], $this->sections(), 'Parts flag off: no Parts page.');

        $this->flags(false, true);
        $this->assertNull($this->sections(), 'Trade website flag off: the storefront is unchanged.');
    }

    public function test_parts_is_opt_in_for_a_shop_that_saved_other_choices(): void
    {
        $this->flags(true, true);
        RaWebsiteSections::set($this->shop->id, 'sell', false);
        $this->assertFalse(RaWebsiteSections::states($this->shop->id)['parts']['enabled']);
        $this->assertSame(['repair', 'buy', 'accessories'], $this->sections());
        $this->assertNull($this->sections($this->other->id), 'A shop that saved nothing keeps the standard website.');
    }

    public function test_one_shops_parts_choice_does_not_reach_another_shop(): void
    {
        $this->flags(true, true);
        RaWebsiteSections::set($this->other->id, 'parts', true);
        $this->assertSame(['repair', 'buy', 'sell', 'accessories', 'parts'], RaWebsiteSections::publicSections($this->other->id));
        $this->assertNull($this->sections());
    }

    public function test_a_parts_only_trade_shop_is_allowed(): void
    {
        $this->flags(true, true);
        RaWebsiteSections::set($this->shop->id, 'parts', true);
        foreach (['repair', 'buy', 'sell', 'accessories'] as $section) RaWebsiteSections::set($this->shop->id, $section, false);
        $this->assertSame(['parts'], $this->sections());
    }

    public function test_the_last_section_still_cannot_be_hidden_when_parts_is_off(): void
    {
        $this->flags(true, false);
        foreach (['buy', 'sell', 'accessories'] as $section) RaWebsiteSections::set($this->shop->id, $section, false);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        RaWebsiteSections::set($this->shop->id, 'repair', false);
    }

    public function test_the_storefront_only_renders_the_parts_page_when_the_section_arrives(): void
    {
        $template = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $this->assertStringContainsString("const ALL_TABS=['repair','buy','sell','accessories']", $template, 'Retail sections unchanged.');
        $this->assertStringContainsString("Array.isArray(c)&&c.includes('parts')", $template);
        $this->assertStringContainsString('<retail-trade', $template);
        $this->assertStringContainsString("window.raPartsCatalogue=PARTS_TAB?", $template);

        $script = file_get_contents(resource_path('views/ra/website/dedicated-account.js'));
        $this->assertStringContainsString("customElements.define('retail-trade'", $script);
        foreach (["'trade'", "'trade/prices'", "'trade/apply'", "'trade/order'"] as $endpoint) {
            $this->assertStringContainsString($endpoint, $script);
        }
        $this->assertStringNotContainsString('innerHTML', substr($script, strpos($script, 'class RetailTrade')), 'Trade values are written as text only.');
    }
}
