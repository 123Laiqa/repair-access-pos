<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaAppearance;
use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Brief 16 Dec 2026: the 25 Theme Store designs shipped in resources/storefront-themes. */
class RaThemeDesignsTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = 25;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_storefront_themes.demo_domain' => null,
            'ra_storefront_themes.path' => resource_path('storefront-themes')]);
    }

    private function skinned(): array
    {
        return array_values(array_filter(RaStorefrontThemes::all(), fn ($t) => $t['skin'] !== null));
    }

    public function test_twenty_five_designs_in_the_agreed_groups(): void
    {
        $designs = $this->skinned();
        $this->assertCount(self::NEW, $designs);
        $by = fn ($f) => count(array_filter($designs, fn ($t) => in_array($f, $t['filters'], true)));
        $this->assertSame([10, 5, 5, 5], [$by('retail_repair'), $by('trade_parts'), $by('trade_devices'), $by('accessories_only')]);
        $this->assertSame(10, $by('trade_website'));
        $this->assertCount(self::NEW, array_unique(array_column($designs, 'slug')));
        $this->assertArrayHasKey('accessories_only', RaThemeShop::FILTERS);
    }

    public function test_every_design_loads_on_the_approved_storefront_with_readable_brand_colour_and_thumbnails(): void
    {
        $core = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        foreach ($this->skinned() as $t) {
            $html = RaStorefrontThemes::template($t);
            $this->assertNotNull($html, $t['slug']);
            $this->assertSame(1, substr_count($html, 'id="ra-theme-skin"'), $t['slug']);
            // Same storefront underneath: removing the skin gives back the approved page exactly.
            $this->assertSame($core, preg_replace('~<style id="ra-theme-skin">.*?</style>~s', '', $html, 1), $t['slug']);
            $this->assertStringNotContainsString('@import', $html);
            $this->assertSame(['primary' => '--green', 'dark' => '--accent', 'tint' => '--soft'], $t['branding'], $t['slug']);
            preg_match('/--green:(#[0-9a-f]{6})/', file_get_contents($t['dir'].'/skin.css'), $m);
            $this->assertGreaterThanOrEqual(4.5, RaAppearance::contrast('#ffffff', $m[1]), $t['slug'].' white text on the main colour');
            $this->assertSame(['thumb-desktop.jpg', 'thumb-mobile.jpg'], [$t['thumbnail'], $t['thumbnail_mobile']], $t['slug']);
            $this->assertNotFalse(@getimagesize($t['dir'].'/thumb-desktop.jpg'));
            $this->assertLessThan(250 * 1024, filesize($t['dir'].'/thumb-desktop.jpg') + filesize($t['dir'].'/thumb-mobile.jpg'), $t['slug']);
        }
    }

    public function test_shop_branding_overrides_the_design_and_demos_and_thumbnails_serve(): void
    {
        $t = RaStorefrontThemes::find('urban-fix', '1.0.0');
        $style = RaThemeShop::css($t, ['primary' => '#123456', 'font' => 'theme', 'logo_url' => null]);
        $html = \App\Http\Controllers\RaStorefrontThemesController::withBranding(RaStorefrontThemes::template($t), $style);
        $this->assertGreaterThan(strpos($html, 'id="ra-theme-skin"'), strpos($html, 'id="ra-theme-branding"'), 'branding comes after the skin');
        $this->assertStringContainsString('--green:#123456', $html);

        $this->get('/theme-demo/case-studio/1.0.0')->assertOk()->assertSee('ra-theme-skin', false)->assertSee('Nothing here can be ordered');
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample', 'slug' => 'sample', 'contact_email' => 's@example.test', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now()]);
        $owner = User::query()->forceCreate(['name' => 'O', 'email' => 'o@designs.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->actingAs($owner)->get('/pos/website/themes/case-studio/1.0.0/thumb')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($owner)->get('/pos/website/themes/case-studio/1.0.0/thumb?view=mobile')->assertOk();
        $this->actingAs($owner)->get('/pos/website/themes?filter=accessories_only')->assertOk()->assertSee('Accessories Only (5)', false)
            ->assertSee('Mobile view of Case Studio');
    }
}
