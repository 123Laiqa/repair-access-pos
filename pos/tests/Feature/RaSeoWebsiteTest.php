<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaSeoWebsiteTest extends TestCase
{
    use RefreshDatabase;

    protected const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    protected const HOST = 'www.seoshop.example';
    protected string $secret = 'test-secret-0123456789abcdef0123456789abcdef';
    protected int $shop;
    protected int $other;
    protected int $branch;
    protected int $product;

    protected function setUp(): void
    {
        parent::setUp();
        RaFrontendSites::forgetInstalled();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Seo Phones', 'slug' => 'seo-phones', 'contact_email' => 's@example.test', 'status' => 'approved'] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Rival Phones', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'address' => '1 High Street', 'city' => 'Burnley',
            'postcode' => 'BB11 1AA', 'landline' => '01282 000000', 'is_active' => 1, 'hours_structured' => 1] + $now);
        DB::table('ra_branch_hours')->insert(['ra_branch_id' => $this->branch, 'weekday' => 1, 'closed' => 0, 'opens' => '09:00', 'closes' => '17:30'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Rival', 'is_active' => 1] + $now);
        foreach ([[$this->shop, 'Apple', 'iPhone 15', 'Screen', 8900, true], [$this->shop, 'Apple', 'iPhone 15', 'Battery', 5900, true],
                  [$this->shop, 'Apple', 'iPhone 14', 'Hidden Fix', 4000, false], [$this->other, 'Apple', 'iPhone 13', 'Screen', 7000, true]] as [$s, $b, $m, $r, $p, $pub]) {
            $type = DB::table('ra_device_types')->where('ra_shop_id', $s)->value('id') ?? DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $s, 'name' => 'Phones'] + $now);
            $brand = DB::table('ra_device_brands')->where('ra_shop_id', $s)->where('name', $b)->value('id') ?? DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $s, 'device_type_id' => $type, 'name' => $b] + $now);
            $dev = DB::table('ra_catalog_devices')->where('ra_shop_id', $s)->where('model', $m)->value('id') ?? DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $s, 'brand' => $b, 'model' => $m, 'active' => 1, 'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
            DB::table('ra_repair_services')->insert(['ra_shop_id' => $s, 'device_brand' => $b, 'device_model' => $m, 'repair_name' => $r, 'model_key' => strtolower($m),
                'repair_key' => strtolower($r), 'price_pence' => $p, 'is_active' => 1, 'publish_website' => $pub, 'device_id' => $dev] + $now);
        }
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Cases', 'channel' => 'accessories', 'active' => true] + $now);
        foreach ([['CASE-1', 'Clear Case', 1500, 4, true], ['CASE-2', 'Sold Out Case', 1500, 0, true], ['CASE-3', 'Private Case', 1500, 3, false]] as [$sku, $name, $price, $qty, $web]) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => $sku, 'name' => $name, 'price_pence' => $price, 'cost_pence' => 333,
                'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => $web] + $now);
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $this->shop, 'product_id' => $id, 'category_id' => $cat, 'channel' => 'accessories', 'brand' => 'Generic'] + $now);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $id, 'quantity' => $qty] + $now);
            if ($sku === 'CASE-1') $this->product = $id;
        }
        DB::table('ra_frontend_sites')->insert(['host' => self::HOST, 'slug' => 'www-seoshop-example', 'ra_shop_id' => $this->shop, 'default_branch_id' => $this->branch,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1] + $now);
    }

    protected function signedGet(string $uri)
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, self::HOST, 'GET', $uri, '203.0.113.9'), $this->secret);
        return $this->withHeaders(['X-RA-Site' => self::HOST, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'])->get(self::ORIGIN.$uri);
    }

    protected function enable(array $extra = []): void
    {
        DB::table('ra_seo_settings')->updateOrInsert(['ra_shop_id' => $this->shop], ['enabled' => true] + $extra);
    }

    public function test_seo_pages_are_off_until_the_shop_switches_them_on(): void
    {
        $this->signedGet('/repairs/apple/iphone-15')->assertNotFound();
        $this->signedGet('/sitemap.xml')->assertNotFound();
        $robots = $this->signedGet('/robots.txt')->assertOk();
        $this->assertStringNotContainsString('Sitemap:', $robots->getContent());
    }

    public function test_repair_page_uses_live_published_prices_only(): void
    {
        $this->enable(['area' => 'Burnley']);
        $res = $this->signedGet('/repairs/apple/iphone-15')->assertOk();
        $res->assertSee('<title>iPhone 15 Repair in Burnley – from £59 | Seo Phones</title>', false);
        $res->assertSee('<link rel="canonical" href="https://www.seoshop.example/repairs/apple/iphone-15">', false);
        $res->assertSee('application/ld+json', false)->assertSee('"priceCurrency":"GBP"', false)->assertSee('"@type":"BreadcrumbList"', false);
        $res->assertSee('£89')->assertSee('£59');
        $res->assertDontSee('12.34')->assertDontSee('Hidden Fix')->assertDontSee('Rival');
        // Unpublished-only model and other shops' models have no page.
        $this->signedGet('/repairs/apple/iphone-14')->assertNotFound();
        $this->signedGet('/repairs/apple/iphone-13')->assertNotFound();
        $this->signedGet('/repairs')->assertOk()->assertSee('iPhone 15');
        $this->signedGet('/repairs/apple')->assertOk()->assertSee('Apple repairs in Burnley');
    }

    public function test_product_and_branch_pages_and_sitemap(): void
    {
        $this->enable();
        $this->signedGet('/shop/clear-case-'.$this->product)->assertOk()->assertSee('£15')->assertSee('"availability":"https://schema.org/InStock"', false)->assertDontSee('3.33');
        $site = $this->signedGet('/sitemap.xml')->assertOk();
        $xml = $site->getContent();
        $this->assertStringContainsString('<loc>https://www.seoshop.example/repairs/apple/iphone-15</loc>', $xml);
        $this->assertStringContainsString('<loc>https://www.seoshop.example/shop/clear-case-'.$this->product.'</loc>', $xml);
        $this->assertStringContainsString('<loc>https://www.seoshop.example/branches/high-street</loc>', $xml);
        $this->assertStringNotContainsString('sold-out', $xml);
        $this->assertStringNotContainsString('private-case', $xml);
        $branch = $this->signedGet('/branches/high-street')->assertOk();
        $branch->assertSee('"@type":"MobilePhoneStore"', false)->assertSee('"postalCode":"BB11 1AA"', false)->assertSee('"opens":"09:00"', false);
        $this->assertStringContainsString('Sitemap: https://www.seoshop.example/sitemap.xml', $this->signedGet('/robots.txt')->getContent());
    }

    public function test_overrides_and_preview_only_sites(): void
    {
        $this->enable();
        $dev = DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop)->where('model', 'iPhone 15')->value('id');
        DB::table('ra_seo_overrides')->insert(['ra_shop_id' => $this->shop, 'page_key' => 'repair-'.$dev, 'title' => 'Custom iPhone 15 title', 'created_at' => now(), 'updated_at' => now()]);
        $this->signedGet('/repairs/apple/iphone-15')->assertSee('<title>Custom iPhone 15 title</title>', false);
        DB::table('ra_frontend_sites')->where('host', self::HOST)->update(['preview_only' => true]);
        $this->assertSame("User-agent: *\nDisallow: /\n", $this->signedGet('/robots.txt')->getContent());
        $this->signedGet('/sitemap.xml')->assertNotFound();
        $this->signedGet('/repairs/apple/iphone-15')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_titles_drop_the_town_when_none_is_set(): void
    {
        $this->enable();
        DB::table('ra_branches')->where('id', $this->branch)->update(['city' => null]);
        $r = $this->signedGet('/repairs/apple/iphone-15')->assertOk();
        $this->assertMatchesRegularExpression('~<title>iPhone 15 Repair – from £\d+ \| [^<]+</title>~u', $r->getContent());
        $this->assertStringNotContainsString(' in </', $r->getContent());
        $this->signedGet('/repairs')->assertOk()->assertSee('<title>Phone, Tablet &amp; Laptop Repairs | ', false);
        $this->signedGet('/branches/high-street')->assertOk()->assertSee('<title>High Street Phone Repairs | ', false);
    }

    public function test_google_kit_lists_published_services_and_in_stock_products(): void
    {
        $owner = User::query()->forceCreate(['name' => 'O', 'email' => 'kit@seo.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($owner)->get('/pos/seo/google-kit')->assertOk()->assertSee('Screen')->assertSee('Battery')->assertDontSee('Hidden Fix')
            ->assertSee('Clear Case')->assertDontSee('Sold Out Case')->assertDontSee('Private Case')->assertSee('https://'.self::HOST.'/', false);
        $csv = $this->get('/pos/seo/google-kit/services.csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
        $this->assertStringStartsWith('Service,"From price (GBP)",Models,Description', $csv);
        $this->assertStringContainsString('Screen,89.00,1,', $csv);
        $this->assertStringNotContainsString('Hidden Fix', $csv);
        $this->enable();
        $this->assertStringContainsString('https://'.self::HOST.'/shop/clear-case-', $this->get('/pos/seo/google-kit/products.csv')->getContent());
        $this->get('/pos/seo/google-kit/other.csv')->assertNotFound();
    }

    public function test_seo_screen_is_for_owners_and_managers_of_the_shop(): void
    {
        $mk = fn ($role, $shop, $email) => User::query()->forceCreate(['name' => $role, 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $owner = $mk('owner', $this->shop, 'o@seo.test');
        $this->actingAs($mk('cashier', $this->shop, 'c@seo.test'))->get('/pos/seo')->assertForbidden();
        $this->actingAs($owner)->get('/pos/seo')->assertOk()->assertSee('Website SEO')->assertSee('/repairs/apple/iphone-15')->assertSee('www.seoshop.example/sitemap.xml');
        $this->actingAs($owner)->post('/pos/seo', ['enabled' => 1, 'area' => 'Burnley', 'include_repairs' => 1, 'booking_path' => 'https://evil.example'])->assertSessionHasErrors('booking_path');
        $this->actingAs($owner)->post('/pos/seo', ['enabled' => 1, 'area' => 'Burnley', 'include_repairs' => 1, 'booking_path' => '/#repair'])->assertRedirect();
        $this->assertTrue((bool) DB::table('ra_seo_settings')->where('ra_shop_id', $this->shop)->value('enabled'));
        $this->assertFalse((bool) DB::table('ra_seo_settings')->where('ra_shop_id', $this->shop)->value('include_products'));
        $dev = DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop)->where('model', 'iPhone 15')->value('id');
        $this->actingAs($mk('manager', $this->shop, 'm@seo.test'))->post('/pos/seo/page', ['page_key' => 'repair-'.$dev, 'title' => 'Manager title'])->assertRedirect();
        $this->assertSame('Manager title', DB::table('ra_seo_overrides')->where('ra_shop_id', $this->shop)->value('title'));
        $this->actingAs($owner)->post('/pos/seo/page', ['page_key' => 'repair-'.$dev, 'title' => '', 'description' => ''])->assertRedirect();
        $this->assertSame(0, DB::table('ra_seo_overrides')->count());
        // Another shop's owner never sees this shop's settings.
        $this->actingAs($mk('owner', $this->other, 'o@rival.test'))->get('/pos/seo')->assertOk()->assertDontSee('iphone-15');
    }
}
