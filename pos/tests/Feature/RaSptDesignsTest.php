<?php

namespace Tests\Feature;

use App\Services\RaStorefrontThemes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SPT Manchester design set (18 Dec 2026): five trade designs behind RA_SPT_DESIGNS_ENABLED (off by default).
 * They are listed as "packaging" (not selectable or publishable) until the live hookup is packaged as a contract template.
 */
class RaSptDesignsTest extends TestCase
{
    use RefreshDatabase;

    private const DESIGNS = [
        'gadget-hub' => ['Gadget Hub', 'mobilefun', ['accessories', 'phones', 'parts']],
        'wholesale-pro' => ['Wholesale Pro', 'sentrix', ['parts', 'accessories']],
        'repair-lab' => ['Repair Lab', 'surgery', ['parts', 'accessories']],
        'parts-express' => ['Parts Express', 'iparts', ['parts', 'accessories']],
        'fix-supply' => ['Fix Supply', 'replacebase', ['parts', 'accessories']],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.publish_enabled' => true,
            'ra_storefront_themes.path' => resource_path('storefront-themes')]);
    }

    public function test_flag_is_off_by_default_and_hides_all_five(): void
    {
        $this->assertFalse((bool) config('ra_storefront_themes.spt_designs_enabled'));
        $slugs = array_column(RaStorefrontThemes::gallery(), 'slug');
        foreach (array_keys(self::DESIGNS) as $slug) {
            $this->assertNotContains($slug, $slugs, $slug);
            $this->assertNull(RaStorefrontThemes::find($slug, '1.0.0'), $slug);
        }
    }

    public function test_with_the_flag_on_they_are_listed_as_trade_designs_but_cannot_be_published_yet(): void
    {
        config(['ra_storefront_themes.spt_designs_enabled' => true]);
        $gallery = collect(RaStorefrontThemes::gallery())->keyBy('slug');
        foreach (self::DESIGNS as $slug => [$name, , $sections]) {
            $t = $gallery[$slug] ?? null;
            $this->assertNotNull($t, $slug);
            $this->assertSame([$name, 'trade', 'packaging', '1.0.0', 'standard'], [$t['name'], $t['category'], $t['status'], $t['version'], $t['tier']], $slug);
            $this->assertContains('trade_website', $t['filters']);
            // Each design lists its store sections; the shop admin switches each one on or off.
            $this->assertSame($sections, $t['sections'] ?? null, $slug);
            $this->assertNull(RaStorefrontThemes::template($t), $slug.' must not be publishable before the live hookup');
        }
    }

    public function test_manifest_sections_are_cleaned(): void
    {
        config(['ra_storefront_themes.spt_designs_enabled' => true]);
        $gallery = collect(RaStorefrontThemes::gallery())->keyBy('slug');
        $this->assertContains('phones', $gallery['gadget-hub']['sections']);
        $this->assertContains('all_in_one', $gallery['gadget-hub']['filters']);
        // Themes without a sections list keep their old shape.
        foreach ($gallery as $slug => $t) {
            if (!isset(self::DESIGNS[$slug])) $this->assertArrayNotHasKey('sections', $t, $slug);
        }
    }

    public function test_design_sources_and_previews_are_complete(): void
    {
        $root = base_path('tools/storefront-themes/spt-designs');
        foreach (self::DESIGNS as $slug => [$name, $src, $sections]) {
            $meta = json_decode((string) file_get_contents("$root/themes/$src/theme.json"), true);
            $this->assertSame($name, $meta['name'] ?? null, $src);
            foreach (['theme.js', 'theme.css'] as $f) $this->assertFileExists("$root/themes/$src/$f");
            $html = (string) file_get_contents("$root/dist/$src.html");
            // Every design keeps the shared features: search with type-ahead, Quick Order, basket, trade sign-in, and the pick button.
            foreach (["window.SPT_THEME", 'data-pick-design="'.$src.'"', '#/quick-order', '#/basket', '#/signin', 'id="suggest"', 'data-basket-count', 'noindex'] as $needle) {
                $this->assertStringContainsString($needle, $html, "$src: $needle");
            }
            // Section switches: the theme declares the same sections, and the engine reads the admin's switches.
            foreach ($sections as $section) $this->assertStringContainsString("'$section'", (string) file_get_contents("$root/themes/$src/theme.js"), "$src: $section");
            $this->assertStringContainsString('SPT_SECTIONS', $html, $src);
            // Sample data only: no third-party scripts, frames or embedded images.
            $this->assertDoesNotMatchRegularExpression('/<script[^>]+src=|<iframe|data:image\//i', $html, $src);
        }
    }
}
