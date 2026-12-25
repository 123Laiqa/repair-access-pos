<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaAppearance;
use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Theme Store designs in resources/storefront-themes: 25 from the 16 Dec 2026 brief and 6 combined-shop designs (18 Dec 2026). */
class RaThemeDesignsTest extends TestCase
{
    use RefreshDatabase;

    private const NEW = 40;

    private const PREMIUM = ['aurora-repair', 'glasshouse', 'noir-gold', 'editorial-fix', 'flagship-store', 'pulse-mobile', 'atelier',
        'prime-devices', 'parts-pro-elite'];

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
        $this->assertSame([14, 6, 6, 6, 2, 3, 3], [$by('retail_repair'), $by('trade_parts'), $by('trade_devices'), $by('accessories_only'),
            $by('accessories_parts'), $by('accessories_devices'), $by('all_in_one')]);
        $this->assertSame(12, $by('trade_website'));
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
        $this->actingAs($owner)->get('/pos/website/themes?filter=accessories_only')->assertOk()->assertSee('Accessories Only (6)', false)
            ->assertSee('Mobile view of Case Studio');
    }

    public function test_premium_designs_sit_in_the_paid_section_without_a_price_until_super_admin_sets_one(): void
    {
        // 17 Dec 2026: the first 31 designs are standard (no design charge). 18 Dec 2026: 9 premium designs go in the paid
        // section; none can be bought until Super Admin sets its price, which stays the owner's decision.
        $premium = [];
        foreach (RaStorefrontThemes::all() as $t) {
            if (($t['tier'] ?? 'standard') === 'premium') $premium[] = $t['slug'];
            $isPremium = in_array($t['slug'], self::PREMIUM, true);
            $this->assertSame($isPremium ? 'premium' : 'standard', \App\Services\RaThemeStore::tier($t), $t['slug']);
            $this->assertSame($isPremium ? null : 0, \App\Services\RaThemeStore::designPrice($t), $t['slug']);
        }
        sort($premium);
        $expected = self::PREMIUM;
        sort($expected);
        $this->assertSame($expected, $premium);
        foreach (self::PREMIUM as $slug) {
            $css = file_get_contents(resource_path("storefront-themes/$slug/1.0.0/skin.css"));
            $this->assertStringContainsString('prefers-reduced-motion', $css, $slug);
            $this->assertStringContainsString('.hero:before', $css, $slug);
        }

        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample', 'slug' => 'sample', 'contact_email' => 's@example.test', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('unavailable', \App\Services\RaThemeStore::quote($shop, RaStorefrontThemes::find('noir-gold', '1.0.0'))['kind']);
        $this->get('/theme-demo/noir-gold/1.0.0')->assertOk()->assertSee('ra-theme-skin', false);

        $admin = User::query()->forceCreate(['name' => 'A', 'email' => 'a@designs.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'super_admin', 'ra_status' => 'active', 'ra_shop_id' => null]);
        config(['ra_storefront_themes.store_enabled' => true]);
        $this->actingAs($admin)->post('/admin/theme-catalogue/noir-gold/price', ['tier' => 'premium', 'price' => '120.00'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/theme-catalogue/urban-fix/price', ['tier' => 'premium', 'price' => '80.00'])->assertSessionHasNoErrors();
        $this->assertSame(12000, \App\Services\RaThemeStore::designPrice(RaStorefrontThemes::find('noir-gold', '1.0.0')));
        $t = RaStorefrontThemes::find('urban-fix', '1.0.0');
        $this->assertSame(['premium', 8000], [\App\Services\RaThemeStore::tier($t), \App\Services\RaThemeStore::designPrice($t)]);
    }

    public function test_parts_supplier_designs_show_the_trade_parts_page_in_their_demo(): void
    {
        $parts = array_values(array_filter($this->skinned(), fn ($t) => in_array('trade_parts', $t['filters'], true)));
        $this->assertCount(6, $parts);
        foreach ($parts as $t) {
            $html = $this->get("/theme-demo/{$t['slug']}/{$t['version']}")->assertOk()->getContent();
            $this->assertStringContainsString('"websiteSections":["buy","accessories","parts"]', $html, $t['slug']);
            $this->assertStringContainsString("'/theme-demo/api/shop-catalogue.php?parts=1'", $html, $t['slug']);
            $this->assertStringContainsString('retail-trade [data-parts]', $html, $t['slug'].' parts styling from the shared skin');
        }
        foreach (['urban-fix', 'stock-hub'] as $slug) {   // repair and device-trade designs keep their usual sections
            $html = $this->get("/theme-demo/$slug/1.0.0")->assertOk()->getContent();
            $this->assertStringNotContainsString('"websiteSections":', $html, $slug);
            $this->assertStringNotContainsString('shop-catalogue.php?parts=1', $html, $slug);
        }
        $items = $this->getJson('/theme-demo/api/shop-catalogue.php?parts=1')->assertOk()->json('items');
        $this->assertCount(9,array_filter($items, fn ($i) => $i['channel'] === 'parts'));
        $this->assertSame([], array_filter($this->getJson('/theme-demo/api/shop-catalogue.php')->json('items'), fn ($i) => $i['channel'] === 'parts'));
        $this->get('/theme-demo/api/retail-account.js')->assertOk()->assertSee("customElements.define('retail-trade'", false)
            ->assertSee('trade accounts, trade prices and ordering are switched off');
    }

    public function test_each_combined_shop_demo_shows_only_its_own_sections(): void
    {
        $sections = fn ($slug) => RaThemeShop::demoSections(RaThemeShop::catalogue()[$slug]);
        $this->assertSame(['accessories', 'parts'], $sections('fix-and-kit'));
        $this->assertSame(['buy', 'accessories'], $sections('phone-and-more'));
        $this->assertSame(['buy', 'accessories', 'parts'], $sections('tech-superstore'));
        $this->assertSame(['accessories'], $sections('case-studio'));
        $this->assertSame(RaThemeShop::DEMO_PARTS_SECTIONS, $sections('parts-depot'));
        $this->assertNull($sections('classic-retail'));
        foreach (['accessories_parts' => 'Accessories & Parts', 'accessories_devices' => 'Accessories & Devices', 'all_in_one' => 'Devices, Accessories & Parts'] as $k => $label) {
            $this->assertSame($label, RaThemeShop::FILTERS[$k]);
        }
        // The demo page carries the sections and, with Parts, the sample parts catalogue.
        $this->get('/theme-demo/tech-superstore/1.0.0')->assertOk()->assertSee('"websiteSections":["buy","accessories","parts"]', false)
            ->assertSee('/theme-demo/api/shop-catalogue.php?parts=1', false);
        $this->get('/theme-demo/phone-and-more/1.0.0')->assertOk()->assertSee('"websiteSections":["buy","accessories"]', false)
            ->assertDontSee('shop-catalogue.php?parts=1', false);
        $this->get('/theme-demo/classic-retail/1.0.0')->assertOk()->assertDontSee('"websiteSections"', false);
    }

    /** Owner, 22 Dec 2026: no more colour copies. Designs with their own layout are really different pages. */
    public function test_layout_designs_are_hidden_by_default_and_are_not_copies_of_each_other(): void
    {
        $root = resource_path('storefront-themes');
        $files = glob($root.'/*/*/layout.js');
        $this->assertNotEmpty($files);
        config(['ra_storefront_themes.path' => $root, 'ra_storefront_themes.layout_designs_enabled' => false, 'ra_storefront_themes.signature_designs_enabled' => false]);
        $slugs = array_map(fn ($f) => basename(dirname($f, 2)), $files);
        $this->assertSame([], array_intersect($slugs, array_column(\App\Services\RaStorefrontThemes::gallery(), 'slug')));
        config(['ra_storefront_themes.layout_designs_enabled' => true, 'ra_storefront_themes.signature_designs_enabled' => true]);
        $themes = array_column(\App\Services\RaStorefrontThemes::gallery(), null, 'slug');
        $shape = [];
        foreach ($files as $i => $file) {
            $t = $themes[$slugs[$i]] ?? null;
            $this->assertNotNull($t, $file);
            $html = (string) \App\Services\RaStorefrontThemes::template($t);
            $js = (string) file_get_contents($file);
            foreach (['header', 'productCard', 'productGrid', 'home', 'footer'] as $fn) $this->assertStringContainsString("function $fn(", $js, $file);
            // The parts every shop needs must survive any design.
            foreach (['id="mega"', 'RK.search(', 'RK.must()', 'RK.help()', 'RK.legal()', 'RK.burger()', 'RK.tools(', 'newsletterSection()'] as $need) $this->assertStringContainsString($need, $js, "$file $need");
            $this->assertDoesNotMatchRegularExpression('~https?://|fetch\(|localStorage|eval\(~', $js, $file);
            $this->assertStringContainsString('const RK=', $html);
            $this->assertTrue(is_file($t['dir'].'/'.$t['thumbnail']) && is_file($t['dir'].'/'.$t['thumbnail_mobile']), $file);
            // Page structure: words of the home page, without the design's own class prefixes.
            preg_match('/function home\(\).*?(?=\nfunction )/s', $js, $m);
            preg_match_all('/[a-z][A-Za-z.]+/', preg_replace('/class="[^"]*"/', '', $m[0]), $w);
            $shape[$slugs[$i]] = array_unique(array_map(fn ($k) => implode(' ', array_slice($w[0], $k, 3)), array_keys($w[0])));
        }
        foreach ($shape as $a => $x) foreach ($shape as $b => $y) {
            if ($a >= $b) continue;
            $same = count(array_intersect($x, $y)) / count(array_unique([...$x, ...$y]));
            $this->assertLessThan(0.45, $same, "$a and $b are too alike");
        }
    }

    /** Owner, 25 Dec 2026: free, £5, £29, £59 and £99, hidden until approved; Super Admin can change every price. */
    public function test_signature_designs_are_hidden_until_approved_and_carry_their_prices_and_pictures(): void
    {
        $want = ['set-menu' => 0, 'aisle-five' => 500, 'interchange' => 2900, 'showroom' => 5900, 'teardown' => 9900];
        config(['ra_storefront_themes.store_enabled' => true]);
        foreach ($want as $slug => $_) {
            $this->assertNull(RaStorefrontThemes::find($slug, '1.0.0'), $slug);
            $this->get("/theme-demo/$slug/1.0.0")->assertNotFound();
        }
        config(['ra_storefront_themes.signature_designs_enabled' => true]);
        foreach ($want as $slug => $pence) {
            $t = RaStorefrontThemes::find($slug, '1.0.0');
            $this->assertSame([$pence ? 'premium' : 'standard', $pence], [\App\Services\RaThemeStore::tier($t), \App\Services\RaThemeStore::designPrice($t)], $slug);
            $html = $this->get("/theme-demo/$slug/1.0.0")->assertOk()->getContent();
            foreach ($t['images'] ?? [] as $name) {
                $this->assertFileExists($t['dir']."/images/$name.webp");
                $this->assertStringContainsString('"'.$name.'":"data:image/webp;base64,', $html, "$slug $name");
            }
            $this->assertLessThan(1024 * 1024, strlen($html), $slug.' page weight');
            preg_match('/--green:(#[0-9a-f]{6})/', file_get_contents($t['dir'].'/skin.css'), $m);
            $this->assertGreaterThanOrEqual(4.5, RaAppearance::contrast('#ffffff', $m[1]), $slug);
        }
        $admin = User::query()->forceCreate(['name' => 'A', 'email' => 'a2@designs.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'super_admin', 'ra_status' => 'active', 'ra_shop_id' => null]);
        $this->actingAs($admin)->post('/admin/theme-catalogue/interchange/price', ['tier' => 'premium', 'price' => '35.00'])->assertSessionHasNoErrors();
        $this->assertSame(3500, \App\Services\RaThemeStore::designPrice(RaStorefrontThemes::find('interchange', '1.0.0')));
    }

    public function test_demo_customer_accounts_are_always_signed_out(): void
    {
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_accessories_theme.enabled' => true]);
        $this->getJson('/theme-demo/api/account/session')->assertOk()->assertExactJson(['signed_in' => false, 'csrf' => '']);
        $this->getJson('/theme-demo/api/account/trade/prices')->assertForbidden();
        $this->get('/theme-demo/accessories/1.0.0')->assertOk()->assertSee("'/theme-demo/api/account/'+path", false)->assertDontSee("'/storefront/account/'+path", false);
    }
}
