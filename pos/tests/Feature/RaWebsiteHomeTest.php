<?php

namespace Tests\Feature;

use App\Http\Controllers\RaDedicatedStorefrontController;
use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaWebsiteHome;
use App\Services\StorefrontRequests;
use App\Support\RaStorefrontPreview;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// Storefront landing-page content (slides/sections), public repair options with coverage, Klarna terms, repair request modes, staging preview.
class RaWebsiteHomeTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private int $device;
    private RaShop $other; private User $otherOwner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['ra_website_home.enabled' => true, 'ra_website_home.repair_modes_enabled' => true, 'ra_website_home.preview_enabled' => true]);
        $this->shop = RaShop::create(['name' => 'Delta Repairs', 'slug' => 'delta', 'contact_email' => 'd@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Delta Main', 'is_active' => true]);
        $this->owner = $this->user($this->shop, 'delta-owner@example.test');
        $this->other = RaShop::create(['name' => 'Echo Repairs', 'slug' => 'echo', 'contact_email' => 'e@example.test', 'status' => 'approved']);
        RaBranch::create(['ra_shop_id' => $this->other->id, 'name' => 'Echo Main', 'is_active' => true]);
        $this->otherOwner = $this->user($this->other, 'echo-owner@example.test');
        $now = ['created_at' => now(), 'updated_at' => now()];
        $type = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Phones'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $this->shop->id, 'device_type_id' => $type, 'name' => 'Sample'] + $now);
        $this->device = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->shop->id, 'brand' => 'Sample', 'model' => 'Sample Phone 1', 'active' => 1,
            'device_type_id' => $type, 'device_brand_id' => $brand] + $now);
        DB::table('ra_repair_services')->insert(['ra_shop_id' => $this->shop->id, 'device_brand' => 'Sample', 'device_model' => 'Sample Phone 1', 'repair_name' => 'Screen', 'model_key' => 'sample-phone-1', 'repair_key' => 'screen',
            'price_pence' => 8000, 'is_active' => 1, 'publish_website' => true, 'device_id' => $this->device] + $now);
        StorefrontTenant::use($this->shop->id, $this->branch->id);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function user(RaShop $shop, string $email): User
    {
        return User::create(['name' => 'Owner', 'email' => $email, 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    private function methods(array $on, int $shop = 0, array $free = []): void
    {
        foreach (['in_store', 'postal', 'collection', 'on_site'] as $m) {
            DB::table('ra_workflow_service_methods')->updateOrInsert(['ra_shop_id' => $shop ?: $this->shop->id, 'workflow' => 'repair', 'method' => $m],
                ['enabled' => in_array($m, $on, true), 'charge_enabled' => !in_array($m, $free, true), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function charge(string $key, int $pence): void
    {
        DB::table('ra_service_charges')->insert(['ra_shop_id' => $this->shop->id, 'charge_key' => $key, 'label' => $key, 'price_pence' => $pence, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function tariff(string $type, string $prefix, int $pence, array $extra = []): int
    {
        return DB::table('ra_postcode_tariffs')->insertGetId(['ra_shop_id' => $this->shop->id, 'booking_type' => $type, 'postcode_prefix' => $prefix, 'price_pence' => $pence,
            'created_at' => now(), 'updated_at' => now()] + $extra);
    }

    private function profile(): array
    {
        return json_decode(json_encode(app(RaDedicatedStorefrontController::class)->profileFor($this->shop->id)), true);
    }

    private function repair(string $method, array $over = []): array
    {
        $fulfilment = ['postal' => ['mode' => 'postal', 'serviceKey' => 'standard'], 'collect' => ['mode' => 'collect_return'], 'home' => ['mode' => 'at_home']][$method] ?? null;
        return StorefrontRequests::submit(array_merge(['key' => (string) Str::uuid(), 'type' => 'repair', 'name' => 'Sam Sample', 'email' => 'sam@example.test',
            'phone' => '07000 000000', 'terms' => 1, 'method' => $method, 'model' => 'repair-'.$this->device, 'service' => 'Screen', 'total' => 8000,
            'address' => ['house' => '1', 'street' => 'Sample Road', 'town' => 'Burnley', 'postcode' => 'bb11 1aa', 'extra' => null]] + ($fulfilment ? ['fulfilment' => $fulfilment] : []), $over));
    }

    private function rejects(callable $f, string $text): void
    {
        try { $f(); $this->fail('Expected rejection: '.$text); }
        catch (ValidationException $e) { $this->assertStringContainsString($text, json_encode($e->errors())); }
    }

    // ------------------------------------------------------------ flags

    public function test_flags_off_add_nothing_to_the_catalogue_and_reject_repair_modes(): void
    {
        config(['ra_website_home.enabled' => false, 'ra_website_home.repair_modes_enabled' => false]);
        $this->methods(['in_store', 'postal']);
        $p = $this->profile();
        $this->assertArrayNotHasKey('websiteHome', $p);
        $this->assertArrayNotHasKey('websitePayments', $p);
        $this->assertArrayNotHasKey('repair', $p['websiteFulfilment'] ?? []);
        $this->rejects(fn () => $this->repair('postal'), 'not available');
        $this->actingAs($this->owner)->get('/pos/website/home-content')->assertNotFound();
    }

    public function test_never_configured_shop_keeps_store_only_storefront(): void
    {
        $this->assertArrayNotHasKey('repair', $this->profile()['websiteFulfilment'] ?? []);
        $this->assertEquals([], $this->profile()['websiteHome']);
    }

    // ------------------------------------------------------------ slides and sections

    public function test_owner_saves_slides_and_sections_and_storefront_reads_them(): void
    {
        $this->actingAs($this->owner)->get('/pos/website/home-content?page=repair')->assertOk()->assertSee('Slides at the top');
        $this->actingAs($this->owner)->put('/pos/website/home-content/page/repair', ['revision' => 0,
            'slides' => [
                ['enabled' => 1, 'eyebrow' => 'Fast fixes', 'title' => 'Screens done today', 'copy' => 'Most screens in an hour.', 'button' => 'Book', 'cta_target' => 'repair_method', 'method' => 'postal', 'image' => '/uploads/slide.webp', 'alt' => 'A phone'],
                ['title' => '', 'copy' => ''],
                ['title' => 'Hidden slide', 'copy' => 'Not shown', 'cta_target' => 'buy'],
            ],
            'sections' => ['coverage' => ['enabled' => 1, 'title' => 'Where we visit', 'position' => 1], 'categories' => ['position' => 2]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $home = $this->profile()['websiteHome']['repair'];
        $this->assertCount(1, $home['slides']);
        $this->assertSame(['Screens done today', 'repair_method', 'postal', '/uploads/slide.webp'], [$home['slides'][0]['title'], $home['slides'][0]['ctaTarget'], $home['slides'][0]['method'], $home['slides'][0]['image']]);
        $this->assertSame(['coverage', 'categories'], array_slice($home['sectionOrder'], 0, 2));
        $this->assertSame(['enabled' => true, 'title' => 'Where we visit'], $home['sections']['coverage']);
        $this->assertFalse($home['sections']['categories']['enabled']);
        $this->assertCount(count(RaWebsiteHome::SECTIONS['repair']), $home['sectionOrder']);
        $this->assertArrayNotHasKey('buy', $this->profile()['websiteHome']);
    }

    public function test_slide_validation_rejects_bad_targets_images_and_stale_revisions(): void
    {
        $svc = app(RaWebsiteHome::class);
        $this->rejects(fn () => $svc->save($this->shop->id, 'buy', ['slides' => [['title' => 'T', 'copy' => 'C', 'cta_target' => 'javascript']]]), 'Choose where the button goes');
        $this->rejects(fn () => $svc->save($this->shop->id, 'buy', ['slides' => [['title' => 'T', 'copy' => 'C', 'cta_target' => 'repair_method', 'method' => 'walkin']]]), 'Choose which repair option');
        foreach (['http://x.test/a.png', 'javascript:alert(1)', '/uploads/../etc/passwd', 'https://x.test/a b.png'] as $bad) {
            $this->rejects(fn () => $svc->save($this->shop->id, 'buy', ['slides' => [['title' => 'T', 'copy' => 'C', 'image' => $bad]]]), 'image address');
        }
        $this->rejects(fn () => $svc->save($this->shop->id, 'buy', ['slides' => array_fill(0, 7, ['title' => 'T', 'copy' => 'C'])]), 'Up to 6 slides');
        $svc->save($this->shop->id, 'buy', ['slides' => [['title' => 'T', 'copy' => 'C', 'enabled' => 1]], 'revision' => 0]);
        $this->rejects(fn () => $svc->save($this->shop->id, 'buy', ['slides' => [], 'revision' => 0]), 'Someone else saved');
        $svc->save($this->shop->id, 'buy', ['slides' => [], 'revision' => 1]);
    }

    public function test_shops_are_isolated_and_only_owners_can_edit(): void
    {
        app(RaWebsiteHome::class)->save($this->other->id, 'repair', ['slides' => [['title' => 'Echo slide', 'copy' => 'Echo', 'enabled' => 1]]]);
        $this->assertEquals([], $this->profile()['websiteHome']);
        $manager = User::create(['name' => 'Mgr', 'email' => 'mgr@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->actingAs($manager)->get('/pos/website/home-content')->assertForbidden();
        $this->actingAs($manager)->put('/pos/website/home-content/page/repair', ['revision' => 0])->assertForbidden();
        // Another shop's tariff row cannot be relabelled.
        $echoRow = DB::table('ra_postcode_tariffs')->insertGetId(['ra_shop_id' => $this->other->id, 'booking_type' => 'collect_my_device', 'postcode_prefix' => 'M1', 'price_pence' => 900, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->put('/pos/website/home-content/repair-options', ['coverage' => ['postcode' => [$echoRow => ['area' => 'Hijack']]]])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('ra_postcode_tariffs')->where('id', $echoRow)->value('area_name'));
    }

    // ------------------------------------------------------------ public repair options

    public function test_store_only_shop(): void
    {
        $this->methods(['in_store']);
        $r = $this->profile()['websiteFulfilment']['repair'];
        $this->assertTrue($r['store']['enabled']);
        $this->assertFalse($r['postal']['enabled']);
        $this->assertFalse($r['postal']['standard']['enabled']);
        $this->assertFalse($r['postal']['instant']['enabled']);
        $this->assertFalse($r['collectReturn']['enabled']);
        $this->assertFalse($r['atHome']['enabled']);
    }

    public function test_all_methods_off_is_reported_off(): void
    {
        $this->methods([]);
        $r = $this->profile()['websiteFulfilment']['repair'];
        foreach (['store', 'postal', 'collectReturn', 'atHome'] as $k) $this->assertFalse($r[$k]['enabled'], $k);
    }

    public function test_postal_customer_paid_and_shop_paid_fees_and_wording(): void
    {
        $this->methods(['in_store', 'postal']);
        $this->charge('postal_repair', 650);
        app(RaWebsiteHome::class)->saveMethodText($this->shop->id, ['postal' => ['title' => 'Send it to us', 'description' => 'Free box', 'eta' => '3-5 working days']]);
        $p = $this->profile()['websiteFulfilment']['repair']['postal'];
        $this->assertSame(['enabled' => true, 'feePence' => 650, 'feePayer' => 'customer', 'eta' => '3-5 working days'], $p['standard']);
        $this->assertSame(['Send it to us', 'Free box'], [$p['publicTitle'], $p['publicDescription']]);
        $this->assertFalse($p['instant']['enabled']);

        $this->methods(['in_store', 'postal'], 0, ['postal']);
        $p = $this->profile()['websiteFulfilment']['repair']['postal'];
        $this->assertSame([0, 'shop'], [$p['standard']['feePence'], $p['standard']['feePayer']]);
    }

    public function test_coverage_groups_areas_with_and_without_map_points(): void
    {
        $this->methods(['collection', 'on_site']);
        $a = $this->tariff('collect_my_device', 'BB11', 1200, ['area_name' => 'Burnley area', 'town_name' => 'Burnley', 'latitude' => 53.789, 'longitude' => -2.24]);
        $this->tariff('collect_my_device', 'BB12', 1200, ['area_name' => 'Burnley area', 'town_name' => 'Burnley']);
        $this->tariff('collect_my_device', 'BB9', 1500);
        $this->tariff('fix_at_my_address', 'BB10', 2500, ['area_name' => 'Briercliffe']);
        $r = $this->profile()['websiteFulfilment']['repair'];
        $areas = collect($r['collectReturn']['coverage']['areas'])->keyBy('name');
        $this->assertSame(['BB11', 'BB12'], $areas['Burnley area']['towns'][0]['postcodePrefixes']);
        $this->assertSame([53.789, -2.24], [$areas['Burnley area']['towns'][0]['lat'], $areas['Burnley area']['towns'][0]['lng']]);
        $this->assertArrayNotHasKey('lat', $areas['BB9']['towns'][0]);
        $this->assertTrue($r['collectReturn']['feeVaries']);
        $this->assertSame('Briercliffe', $r['atHome']['coverage']['areas'][0]['name']);

        // Labels and map points are edited on the owner screen; both coordinates or neither.
        $this->actingAs($this->owner)->get('/pos/website/home-content?page=repair_options')->assertOk()->assertSee('Postcode BB11');
        $this->actingAs($this->owner)->put('/pos/website/home-content/repair-options', ['coverage' => ['postcode' => [$a => ['area' => 'Burnley', 'lat' => '53.7', 'lng' => '']]]])
            ->assertSessionHasErrors();
        $this->actingAs($this->owner)->put('/pos/website/home-content/repair-options', ['coverage' => ['postcode' => [$a => ['area' => 'Town centre', 'town' => 'Burnley', 'lat' => '', 'lng' => '']]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Town centre', null], [DB::table('ra_postcode_tariffs')->where('id', $a)->value('area_name'), DB::table('ra_postcode_tariffs')->where('id', $a)->value('latitude')]);
    }

    // ------------------------------------------------------------ Klarna

    public function test_klarna_stays_off_until_online_repair_payment_exists(): void
    {
        $svc = app(RaWebsiteHome::class);
        $this->assertSame(['repair' => ['klarna' => ['enabled' => false]]], $this->profile()['websitePayments']);
        $this->rejects(fn () => $svc->savePaymentTerms($this->shop->id, ['enabled' => 1, 'plan' => 'pay_in_3']), 'eligibility');
        $this->rejects(fn () => $svc->savePaymentTerms($this->shop->id, ['plan' => 'buy_now']), 'Choose a plan');
        $svc->savePaymentTerms($this->shop->id, ['enabled' => 1, 'plan' => 'pay_in_3', 'eligibility' => 'Subject to status. 18+, UK only.', 'min' => '50']);
        $this->assertStringContainsString('not available yet', $svc->klarnaBlocker($this->shop->id));
        $this->assertFalse($this->profile()['websitePayments']['repair']['klarna']['enabled']);
        $this->actingAs($this->owner)->get('/pos/website/home-content?page=repair_options')->assertOk()->assertSee('Not shown to customers.');
    }

    // ------------------------------------------------------------ repair requests

    public function test_repair_quote_and_postal_request_charge_the_server_amount(): void
    {
        $this->methods(['in_store', 'postal']);
        $this->charge('postal_repair', 650);
        $this->assertSame(['available' => true, 'method' => 'postal', 'feePence' => 650, 'feePayer' => 'customer'], StorefrontRequests::repairQuote(['method' => 'postal', 'address' => ['postcode' => 'BB11 1AA']]));
        $this->rejects(fn () => $this->repair('postal', ['total' => 8000]), '6.50. Please review the total');
        $key = (string) Str::uuid();
        $r = $this->repair('postal', ['key' => $key, 'total' => 8650]);
        $this->assertSame(8650, $r['total']);
        $row = DB::table('ra_public_repair_requests')->where('reference', $r['ref'])->first();
        $this->assertSame([$this->branch->id, 'postal', 650, 'due'], [(int) $row->ra_branch_id, $row->service_method, (int) $row->fee_pence, $row->payment_state]);
        $this->assertStringContainsString('Postal repair: 1, Sample Road, Burnley, BB11 1AA', $row->issue);
        $d = json_decode(DB::table('ra_storefront_requests')->where('reference', $r['ref'])->value('details'), true);
        $this->assertSame(['postal', 'customer', 650, 'not_collected'], [$d['repair_fulfilment']['mode'], $d['repair_fulfilment']['fee_payer'], $d['repair_fulfilment']['customer_fee_pence'], $d['repair_fulfilment']['payment_status']]);
        // A retry with the same key does not create a second request.
        $again = $this->repair('postal', ['key' => $key, 'total' => 8650]);
        $this->assertSame($r['ref'], $again['ref']);
        $this->assertSame(1, DB::table('ra_public_repair_requests')->where('ra_shop_id', $this->shop->id)->count());
    }

    public function test_collect_and_home_use_area_pricing_and_reject_outside_areas(): void
    {
        $this->methods(['collection', 'on_site'], 0, ['on_site']);
        $this->tariff('collect_my_device', 'BB11', 1200);
        $this->tariff('fix_at_my_address', 'BB11', 2500);
        $this->assertSame(1200, StorefrontRequests::repairQuote(['method' => 'collect', 'address' => ['postcode' => 'BB11 1AA']])['feePence']);
        $this->rejects(fn () => StorefrontRequests::repairQuote(['method' => 'collect', 'address' => ['postcode' => 'M1 1AA']]), 'outside our service area');
        $r = $this->repair('collect', ['total' => 9200]);
        $this->assertSame(9200, $r['total']);
        // Shop pays for at-home visits: the customer total is the repair alone.
        $h = $this->repair('home', ['total' => 8000]);
        $this->assertSame(8000, $h['total']);
        // A browser that still shows a fee the shop does not charge gets told the real amount.
        $this->rejects(fn () => $this->repair('home', ['total' => 10500]), 'no charge for this repair option');
        $this->assertSame('shop', json_decode(DB::table('ra_storefront_requests')->where('reference', $h['ref'])->value('details'), true)['repair_fulfilment']['fee_payer']);
    }

    public function test_repair_modes_reject_branch_visit_missing_address_and_disabled_methods(): void
    {
        $this->methods(['in_store', 'postal']);
        $this->rejects(fn () => $this->repair('postal', ['branch' => $this->branch->id]), 'without a branch');
        $this->rejects(fn () => $this->repair('postal', ['visit' => 'walk-in']), 'visit');
        $this->rejects(fn () => $this->repair('postal', ['address' => null]), 'address');
        $this->rejects(fn () => $this->repair('postal', ['fulfilment' => ['mode' => 'at_home']]), 'fulfilment');
        $this->rejects(fn () => $this->repair('collect'), 'not available');
        $this->rejects(fn () => StorefrontRequests::repairQuote(['method' => 'store']), 'not available');
    }

    /** Owner, 29 Dec 2026: the website shows whichever ways a shop switches on, with the shop's own charges. */
    public function test_shop_website_reads_the_ways_and_charges_from_the_pos(): void
    {
        $page = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));
        $older = file_get_contents(resource_path('storefront-themes/phonelabs-v3/1.0.0/index.html'));
        foreach ([$page, $older] as $html) {
            $this->assertStringContainsString("websiteFulfilment?.repair", $html);
            $this->assertStringContainsString("action:'repair_quote'", $html);
        }
        foreach (['7.99:', '14.99', '24.99'] as $sample) $this->assertStringNotContainsString($sample, $page);
        $this->assertStringNotContainsString("repairMethods.filter(m=>m[0]==='store')", $page);

        // A shop that never saved this page starts with In store ticked, so its first save does not take store visits away.
        $this->actingAs($this->owner);
        $svc = app(\App\Services\RaServiceQuote::class);
        $this->assertTrue($svc->methods($this->shop->id)['repair']['in_store']['enabled']);
        $this->assertFalse($svc->methods($this->shop->id)['repair']['postal']['enabled']);
        $svc->saveMethods($this->shop->id, ['repair' => ['collection' => ['enabled' => 1]]]);
        $this->assertFalse($svc->methods($this->shop->id)['repair']['in_store']['enabled']);
        $r = $this->profile()['websiteFulfilment']['repair'];
        $this->assertSame([false, false, true, false], [$r['store']['enabled'], $r['postal']['enabled'], $r['collectReturn']['enabled'], $r['atHome']['enabled']]);
    }

    // ------------------------------------------------------------ staging preview

    public function test_preview_requires_flag_and_valid_token_and_checks_origin(): void
    {
        StorefrontTenant::reset();
        // Synthetic stand-in for the package (the real one stays on the server, outside the repository).
        $dir = sys_get_temp_dir().'/ra-preview-pkg-'.getmypid();
        @mkdir($dir.'/assets', 0777, true);
        file_put_contents($dir.'/index.html', "<!doctype html><html><head><title>Sample</title></head><body><img src=\"assets/logo.png\"><script src=\"/retail-account.js\"></script><script>fetch('/shop-catalogue.php');fetch('/shop-request.php');</script></body></html>");
        file_put_contents($dir.'/retail-account.js', '/* sample */');
        file_put_contents($dir.'/assets/logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));
        config(['ra_website_home.preview_package_path' => $dir]);
        $this->methods(['in_store', 'postal']);
        app(RaWebsiteHome::class)->save($this->shop->id, 'repair', ['slides' => [['title' => 'T', 'copy' => 'C', 'enabled' => 1, 'image' => 'assets/workshop.webp']]]);
        $token = RaStorefrontPreview::token($this->shop->id);
        $this->assertStringEndsWith('/storefront-preview/'.$token, RaStorefrontPreview::url($this->shop->id));
        $this->get('/storefront-preview/'.$token.'/')->assertOk()->assertSee('Staging preview', false)->assertSee('/storefront-preview/'.$token.'/shop-catalogue.php', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $cat = $this->getJson('/storefront-preview/'.$token.'/shop-catalogue.php')->assertOk()->json();
        $this->assertSame('repair-'.$this->device, collect($cat['items'])->firstWhere('channel', 'repair')['id']);
        $this->assertTrue($cat['shop']['websiteFulfilment']['repair']['postal']['enabled']);
        $this->assertSame('/storefront-preview/'.$token.'/assets/workshop.webp', $cat['shop']['websiteHome']['repair']['slides'][0]['image']);
        $this->get('/storefront-preview/'.$this->shop->id.'-'.str_repeat('0', 32).'/')->assertNotFound();
        $this->get('/storefront-preview/'.$token.'/assets/logo.png')->assertOk();

        $url = '/storefront-preview/'.$token.'/shop-request.php';
        $this->postJson($url, ['action' => 'repair_quote', 'method' => 'postal', 'address' => ['postcode' => 'BB11 1AA']], ['Origin' => 'https://evil.example'])->assertForbidden();
        $this->postJson($url, ['action' => 'repair_quote', 'method' => 'postal', 'address' => ['postcode' => 'BB11 1AA']], ['Origin' => 'http://localhost'])
            ->assertOk()->assertJson(['available' => true, 'feePence' => 0, 'feePayer' => 'customer']);

        $this->get('/storefront-preview/'.$token.'/retail-account.js')->assertOk();
        config(['ra_website_home.preview_enabled' => false]);
        $this->get('/storefront-preview/'.$token.'/')->assertNotFound();
        config(['ra_website_home.preview_enabled' => true, 'ra_website_home.preview_package_path' => $dir.'-missing']);
        $this->get('/storefront-preview/'.$token.'/')->assertStatus(503);
    }
}
