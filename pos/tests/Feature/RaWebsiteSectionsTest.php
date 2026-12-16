<?php

namespace Tests\Feature;

use App\Http\Controllers\RaDedicatedStorefrontController;
use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaWebsiteSections;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// Trade website batch 1: POS-controlled storefront sections, behind RA_TRADE_WEBSITE_ENABLED.
class RaWebsiteSectionsTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop;
    private RaBranch $branch;
    private User $owner;
    private User $staff;
    private RaShop $other;
    private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Sections Phones', 'slug' => 'sections', 'contact_email' => 's@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Sections High St', 'is_active' => true]);
        $this->owner = User::create(['name' => 'Sections Owner', 'email' => 'sections-owner@example.test', 'password' => 'test-password-123456',
            'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->staff = User::create(['name' => 'Sections Staff', 'email' => 'sections-staff@example.test', 'password' => 'test-password-123456',
            'ra_shop_id' => $this->shop->id, 'ra_role' => 'staff', 'ra_status' => 'active']);
        $this->other = RaShop::create(['name' => 'Other Phones', 'slug' => 'other-sections', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->other->id, 'name' => 'Other High St', 'is_active' => true]);
        $this->otherOwner = User::create(['name' => 'Other Owner', 'email' => 'other-sections-owner@example.test', 'password' => 'test-password-123456',
            'ra_shop_id' => $this->other->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        StorefrontTenant::use($this->shop->id, $this->branch->id);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function on(): void { Config::set('ra_trade_website.enabled', true); }

    private function storefrontSections(?int $shop = null): mixed
    {
        return app(RaDedicatedStorefrontController::class)->profileFor($shop ?? $this->shop->id)['websiteSections'] ?? null;
    }

    public function test_flag_off_leaves_the_storefront_unchanged(): void
    {
        Config::set('ra_trade_website.enabled', false);
        DB::table('ra_website_sections')->insert(['ra_shop_id' => $this->shop->id, 'section' => 'sell', 'enabled' => false,
            'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull($this->storefrontSections(), 'No sections key while the flag is off.');
        $this->assertFalse(RaWebsiteSections::enabled());
        $this->actingAs($this->owner)->get('/pos/website/sections')->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/website/sections/sell', ['enabled' => '0'])->assertNotFound();
    }

    public function test_flag_on_but_no_choice_saved_leaves_the_storefront_unchanged(): void
    {
        $this->on();
        $this->assertNull($this->storefrontSections(), 'A shop that saved nothing keeps the standard website.');
        $this->actingAs($this->owner)->get('/pos/website/sections')->assertOk();
    }

    public function test_owner_hides_a_section_and_the_storefront_follows(): void
    {
        $this->on();
        $this->actingAs($this->owner)->post('/pos/website/sections/sell', ['enabled' => '0'])
            ->assertRedirect(route('ra.website.sections'));
        $this->assertSame(['repair', 'buy', 'accessories'], $this->storefrontSections());
        $this->assertFalse(RaWebsiteSections::states($this->shop->id)['sell']['enabled']);

        // Switching it back on restores the standard four sections.
        $this->actingAs($this->owner)->post('/pos/website/sections/sell', ['enabled' => '1'])->assertRedirect();
        $this->assertSame(['repair', 'buy', 'sell', 'accessories'], $this->storefrontSections());
    }

    public function test_sections_are_per_shop(): void
    {
        $this->on();
        RaWebsiteSections::set($this->other->id, 'repair', false);
        $this->assertNull($this->storefrontSections(), 'Another shop hiding a section must not change this shop.');
        $this->assertSame(['buy', 'sell', 'accessories'], RaWebsiteSections::publicSections($this->other->id));
        $this->assertTrue(RaWebsiteSections::states($this->shop->id)['repair']['enabled']);
    }

    public function test_only_an_active_owner_of_an_approved_shop_can_change_sections(): void
    {
        $this->on();
        $this->actingAs($this->staff)->get('/pos/website/sections')->assertForbidden();
        $this->actingAs($this->staff)->post('/pos/website/sections/sell', ['enabled' => '0'])->assertForbidden();

        // An owner only ever edits their own shop: the route takes no shop id.
        $this->actingAs($this->otherOwner)->post('/pos/website/sections/repair', ['enabled' => '0'])->assertRedirect();
        $this->assertSame(['buy', 'sell', 'accessories'], RaWebsiteSections::publicSections($this->other->id));
        $this->assertNull($this->storefrontSections());

        $this->owner->update(['ra_status' => 'suspended']);
        $this->actingAs($this->owner)->get('/pos/website/sections')->assertForbidden();
    }

    public function test_a_signed_out_visitor_cannot_reach_the_screen(): void
    {
        $this->on();
        $this->get('/pos/website/sections')->assertRedirect('/auth/login');
        $this->post('/pos/website/sections/sell', ['enabled' => '0'])->assertRedirect('/auth/login');
        $this->assertNull($this->storefrontSections());
    }

    public function test_the_last_section_cannot_be_hidden(): void
    {
        $this->on();
        foreach (['buy', 'sell', 'accessories'] as $section) {
            RaWebsiteSections::set($this->shop->id, $section, false);
        }
        try {
            RaWebsiteSections::set($this->shop->id, 'repair', false);
            $this->fail('Expected the last section to be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('at least one section', json_encode($e->errors()));
        }
        $this->assertSame(['repair'], $this->storefrontSections());
    }

    public function test_parts_is_saved_but_not_published_until_the_parts_catalogue_lands(): void
    {
        $this->on();
        RaWebsiteSections::set($this->shop->id, 'parts', true);
        $this->assertTrue(RaWebsiteSections::states($this->shop->id)['parts']['enabled']);
        $this->assertFalse(RaWebsiteSections::states($this->shop->id)['parts']['published']);
        $this->assertSame(['repair', 'buy', 'sell', 'accessories'], $this->storefrontSections());
        $this->assertNotContains('parts', $this->storefrontSections());
    }

    public function test_unknown_sections_are_refused(): void
    {
        $this->on();
        $this->actingAs($this->owner)->post('/pos/website/sections/trade', ['enabled' => '0'])->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/website/sections/sell', ['enabled' => 'maybe'])->assertSessionHasErrors('enabled');
    }

    public function test_the_standard_template_keeps_its_own_section_list(): void
    {
        $template = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $this->assertStringContainsString("const ALL_TABS=['repair','buy','sell','accessories']", $template);
        $this->assertStringContainsString('websiteSections', $template);
    }
}
