<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaStorefrontThemes;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaStorefrontThemesTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private const HOST = 'www.themeshop.example';
    private string $secret = 'test-secret-0123456789abcdef0123456789abcdef';
    private int $shop;
    private int $branch;
    private int $other;
    private User $owner;
    private User $manager;
    private User $rival;
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_storefront_themes.enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Theme Phones', 'slug' => 'theme-phones', 'contact_email' => 't@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Theme High St', 'is_active' => 1] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Rival Phones', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Rival', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@theme.test', $this->shop);
        $this->manager = $mk('manager', 'manager@theme.test', $this->shop);
        $this->rival = $mk('owner', 'owner@rival.test', $this->other);
        DB::table('ra_frontend_sites')->insert(['host' => self::HOST, 'slug' => 'www-themeshop-example', 'ra_shop_id' => $this->shop, 'default_branch_id' => $this->branch,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1] + $now);
        // A private theme folder so tests control exactly which themes exist.
        $this->tmp = sys_get_temp_dir().'/ra-themes-'.bin2hex(random_bytes(4));
        $this->theme('classic-retail', '1.0.0', ['template' => 'core:dedicated-shop', 'status' => 'ready', 'name' => 'Classic Retail']);
        $this->theme('bold-retail', '1.0.0', ['status' => 'ready', 'name' => 'Bold Retail'], '<!doctype html><html><head><title>__RA_TITLE_HTML__</title></head><body data-theme="bold-v1"><script nonce="__RA_NONCE__">const RA=__RA_COPY_JSON__;fetch(\'/shop-catalogue.php\');fetch(\'/shop-request.php\')</script><input value="__RA_TOKEN_HTML__"><h1>__RA_HEADING_HTML__</h1><p>__RA_INTRO_HTML__</p></body></html>');
        $this->theme('bold-retail', '1.1.0', ['status' => 'ready', 'name' => 'Bold Retail'], '<!doctype html><html><head><title>__RA_TITLE_HTML__</title></head><body data-theme="bold-v11"><script nonce="__RA_NONCE__">const RA=__RA_COPY_JSON__;</script></body></html>');
        $this->theme('trade-counter', '0.1.0', ['category' => 'trade', 'status' => 'packaging', 'name' => 'Trade Counter']);
        $this->theme('broken', '1.0.0', ['contract' => 'something-else', 'status' => 'ready']);
        $this->theme('escape', '1.0.0', ['status' => 'ready', 'template' => '../../../.env']);
        config(['ra_storefront_themes.path' => $this->tmp]);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        exec('rm -rf '.escapeshellarg($this->tmp));
        parent::tearDown();
    }

    private function theme(string $slug, string $version, array $m, ?string $html = null): void
    {
        $dir = "{$this->tmp}/$slug/$version";
        @mkdir($dir, 0777, true);
        file_put_contents("$dir/manifest.json", json_encode($m + ['slug' => $slug, 'version' => $version, 'category' => 'retail', 'contract' => 'ra-storefront-v1',
            'template' => 'index.html', 'description' => 'Test theme', 'source' => 'Test']));
        if ($html !== null) file_put_contents("$dir/index.html", $html);
    }

    private function storefrontHome()
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, self::HOST, 'GET', '/index.html', '203.0.113.9'), $this->secret);
        $r = $this->withHeaders(['X-RA-Site' => self::HOST, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'])->get(self::ORIGIN.'/index.html');
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url')); // later admin requests go back to the POS address
        return $r;
    }

    public function test_off_by_default_and_owner_only(): void
    {
        config(['ra_storefront_themes.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/website/themes')->assertNotFound();
        $this->get('/pos/website/themes/bold-retail/1.0.0/preview')->assertNotFound();
        config(['ra_storefront_themes.enabled' => true]);
        $this->actingAs($this->manager)->get('/pos/website/themes')->assertForbidden();
        $this->actingAs($this->manager)->get('/pos/website/themes/bold-retail/1.0.0/preview')->assertForbidden();
        $this->actingAs($this->manager)->post('/pos/website/themes/choose', ['theme' => 'bold-retail', 'version' => '1.0.0'])->assertForbidden();
        $this->actingAs($this->manager)->get('/pos/website/themes/preview-api/shop-catalogue.php')->assertForbidden();
    }

    public function test_gallery_reads_manifests_and_skips_invalid_ones(): void
    {
        $slugs = array_column(RaStorefrontThemes::gallery(), 'version', 'slug');
        $this->assertSame(['bold-retail' => '1.1.0', 'classic-retail' => '1.0.0', 'trade-counter' => '0.1.0'], $slugs);
        $this->assertNotNull(RaStorefrontThemes::find('bold-retail', '1.0.0'));
        $this->assertNull(RaStorefrontThemes::template(RaStorefrontThemes::find('trade-counter', '0.1.0')));
        $this->actingAs($this->owner)->get('/pos/website/themes')->assertOk()->assertSee('Bold Retail')->assertSee('Classic Retail')
            ->assertDontSee('Trade Counter')->assertSee('Retail (2)')->assertSee('Trade (1)')->assertSee('the standard design');
        $this->get('/pos/website/themes?tab=trade')->assertSee('Trade Counter')->assertSee('Coming soon')->assertDontSee('Bold Retail');
    }

    public function test_preview_uses_the_shop_and_blocks_orders(): void
    {
        $r = $this->actingAs($this->owner)->get('/pos/website/themes/bold-retail/1.0.0/preview')->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('data-theme="bold-v1"', false)->assertSee('Private preview of')
            ->assertSee('/pos/website/themes/preview-api/shop-catalogue.php', false)->assertSee('/pos/website/themes/preview-api/shop-request.php', false);
        $this->assertStringContainsString('Theme Phones', $r->getContent());
        $this->assertStringNotContainsString('__RA_', $r->getContent());
        $this->assertStringContainsString("frame-ancestors 'self'", $r->headers->get('Content-Security-Policy'));
        $this->getJson('/pos/website/themes/preview-api/shop-catalogue.php')->assertOk()->assertJsonPath('shop.name', 'Theme Phones');
        $this->postJson('/pos/website/themes/preview-api/shop-request.php', ['journey' => 'buy'])->assertForbidden()->assertJsonPath('preview', true);
        // Core template works the same way, and packaging or unknown themes cannot be previewed.
        $this->get('/pos/website/themes/classic-retail/1.0.0/preview')->assertOk()->assertSee('Private preview of');
        $this->get('/pos/website/themes/trade-counter/0.1.0/preview')->assertNotFound();
        $this->get('/pos/website/themes/nope/1.0.0/preview')->assertNotFound();
        // The rival owner previews with their own shop, never this one.
        $this->actingAs($this->rival)->getJson('/pos/website/themes/preview-api/shop-catalogue.php')->assertJsonPath('shop.name', 'Rival Phones');
    }

    public function test_choose_does_not_change_the_website_and_publish_is_a_separate_switch(): void
    {
        $this->actingAs($this->owner)->post('/pos/website/themes/choose', ['theme' => 'bold-retail', 'version' => '1.0.0'])
            ->assertSessionHas('message', fn ($m) => str_contains($m, 'has not changed'));
        $this->post('/pos/website/themes/choose', ['theme' => 'trade-counter', 'version' => '0.1.0'])->assertNotFound();
        $this->storefrontHome()->assertOk()->assertDontSee('bold-v1');
        $this->post('/pos/website/themes/publish')->assertNotFound(); // publish switch still off
        config(['ra_storefront_themes.publish_enabled' => true]);
        $this->post('/pos/website/themes/publish')->assertSessionHas('message', fn ($m) => str_contains($m, 'now live'));
        $this->storefrontHome()->assertOk()->assertSee('data-theme="bold-v1"', false)->assertSee('Theme Phones');
        // A newer version is a separate choice; the published one stays pinned.
        $this->post('/pos/website/themes/choose', ['theme' => 'bold-retail', 'version' => '1.1.0']);
        $this->storefrontHome()->assertSee('bold-v1')->assertDontSee('bold-v11');
        $this->post('/pos/website/themes/unpublish')->assertSessionHas('message');
        $this->storefrontHome()->assertDontSee('bold-v1');
        // Switching publishing off returns every site to the standard design without touching choices.
        $this->post('/pos/website/themes/publish');
        config(['ra_storefront_themes.publish_enabled' => false]);
        $this->storefrontHome()->assertDontSee('bold-v11');
        $this->assertSame('bold-retail', DB::table('ra_shop_themes')->value('published_theme'));
    }

    public function test_another_shops_choice_never_affects_this_site(): void
    {
        config(['ra_storefront_themes.publish_enabled' => true]);
        $this->actingAs($this->rival)->post('/pos/website/themes/choose', ['theme' => 'bold-retail', 'version' => '1.0.0']);
        $this->post('/pos/website/themes/publish');
        $this->storefrontHome()->assertOk()->assertDontSee('bold-v1');
    }

    /** The themes shipped in the repo: valid manifests, working templates, no merchant details or external assets. */
    public function test_shipped_themes_are_valid_and_merchant_free(): void
    {
        config(['ra_storefront_themes.path' => resource_path('storefront-themes'), 'ra_storefront_themes.publish_enabled' => true]);
        $gallery = collect(RaStorefrontThemes::gallery())->keyBy('slug');
        $this->assertSame('1.0.0', $gallery['classic-retail']['version'] ?? null);
        $v3 = $gallery['phonelabs-v3'] ?? null;
        $this->assertNotNull($v3);
        $this->assertSame(['1.0.0', 'ready', 'retail'], [$v3['version'], $v3['status'], $v3['category']]);
        $html = RaStorefrontThemes::template($v3);
        $this->assertNotNull($html);
        foreach (['__RA_NONCE__', '__RA_COPY_JSON__', '__RA_TITLE_HTML__', "'/shop-catalogue.php'", "'/shop-request.php'"] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertDoesNotMatchRegularExpression('/phone ?labs|burnley|data:image\/(png|jpe?g|webp)|<iframe|https?:\/\/(?!www\.w3\.org)/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $html, 'Inline handlers are blocked by the storefront CSP.');
        $this->assertSame(1, substr_count($html, '<script'));

        // Published, it is what the shop's own site serves, filled with the shop's own name.
        DB::table('ra_shop_themes')->insert(['ra_shop_id' => $this->shop, 'draft_theme' => 'phonelabs-v3', 'draft_version' => '1.0.0', 'published_theme' => 'phonelabs-v3', 'published_version' => '1.0.0', 'created_at' => now(), 'updated_at' => now()]);
        $this->storefrontHome()->assertOk()->assertSee('<title>Theme Phones</title>', false)->assertSee('Real people.', false)->assertDontSee('__RA_');
    }
}
