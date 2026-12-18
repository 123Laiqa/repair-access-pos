<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Core storefront (used by every retail theme skin): the trade-in journey does not pick a storage option for
 * the customer, a shop with no trade-in prices says so, and the giveaway banner only links to a real entry page.
 * Browser walk-through evidence is in docs/qa/2026-12-08-claude-batches.md.
 */
class RaStorefrontSellAndGiveawayTemplateTest extends TestCase
{
    private function core(): string
    {
        return file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
    }

    public function test_a_model_with_several_specifications_starts_with_none_chosen(): void
    {
        $html = $this->core();
        $this->assertStringContainsString("if(flow==='sell'){S.sellVariant=sellStartVariant(item);S.sellOffer=''}", $html);
        $this->assertStringContainsString("S.sellVariant=sellStartVariant(find(v))", $html);
        $this->assertStringContainsString('return keys.size>1?\'\':item.id;', $html);
        $this->assertStringContainsString('Choose your device specifications', $html);
        $this->assertStringNotContainsString("if(flow==='sell'){S.sellVariant=item.id;", $html);
    }

    public function test_no_trade_in_prices_points_to_the_store(): void
    {
        $html = $this->core();
        $this->assertStringContainsString('data-sell-empty', $html);
        $this->assertStringContainsString("if(!item)return flow==='sell'&&!choices.length?go('#/stores'):openCatalog();", $html);
    }

    public function test_giveaway_banner_links_only_to_a_giveaway_entry_page(): void
    {
        $html = $this->core();
        $this->assertStringContainsString('/^\/giveaway\/[A-Za-z0-9]{32}$/.test(', $html);
        $this->assertStringContainsString("html+=giveawayBanner();", $html);
        $this->assertStringContainsString("case'giveaway-demo':toast(", $html);
    }
}
