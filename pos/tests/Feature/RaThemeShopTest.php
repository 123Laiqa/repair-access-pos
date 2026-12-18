<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaAppearance;
use App\Services\RaStorefrontThemes;
use App\Services\RaThemeShop;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Brief 14 Dec (03:48): Theme Shop on staging. Synthetic shops and a private theme folder; no DNS, hosting, orders or publishing.
 */
class RaThemeShopTest extends TestCase
{
    use RefreshDatabase;

    protected int $shop; protected int $other; protected User $owner; protected User $rival; private User $manager; private User $admin; private string $tmp;
    private const HTML = '<!doctype html><html><head><title>__RA_TITLE_HTML__</title><style>:root{--brand:#00b8df;--brand-dark:#00788d;--brand-tint:#e6f8fb}</style></head><body><span class="logo">__RA_TITLE_HTML__</span><script nonce="__RA_NONCE__">const RA=__RA_COPY_JSON__;fetch(\'/shop-catalogue.php\');fetch(\'/shop-request.php\')</script><h1>__RA_HEADING_HTML__</h1></body></html>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_storefront_themes.demo_domain' => null,
            'ra_storefront_themes.sites_domain' => 'sites.staging.test']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample Theme Phones', 'slug' => 'sample-theme-phones', 'contact_email' => 't@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'Sample High St', 'is_active' => 1] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Sample Rival Repairs', 'slug' => 'sample-rival', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Sample Rival Branch', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@theme.test', $this->shop);
        $this->manager = $mk('manager', 'manager@theme.test', $this->shop);
        $this->rival = $mk('owner', 'owner@rival.test', $this->other);
        $this->admin = $mk('super_admin', 'admin@theme.test', null);
        $this->tmp = sys_get_temp_dir().'/ra-theme-shop-'.bin2hex(random_bytes(4));
        $brand = ['primary' => '--brand', 'dark' => '--brand-dark', 'tint' => '--brand-tint'];
        $this->theme('bright-repair', '1.0.0', ['name' => 'Bright Repair', 'filters' => ['retail_repair', 'retail_website'], 'branding' => $brand]);
        $this->theme('bright-repair', '1.1.0', ['name' => 'Bright Repair', 'filters' => ['retail_repair', 'retail_website'], 'branding' => $brand]);
        $this->theme('calm-retail', '1.0.0', ['name' => 'Calm Retail', 'filters' => ['retail_website'], 'branding' => $brand]);
        $this->theme('parts-counter', '1.0.0', ['name' => 'Parts Counter', 'category' => 'trade', 'filters' => ['trade_parts', 'trade_website']]);
        config(['ra_storefront_themes.path' => $this->tmp]);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        exec('rm -rf '.escapeshellarg($this->tmp));
        parent::tearDown();
    }

    protected function theme(string $slug, string $version, array $m): void
    {
        $dir = "{$this->tmp}/$slug/$version";
        @mkdir($dir, 0777, true);
        file_put_contents("$dir/manifest.json", json_encode($m + ['slug' => $slug, 'version' => $version, 'category' => 'retail', 'contract' => 'ra-storefront-v1',
            'template' => 'index.html', 'status' => 'ready', 'description' => 'Sample theme', 'source' => 'Test']));
        file_put_contents("$dir/index.html", self::HTML);
    }

    protected function use(User $u, string $slug, string $v = '1.0.0')
    {
        return $this->actingAs($u)->post("/pos/website/themes/$slug/$v/use", ['confirm' => '1']);
    }

    public function test_gallery_cards_filters_and_pinned_branding_bar(): void
    {
        $page = $this->actingAs($this->owner)->get('/pos/website/themes')->assertOk();
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'id="ts-grid"'), strpos($html, 'id="ts-branding"'), 'branding bar sits above the gallery');
        $page->assertSee('position:sticky', false)->assertSee('Bright Repair')->assertSee('Parts Counter')->assertSee('Available')
            ->assertSee('Retail Repair (1)', false)->assertSee('Trade Parts (1)', false)->assertSee('Trade Devices (0)', false)
            ->assertSee('/pos/website/themes/bright-repair/1.1.0/preview', false)->assertSee('/theme-demo/bright-repair/1.1.0', false)
            ->assertSee('loading="lazy"', false);
        $this->assertSame(3, substr_count($html, 'class="ts-card"'));
        // A filter from the address hides the others (server side as well as in the browser).
        $f = $this->actingAs($this->owner)->get('/pos/website/themes?filter=trade_parts')->getContent();
        $this->assertMatchesRegularExpression('/data-theme="bright-repair"\s+hidden/', $f);
        $this->assertDoesNotMatchRegularExpression('/data-theme="parts-counter"\s+hidden/', $f);
        $this->actingAs($this->owner)->get('/pos/website/themes?filter=trade_devices')->assertSee('No themes match this filter yet.');
        $this->actingAs($this->manager)->get('/pos/website/themes')->assertForbidden();
        // Switched off: the earlier gallery is unchanged.
        config(['ra_storefront_themes.shop_enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/website/themes')->assertOk()->assertDontSee('id="ts-branding"', false)->assertSee('Choose this theme');
    }

    public function test_gallery_stays_light_with_hundreds_of_themes(): void
    {
        for ($i = 1; $i <= 300; $i++) $this->theme('bulk-theme-'.$i, '1.0.0', ['name' => 'Bulk Theme '.$i, 'filters' => [$i % 2 ? 'retail_repair' : 'trade_devices']]);
        $t = microtime(true);
        $html = $this->actingAs($this->owner)->get('/pos/website/themes')->assertOk()->getContent();
        $this->assertSame(303, substr_count($html, 'class="ts-card"'));
        $this->assertSame(303, substr_count($html, 'loading="lazy"'), 'thumbnails load as the owner scrolls');
        $this->assertStringContainsString('content-visibility:auto', $html);
        $this->assertLessThan(10, microtime(true) - $t);
    }

    public function test_one_branding_draft_carries_across_themes_and_stays_readable(): void
    {
        $this->actingAs($this->owner)->post('/pos/website/themes/branding', ['logo_source' => 'website', 'colour_mode' => 'theme', 'font' => 'theme'])
            ->assertSessionHasErrors('logo_source');
        $this->actingAs($this->owner)->post('/pos/website/themes/branding', ['logo_source' => 'upload', 'colour_mode' => 'manual', 'primary' => '#ffe066',
            'font' => 'georgia', 'logo' => UploadedFile::fake()->image('logo.png', 120, 60)])->assertSessionHasNoErrors()
            ->assertSessionHas('message', fn ($m) => str_contains($m, 'darkened slightly'));
        $b = RaThemeShop::branding($this->shop);
        $this->assertGreaterThanOrEqual(RaAppearance::MIN_CONTRAST, RaAppearance::contrast('#ffffff', $b['primary']), 'white button text stays readable');
        $this->assertMatchesRegularExpression('#^'.$this->shop.'/themelogo-[a-z0-9]{16}\.png$#', $b['logo_path']);
        foreach (['bright-repair/1.1.0', 'calm-retail/1.0.0'] as $theme) {
            $this->actingAs($this->owner)->get("/pos/website/themes/$theme/preview")->assertOk()
                ->assertSee('--brand:'.$b['primary'], false)->assertSee('Georgia', false)->assertSee('themelogo-', false)->assertSee('Sample Theme Phones');
        }
        $this->actingAs($this->owner)->get('/pos/website/themes')->assertSee($b['primary'])->assertSee('Serif (Georgia)');
        // Another shop's preview has neither this shop's details nor its branding.
        $rival = $this->actingAs($this->rival)->get('/pos/website/themes/calm-retail/1.0.0/preview')->assertOk();
        $rival->assertSee('Sample Rival Repairs')->assertDontSee('Sample Theme Phones')->assertDontSee($b['primary'])->assertDontSee('themelogo-', false);
        // Website-facing details only: no staff emails in the preview data.
        $this->actingAs($this->owner)->get('/pos/website/themes/calm-retail/1.0.0/preview')->assertDontSee('owner@theme.test')->assertDontSee('manager@theme.test');
        $this->actingAs($this->manager)->post('/pos/website/themes/branding', ['logo_source' => 'none', 'colour_mode' => 'theme', 'font' => 'theme'])->assertForbidden();
    }

    public function test_use_this_theme_shows_the_target_and_repeated_clicks_make_one_site(): void
    {
        DB::table('ra_shop_themes')->insert(['ra_shop_id' => $this->shop, 'published_theme' => 'calm-retail', 'published_version' => '1.0.0', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/website/themes/bright-repair/1.1.0/use')->assertOk()
            ->assertSee('sample-theme-phones.sites.staging.test')->assertSee('Sample Theme Phones')->assertSee('Stays on calm-retail@1.0.0');
        $this->actingAs($this->owner)->post('/pos/website/themes/bright-repair/1.1.0/use', [])->assertSessionHasErrors('confirm');
        $this->use($this->owner, 'bright-repair', '1.1.0')->assertSessionHasNoErrors()->assertRedirect('/pos/website/themes');
        $this->use($this->owner, 'bright-repair', '1.1.0')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_theme_claims')->count());
        $this->assertSame(1, DB::table('ra_theme_sites')->count());
        $site = DB::table('ra_theme_sites')->first();
        $this->assertSame(['sample-theme-phones.sites.staging.test', 'sandbox', 'bright-repair'], [$site->subdomain, $site->status, $site->theme_slug]);
        $choice = RaStorefrontThemes::choice($this->shop);
        $this->assertSame(['bright-repair', 'calm-retail'], [$choice->draft_theme, $choice->published_theme], 'chosen, but the live site is not replaced');
        $this->actingAs($this->owner)->get('/pos/website/themes')->assertSee('Yours')->assertSee('Update my site');
        $this->use($this->owner, 'calm-retail')->assertSessionHasErrors(['theme' => 'Your shop already has its own design. Changing to another design is not available yet.']);
        $this->actingAs($this->manager)->get('/pos/website/themes/bright-repair/1.1.0/use')->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/website/themes/bright-repair/1.1.0/use', ['confirm' => '1'])->assertForbidden();
    }

    public function test_a_sold_design_cannot_be_used_chosen_or_published_by_another_shop(): void
    {
        $this->use($this->owner, 'calm-retail')->assertSessionHasNoErrors();
        $this->actingAs($this->rival)->get('/pos/website/themes')->assertSee('Sold');
        $this->actingAs($this->rival)->get('/pos/website/themes/calm-retail/1.0.0/use')->assertSee('This design belongs to another shop.')->assertDontSee('name="confirm"', false);
        $this->use($this->rival, 'calm-retail')->assertSessionHasErrors('theme');
        $this->actingAs($this->rival)->post('/pos/website/themes/choose', ['theme' => 'calm-retail', 'version' => '1.0.0'])->assertSessionHasErrors('theme');
        DB::table('ra_shop_themes')->insert(['ra_shop_id' => $this->other, 'draft_theme' => 'calm-retail', 'draft_version' => '1.0.0', 'created_at' => now(), 'updated_at' => now()]);
        config(['ra_storefront_themes.publish_enabled' => true]);
        $this->actingAs($this->rival)->post('/pos/website/themes/publish')->assertSessionHasErrors('theme');
        $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->other)->value('published_theme'));
        $this->assertSame([(int) $this->shop], DB::table('ra_theme_claims')->pluck('ra_shop_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_simultaneous_claims_assign_the_design_once(): void
    {
        // Both shops passed the "is it free?" check; the database unique key decides who gets it.
        $t = RaStorefrontThemes::find('calm-retail', '1.0.0');
        DB::table('ra_theme_claims')->insert(['theme_slug' => 'calm-retail', 'ra_shop_id' => $this->other, 'version' => '1.0.0', 'claimed_by' => $this->rival->id,
            'created_at' => now(), 'updated_at' => now()]);
        try {
            app(RaThemeShop::class)->useTheme($this->shop, $this->owner->id, $t);
            $this->fail('second claim must fail');
        } catch (ValidationException $e) {
            $this->assertSame('Sorry, this design has just been taken by another shop.', $e->errors()['theme'][0]);
        }
        $this->assertSame(1, DB::table('ra_theme_claims')->count());
        $this->assertSame(0, DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->count(), 'nothing is half-created for the loser');
    }

    public function test_public_live_demo_uses_sample_data_and_blocks_every_write(): void
    {
        $this->use($this->owner, 'calm-retail');
        $demo = $this->get('/theme-demo/calm-retail/1.0.0')->assertOk();   // guest
        $demo->assertSee('Sample Phone Repairs')->assertSee('Live demo of “Calm Retail”', false)->assertDontSee('Sample Theme Phones')
            ->assertSee('/theme-demo/api/shop-catalogue.php', false)->assertSee('/theme-demo/api/blocked', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $items = $this->getJson('/theme-demo/api/shop-catalogue.php')->assertOk()->json('items');
        $this->assertEqualsCanonicalizing(['buy', 'accessories', 'repair', 'sell'], array_values(array_unique(array_column($items, 'channel'))));
        // Trade-in works in demos: priced offers per model, storage and condition, and one model has two storage options.
        $sell = array_values(array_filter($items, fn ($i) => $i['channel'] === 'sell'));
        foreach ($sell as $i) $this->assertTrue($i['modelId'] && $i['conditionId'] && $i['condition'] && $i['price'] > 0);
        $this->assertCount(count($sell), array_unique(array_column($sell, 'id')));
        $this->assertGreaterThan(1, count(array_unique(array_column(array_filter($sell, fn ($i) => $i['modelId'] === $sell[0]['modelId']), 'storage'))));
        // The sample giveaway banner has no entry link in a demo.
        $demo->assertSee('Win a refurbished phone (sample)');
        $this->postJson('/theme-demo/api/blocked')->assertStatus(403);
        $this->getJson('/theme-demo/api/blocked?postcode=SA11AA')->assertStatus(403);
        // Hidden themes have no demo; demo hosts follow the staging domain when one is set.
        $this->actingAs($this->admin)->post('/admin/theme-catalogue/parts-counter', ['filters' => ['trade_parts']])->assertSessionHasNoErrors();
        $this->get('/theme-demo/parts-counter/1.0.0')->assertNotFound();
        config(['ra_storefront_themes.demo_domain' => 'themes.staging.test']);
        $this->assertSame('https://calm-retail.themes.staging.test/theme-demo/calm-retail/1.0.0', RaThemeShop::demoUrl(RaStorefrontThemes::find('calm-retail', '1.0.0')));
        config(['ra_storefront_themes.shop_enabled' => false]);
        $this->get('/theme-demo/calm-retail/1.0.0')->assertNotFound();
    }

    public function test_super_admin_lists_filters_and_pins_versions(): void
    {
        $this->actingAs($this->owner)->get('/admin/theme-catalogue')->assertForbidden();
        $this->actingAs($this->owner)->post('/admin/theme-catalogue/calm-retail', ['listed' => '1', 'filters' => ['trade_devices']])->assertForbidden();
        $this->use($this->owner, 'calm-retail');
        $this->actingAs($this->admin)->get('/admin/theme-catalogue')->assertOk()->assertSee('Sold')->assertSee('Sample Theme Phones')->assertSee('versions 1.1.0, 1.0.0');
        $this->actingAs($this->admin)->post('/admin/theme-catalogue/bright-repair', ['listed' => '1', 'filters' => ['retail_repair', 'trade_devices'], 'pinned_version' => '1.0.0'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/theme-catalogue/bright-repair', ['listed' => '1', 'filters' => []])->assertSessionHasErrors('filters');
        $this->actingAs($this->admin)->post('/admin/theme-catalogue/bright-repair', ['listed' => '1', 'filters' => ['retail_repair'], 'pinned_version' => '9.9.9'])->assertSessionHasErrors('pinned_version');
        $this->actingAs($this->admin)->post('/admin/theme-catalogue/parts-counter', ['filters' => ['trade_parts']])->assertSessionHasNoErrors();   // hide
        $g = $this->actingAs($this->rival)->get('/pos/website/themes')->assertOk();
        $g->assertSee('/pos/website/themes/bright-repair/1.0.0/preview', false)->assertDontSee('bright-repair/1.1.0', false)->assertDontSee('Parts Counter')
            ->assertSee('Trade Devices (1)', false);
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'themes.catalogue_saved')->count(), 'refused changes are not saved');
    }

    public function test_thumbnails_are_owner_only_and_safe(): void
    {
        $this->actingAs($this->owner)->get('/pos/website/themes/calm-retail/1.0.0/thumb')->assertOk()->assertHeader('Content-Type', 'image/svg+xml')
            ->assertSee('Calm Retail');
        $this->actingAs($this->manager)->get('/pos/website/themes/calm-retail/1.0.0/thumb')->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/website/themes/nope/1.0.0/thumb')->assertNotFound();
    }
}
