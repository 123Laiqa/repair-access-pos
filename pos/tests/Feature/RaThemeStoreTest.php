<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaStorefrontThemes;
use App\Services\RaThemeGoLive;
use App\Services\RaThemeStore;
use App\Services\ThemeStore\DomainChecker;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Brief 16 Dec 2026: Theme Store licences, prices, checkout holds, install and go-live. Synthetic shops, simulated
 * test payments and a fake DNS checker only: no money, DNS or hosting is touched.
 */
class RaThemeStoreTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private User $owner; private User $rival; private User $manager; private User $admin; private string $tmp;
    private const HTML = '<!doctype html><html><head><title>__RA_TITLE_HTML__</title></head><body><h1>__RA_HEADING_HTML__</h1><p>THEME-MARK</p><script nonce="__RA_NONCE__">const RA=__RA_COPY_JSON__;</script></body></html>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->tmp = sys_get_temp_dir().'/ra-theme-store-'.bin2hex(random_bytes(4));
        foreach (['bright-repair' => 'Bright Repair', 'calm-retail' => 'Calm Retail', 'gold-trade' => 'Gold Trade'] as $slug => $name) {
            $dir = "{$this->tmp}/$slug/1.0.0";
            @mkdir($dir, 0777, true);
            file_put_contents("$dir/manifest.json", json_encode(['slug' => $slug, 'version' => '1.0.0', 'name' => $name, 'category' => 'retail',
                'contract' => 'ra-storefront-v1', 'template' => 'index.html', 'status' => 'ready', 'description' => 'Sample', 'source' => 'Test']));
            file_put_contents("$dir/index.html", str_replace('THEME-MARK', 'THEME-'.$slug, self::HTML));
        }
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_storefront_themes.store_enabled' => true,
            'ra_storefront_themes.gateway' => 'simulated', 'ra_storefront_themes.path' => $this->tmp, 'ra_storefront_themes.demo_domain' => null,
            'ra_storefront_themes.sites_domain' => 'sites.staging.test', 'ra_storefront_themes.hold_minutes' => 30]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample Store Phones', 'slug' => 'sample-store-phones', 'contact_email' => 's@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'Sample High St', 'is_active' => 1] + $now);
        $this->other = DB::table('ra_shops')->insertGetId(['name' => 'Sample Rival', 'slug' => 'sample-rival', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->other, 'name' => 'Sample Rival Branch', 'is_active' => 1] + $now);
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $this->owner = $mk('owner', 'owner@store.test', $this->shop);
        $this->manager = $mk('manager', 'manager@store.test', $this->shop);
        $this->rival = $mk('owner', 'owner@rival-store.test', $this->other);
        $this->admin = $mk('super_admin', 'admin@store.test', null);
        RaThemeStore::$gateway = null;
        RaThemeGoLive::$checker = null;
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        RaThemeGoLive::$checker = null;
        exec('rm -rf '.escapeshellarg($this->tmp));
        parent::tearDown();
    }

    private function t(string $slug): array
    {
        return RaStorefrontThemes::find($slug, '1.0.0');
    }

    private function buy(User $u, string $slug, ?int $total = null)
    {
        return $this->actingAs($u)->post("/pos/website/themes/$slug/1.0.0/use", ['confirm' => '1'] + ($total === null ? [] : ['total' => $total]));
    }

    private function refOf(int $shop): string
    {
        return (string) DB::table('ra_theme_orders')->where('ra_shop_id', $shop)->orderByDesc('id')->value('provider_ref');
    }

    private function pay(User $u, string $ref, string $result = 'paid')
    {
        return $this->actingAs($u)->post("/pos/website/themes/checkout/$ref", ['result' => $result]);
    }

    public function test_standard_first_theme_costs_only_the_licence_and_installs_once_on_the_subdomain(): void
    {
        $this->actingAs($this->owner)->get('/pos/website/themes/bright-repair/1.0.0/use')->assertOk()
            ->assertSee('Website licence (one-off, includes one standard design)')->assertSee('£850.00')->assertSee('Continue to payment');
        $r = $this->buy($this->owner, 'bright-repair', 85000);
        $ref = $this->refOf($this->shop);
        $r->assertRedirect(route('ra.website.themes.test-pay', $ref));
        // Held for this shop: the rival sees it reserved and cannot buy it.
        $this->assertSame('held', DB::table('ra_theme_claims')->where('theme_slug', 'bright-repair')->value('status'));
        $this->actingAs($this->rival)->get('/pos/website/themes')->assertSee('Reserved');
        $this->buy($this->rival, 'bright-repair')->assertSessionHasErrors('theme');
        $this->actingAs($this->owner)->get("/pos/website/themes/checkout/$ref")->assertOk()->assertSee('£850.00')->assertSee('Pay (test)');
        $this->actingAs($this->rival)->get("/pos/website/themes/checkout/$ref")->assertNotFound();   // another shop's checkout

        $this->pay($this->owner, $ref)->assertSessionHas('message');
        $this->pay($this->owner, $ref);                                             // pressed twice
        $this->assertSame('duplicate', RaThemeStore::paymentEvent('sim_evt_'.$ref.'_paid', $ref, 'paid'));
        $this->assertSame('already_paid', RaThemeStore::paymentEvent('provider-retry-2', $ref, 'paid'));   // a new event id for the same payment
        $this->assertSame(1, DB::table('ra_website_licences')->where('ra_shop_id', $this->shop)->count());
        $this->assertSame('payment', DB::table('ra_website_licences')->where('ra_shop_id', $this->shop)->value('source'));
        $this->assertSame(1, DB::table('ra_theme_orders')->where('ra_shop_id', $this->shop)->count());
        $this->assertSame(1, DB::table('ra_theme_claims')->where('ra_shop_id', $this->shop)->where('status', 'sold')->count());
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame(['sample-store-phones.sites.staging.test', 'installed', 'bright-repair'], [$site->subdomain, $site->status, $site->theme_slug]);
        $this->assertSame(1, DB::table('ra_frontend_sites')->where('host', $site->subdomain)->count());
        $fs = DB::table('ra_frontend_sites')->where('host', $site->subdomain)->first();
        $this->assertSame($this->shop, (int) $fs->ra_shop_id);
        $this->assertSame((int) DB::table('ra_branches')->where('ra_shop_id', $this->shop)->value('id'), (int) $fs->default_branch_id);
        $this->assertFalse((bool) $fs->preview_only, 'a new test website takes bookings');
        // The subdomain shows the design; the main domain is not published.
        $this->assertStringContainsString('THEME-bright-repair', RaThemeStore::templateForHost($this->shop, $site->subdomain));
        $this->assertNull(RaThemeStore::templateForHost($this->shop, 'www.sample-store.test'));
        $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
        // Sold to the rival, never sold twice.
        $this->actingAs($this->rival)->get('/pos/website/themes')->assertSee('Sold');
        $this->buy($this->rival, 'bright-repair')->assertSessionHasErrors('theme');
    }

    public function test_keep_free_licenses_a_design_at_no_cost_even_with_purchases_closed(): void
    {
        config(['ra_storefront_themes.gateway' => 'off']);
        \App\Services\RaKeepFree::set(true, $this->admin->id);
        $this->buy($this->owner, 'bright-repair', 0)->assertSessionHasNoErrors();
        $order = DB::table('ra_theme_orders')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame([0, null], [(int) $order->total_pence, $order->provider_ref], 'recorded at £0, no payment page');
        $this->assertSame('grant', DB::table('ra_website_licences')->where('ra_shop_id', $this->shop)->value('source'));
        $this->assertSame('sold', DB::table('ra_theme_claims')->where('theme_slug', 'bright-repair')->value('status'));
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'themes.licence_granted')->where('ra_shop_id', $this->shop)->exists());
        $this->assertSame(1, \App\Services\RaKeepFree::given()['Website licences']);
    }

    public function test_with_purchases_closed_no_payment_page_opens_but_a_granted_licence_still_installs_a_standard_design(): void
    {
        // Live, 18 Dec 2026: themes on for browsing and previews, paid checkout closed (RA_THEME_GATEWAY=off).
        config(['ra_storefront_themes.gateway' => 'off']);
        $this->actingAs($this->owner)->get('/pos/website/themes/bright-repair/1.0.0/use')->assertOk()
            ->assertSee('data-purchases-closed', false)->assertDontSee('Continue to payment')->assertDontSee('Test payments only');
        $this->buy($this->owner, 'bright-repair', 85000)->assertSessionHasErrors('theme');
        $this->assertSame(0, DB::table('ra_theme_orders')->count());
        $this->assertSame(0, DB::table('ra_theme_claims')->count());

        RaThemeStore::grant($this->shop, $this->admin->id, 'Pays for the website already');
        $this->actingAs($this->owner)->get('/pos/website/themes/bright-repair/1.0.0/use')->assertOk()->assertDontSee('data-purchases-closed', false);
        $this->buy($this->owner, 'bright-repair', 0)->assertSessionHasNoErrors();
        $this->assertSame('sold', DB::table('ra_theme_claims')->where('theme_slug', 'bright-repair')->value('status'));
        $this->assertNull(DB::table('ra_theme_orders')->whereNotNull('provider_ref')->value('id'));
    }

    public function test_premium_first_theme_adds_its_price_and_a_grant_removes_only_the_licence(): void
    {
        RaThemeStore::setPrice('gold-trade', 5000, $this->admin->id, 'premium');
        $q = RaThemeStore::quote($this->shop, $this->t('gold-trade'));
        $this->assertSame([85000, 5000], array_column($q['lines'], 'pence'));
        $this->assertSame(90000, $q['total']);

        $this->actingAs($this->admin)->post('/admin/theme-licences', ['shop' => $this->shop, 'note' => 'Existing website customer'])->assertSessionHas('message');
        $this->actingAs($this->admin)->post('/admin/theme-licences', ['shop' => $this->shop, 'note' => 'again']);
        $this->assertSame(1, DB::table('ra_website_licences')->where('ra_shop_id', $this->shop)->count());
        $this->assertSame(5000, RaThemeStore::quote($this->shop, $this->t('gold-trade'))['total']);   // premium still charged
        $this->assertSame(0, RaThemeStore::quote($this->shop, $this->t('calm-retail'))['total']);      // standard free with the licence

        // A free design with a licence installs straight away, without a payment page.
        $this->buy($this->owner, 'calm-retail', 0)->assertRedirect(route('ra.website.themes'));
        $this->assertSame('paid', DB::table('ra_theme_orders')->where('ra_shop_id', $this->shop)->value('status'));
        $this->assertSame('installed', DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->value('status'));
        $this->assertSame(1, DB::table('ra_website_licences')->count());
        $this->assertTrue(DB::table('ra_audit_logs')->where('action', 'themes.licence_granted')->exists());

        // Only Super Admin sets prices and grants.
        $this->actingAs($this->owner)->post('/admin/theme-catalogue/gold-trade/price', ['price' => '0'])->assertForbidden();
        $this->actingAs($this->owner)->post('/admin/theme-licences', ['shop' => $this->other, 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/theme-catalogue/gold-trade/price', ['price' => '20', 'tier' => 'premium'])->assertSessionHas('message');
        $this->assertSame(2000, RaThemeStore::price('gold-trade'));
        $this->actingAs($this->admin)->get('/admin/theme-catalogue')->assertOk()->assertSee('Website licences')->assertSee('Sample Store Phones');
    }

    public function test_switching_charges_the_new_design_only_and_earlier_designs_stay_reserved_with_free_switch_back(): void
    {
        RaThemeStore::grant($this->shop, $this->admin->id, 'Existing customer');
        RaThemeStore::checkout($this->shop, $this->owner->id, $this->t('calm-retail'));
        RaThemeStore::setPrice('gold-trade', 2000, $this->admin->id, 'premium');
        $q = RaThemeStore::quote($this->shop, $this->t('gold-trade'));
        $this->assertSame(['switch', 2000], [$q['kind'], $q['total']]);
        $this->assertSame(0, RaThemeStore::quote($this->shop, $this->t('calm-retail'))['total']);   // re-selecting your own design

        $this->buy($this->owner, 'gold-trade', 2000);
        $ref = $this->refOf($this->shop);
        // While paying, the shop keeps its current design.
        $this->assertSame('calm-retail', DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->value('theme_slug'));
        $this->pay($this->owner, $ref);
        $this->assertSame('gold-trade', RaThemeStore::active($this->shop));
        $this->assertEqualsCanonicalizing(['calm-retail', 'gold-trade'], RaThemeStore::ownedSlugs($this->shop));
        $this->assertSame(1, DB::table('ra_frontend_sites')->where('ra_shop_id', $this->shop)->count());   // same site, not a second one

        // The earlier design stays reserved: other shops see it as Sold and cannot buy it.
        $this->actingAs($this->rival)->get('/pos/website/themes')->assertSee('Sold');
        $this->buy($this->rival, 'calm-retail', 85000)->assertSessionHasErrors('theme');
        // The owner switches back at no charge, with no new order.
        $orders = DB::table('ra_theme_orders')->count();
        $this->actingAs($this->owner)->get('/pos/website/themes')->assertSee('Switch back to this design')->assertSee('Yours · on your site');
        $this->actingAs($this->owner)->get('/pos/website/themes/calm-retail/1.0.0/use')->assertSee('Switching back to it is free')->assertSee('Switch back (free)');
        $this->buy($this->owner, 'calm-retail', 0)->assertRedirect(route('ra.website.themes'))->assertSessionHas('message');
        $this->assertSame('calm-retail', RaThemeStore::active($this->shop));
        $this->assertSame($orders, DB::table('ra_theme_orders')->count());
        $this->assertSame(1, DB::table('ra_website_licences')->count());
    }

    public function test_standard_and_premium_sections_and_unpriced_premium_cannot_be_bought(): void
    {
        RaThemeStore::setPrice('gold-trade', 5000, $this->admin->id, 'premium');
        $page = $this->actingAs($this->owner)->get('/pos/website/themes')->assertOk()->assertSee('Standard designs (2)')->assertSee('Premium designs (1)')
            ->assertSee('Premium design £50.00');
        $html = $page->getContent();
        $this->assertGreaterThan(strpos($html, 'Premium designs'), strpos($html, 'data-theme="gold-trade"'));
        $this->assertLessThan(strpos($html, 'Premium designs'), strpos($html, 'data-theme="calm-retail"'));
        // A standard design never costs more than the licence, whatever price is stored.
        RaThemeStore::setPrice('calm-retail', 9900, $this->admin->id, 'standard');
        $this->assertSame(85000, RaThemeStore::quote($this->shop, $this->t('calm-retail'))['total']);
        // Premium with no price: listed as coming soon, refused at checkout.
        DB::table('ra_theme_prices')->where('slug', 'gold-trade')->update(['price_pence' => 0]);
        $this->actingAs($this->owner)->get('/pos/website/themes')->assertSee('price coming soon');
        $this->assertSame('unavailable', RaThemeStore::quote($this->shop, $this->t('gold-trade'))['kind']);
        $this->buy($this->owner, 'gold-trade')->assertSessionHasErrors('theme');
        $this->expectException(ValidationException::class);
        RaThemeStore::setPrice('gold-trade', 0, $this->admin->id, 'premium');
    }

    public function test_failed_or_expired_payment_releases_the_design_and_a_late_payment_never_double_sells(): void
    {
        $this->buy($this->owner, 'bright-repair', 85000);
        $ref = $this->refOf($this->shop);
        $this->pay($this->owner, $ref, 'failed');
        $this->assertSame('failed', DB::table('ra_theme_orders')->where('provider_ref', $ref)->value('status'));
        $this->assertFalse(DB::table('ra_theme_claims')->where('theme_slug', 'bright-repair')->exists());
        $this->assertNull(RaThemeStore::licence($this->shop));

        // Expired hold: another shop may take the design; the first shop's late payment is flagged for refund.
        $this->buy($this->owner, 'bright-repair', 85000);
        $ref2 = $this->refOf($this->shop);
        $this->travel(31)->minutes();
        $this->actingAs($this->rival)->get('/pos/website/themes')->assertSee('Available');
        $this->buy($this->rival, 'bright-repair', 85000)->assertRedirect();
        $this->assertSame('expired', DB::table('ra_theme_orders')->where('provider_ref', $ref2)->value('status'));
        $rivalRef = $this->refOf($this->other);
        $this->assertSame('fulfilled', RaThemeStore::paymentEvent('rival-paid', $rivalRef, 'paid'));
        $this->assertSame('needs_refund', RaThemeStore::paymentEvent('late-paid-2', $ref2, 'paid'));
        $this->assertSame($this->other, (int) DB::table('ra_theme_claims')->where('theme_slug', 'bright-repair')->value('ra_shop_id'));
        $this->assertNull(RaThemeStore::licence($this->shop));
        $this->assertNull(DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->value('status'));

        // A paid event after the hold lapsed, with nobody else taking it, still completes.
        $this->travelBack();
        $this->buy($this->owner, 'calm-retail', 85000);
        $ref3 = $this->refOf($this->shop);
        $this->travel(40)->minutes();
        $this->assertSame('fulfilled', RaThemeStore::paymentEvent('late-but-free', $ref3, 'paid'));
        $this->assertSame('installed', DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->value('status'));
        $this->artisan('ra:theme-holds-expire')->assertSuccessful();
    }

    public function test_simultaneous_claims_one_shop_wins_and_repeated_clicks_reuse_one_checkout(): void
    {
        $a = RaThemeStore::checkout($this->shop, $this->owner->id, $this->t('bright-repair'));
        $again = RaThemeStore::checkout($this->shop, $this->owner->id, $this->t('bright-repair'));
        $this->assertSame($a['order']->id, $again['order']->id);
        $this->assertSame($a['url'], $again['url']);
        try {
            RaThemeStore::checkout($this->other, $this->rival->id, $this->t('bright-repair'));
            $this->fail('second shop should not hold the same design');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Another shop is buying this design', $e->getMessage());
        }
        // A race that reaches the database: the unique design column refuses the second hold.
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        DB::table('ra_theme_claims')->insert(['theme_slug' => 'bright-repair', 'ra_shop_id' => $this->other, 'version' => '1.0.0', 'claimed_by' => $this->rival->id,
            'status' => 'held', 'hold_expires_at' => now()->addMinutes(30), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_starting_another_checkout_releases_the_earlier_hold_and_price_changes_ask_again(): void
    {
        RaThemeStore::checkout($this->shop, $this->owner->id, $this->t('bright-repair'));
        RaThemeStore::checkout($this->shop, $this->owner->id, $this->t('calm-retail'));
        $this->assertFalse(DB::table('ra_theme_claims')->where('theme_slug', 'bright-repair')->exists());
        RaThemeStore::setPrice('gold-trade', 5000, $this->admin->id, 'premium');
        $this->buy($this->owner, 'gold-trade', 85000)->assertSessionHasErrors('theme');   // saw £850, it is now £900
        $this->assertFalse(DB::table('ra_theme_orders')->where('theme_slug', 'gold-trade')->exists());
    }

    public function test_only_the_owner_can_buy_and_the_store_stays_off_by_default(): void
    {
        $this->buy($this->manager, 'bright-repair')->assertForbidden();
        $this->buy($this->owner, 'bright-repair', 85000);
        $ref = $this->refOf($this->shop);
        $this->actingAs($this->manager)->post("/pos/website/themes/checkout/$ref", ['result' => 'paid'])->assertForbidden();
        $this->actingAs($this->rival)->post("/pos/website/themes/checkout/$ref", ['result' => 'paid'])->assertNotFound();
        $this->assertSame('pending', DB::table('ra_theme_orders')->where('provider_ref', $ref)->value('status'));

        config(['ra_storefront_themes.gateway' => 'stripe']);
        $this->actingAs($this->owner)->get("/pos/website/themes/checkout/$ref")->assertNotFound();
        config(['ra_storefront_themes.store_enabled' => false]);
        $this->assertFalse(RaThemeStore::enabled());
        $this->actingAs($this->owner)->get('/pos/website/themes/calm-retail/1.0.0/use')->assertOk()->assertDontSee('Website licence (one-off');
    }

    private function fakeDns(array $over = []): void
    {
        $token = RaThemeGoLive::token($this->shop);
        RaThemeGoLive::$checker = new class(array_merge(['txt' => [$token], 'a' => ['203.0.113.10'], 'cname' => null, 'ssl' => ['ok' => true, 'detail' => 'Valid']], $over)) implements DomainChecker {
            public function __construct(private array $d) {}
            public function txt(string $host): array { return $this->d['txt']; }
            public function a(string $host): array { return $this->d['a']; }
            public function cname(string $host): ?string { return $this->d['cname']; }
            public function ssl(string $host): array { return $this->d['ssl']; }
        };
    }

    public function test_go_live_switches_only_after_every_check_and_rolls_back(): void
    {
        config(['ra_storefront_themes.golive_enabled' => true, 'ra_storefront_themes.publish_enabled' => true, 'ra_storefront_themes.server_ips' => ['203.0.113.10']]);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop, 'domain' => 'www.sample-store.test', 'display_name' => 'Sample Store', 'created_at' => now(), 'updated_at' => now()]);
        RaThemeStore::grant($this->shop, $this->admin->id, 'Existing customer');
        RaThemeStore::checkout($this->shop, $this->owner->id, $this->t('calm-retail'));
        $this->assertTrue(RaStorefrontThemes::publishEnabled(), 'publishing flag for this test');

        // Wrong DNS: nothing changes.
        $this->fakeDns(['a' => ['198.51.100.7']]);
        $this->actingAs($this->owner)->get('/pos/website/themes/go-live?check=1')->assertOk()->assertSee('www.sample-store.test')
            ->assertSee('_repairaccess.www.sample-store.test')->assertSee('❌');
        $this->actingAs($this->owner)->post('/pos/website/themes/go-live', ['domain' => 'www.sample-store.test', 'confirm' => '1'])->assertSessionHasErrors('golive');
        $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
        // Missing TXT or expired certificate: nothing changes.
        $this->fakeDns(['txt' => []]);
        $this->actingAs($this->owner)->post('/pos/website/themes/go-live', ['domain' => 'www.sample-store.test', 'confirm' => '1'])->assertSessionHasErrors('golive');
        $this->fakeDns(['ssl' => ['ok' => false, 'detail' => 'expired']]);
        $this->actingAs($this->owner)->post('/pos/website/themes/go-live', ['domain' => 'www.sample-store.test', 'confirm' => '1'])->assertSessionHasErrors('golive');
        // Another shop's domain is refused.
        $this->fakeDns();
        $this->actingAs($this->owner)->post('/pos/website/themes/go-live', ['domain' => 'www.rival.test', 'confirm' => '1'])->assertSessionHasErrors('golive');
        $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
        $this->assertSame(4, DB::table('ra_audit_logs')->where('action', 'themes.golive_blocked')->count());

        // Everything passes: the main domain switches, and the previous (standard) design is kept for rollback.
        $this->actingAs($this->manager)->post('/pos/website/themes/go-live', ['domain' => 'www.sample-store.test', 'confirm' => '1'])->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/website/themes/go-live', ['domain' => 'www.sample-store.test', 'confirm' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('calm-retail', DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
        $site = DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame(['standard', 'www.sample-store.test'], [$site->previous_theme, $site->live_domain]);
        $this->assertStringContainsString('THEME-calm-retail', RaStorefrontThemes::publishedTemplate($this->shop));

        $rb = $this->actingAs($this->owner)->post('/pos/website/themes/go-live/rollback');
        $rb->assertSessionHasNoErrors()->assertSessionHas('message');
        $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
        $this->assertNull(RaStorefrontThemes::publishedTemplate($this->shop));
        $this->actingAs($this->owner)->post('/pos/website/themes/go-live/rollback')->assertSessionHasErrors('golive');

        config(['ra_storefront_themes.golive_enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/website/themes/go-live')->assertNotFound();
    }

    // ---------- Website Management opens as the theme store (owner, 22 Dec 2026) ----------

    private function choose(User $u, string $slug)
    {
        return $this->actingAs($u)->post('/pos/website/themes/choose', ['theme' => $slug, 'version' => '1.0.0']);
    }

    public function test_theme_first_is_off_by_default(): void
    {
        $this->assertFalse((require config_path('ra_website_setup.php'))['theme_first']);
        $this->actingAs($this->owner)->get('/pos/website-management')->assertOk()->assertSee('data-step="details"', false)->assertDontSee('data-theme-first', false)->assertDontSee('data-your-theme', false);
    }

    public function test_theme_first_store_then_steps_then_pay_last(): void
    {
        config(['ra_website_setup.theme_first' => true]);
        $this->actingAs($this->owner)->get('/pos/website-management')->assertOk()->assertSee('data-theme-first', false)->assertSee('Bright Repair')->assertSee('Choose this theme')
            ->assertDontSee('data-step=', false)->assertDontSee('Keep my website as it is')->assertDontSee('Use this theme');
        $this->get('/pos/website-management?view=all')->assertOk()->assertSee('Site settings');
        $this->actingAs($this->manager)->get('/pos/website-management')->assertForbidden();
        $this->choose($this->owner, 'bright-repair')->assertRedirect(route('ra.website.hub'));
        $this->assertSame([0, 0, 0], [DB::table('ra_theme_orders')->count(), DB::table('ra_theme_claims')->count(), DB::table('ra_website_licences')->count()]);
        $html = $this->get('/pos/website-management')->assertOk()->assertDontSee('data-theme-first', false)->assertSee('Change theme')->assertSee('Bright Repair')->assertSee('One payment of £850.00')->getContent();
        $this->assertStringContainsString('data-step="design" data-state="done"', $html);
        $this->assertGreaterThan(strpos($html, 'data-step="extras"'), strpos($html, 'data-step="golive"'));
        $this->post('/pos/website-management/steps/golive', ['action' => 'done'])->assertStatus(422);   // only real payment finishes it
        // Change it, still free.
        $this->get('/pos/website/themes')->assertOk()->assertSee('Change theme')->assertSee('Your theme')->assertDontSee('Use this theme');
        $this->choose($this->owner, 'calm-retail');
        $this->assertSame('calm-retail', \App\Services\RaWebsiteSetup::theme($this->shop)['slug']);
        // Pay at the end, through the existing checkout.
        $pay = $this->buy($this->owner, 'calm-retail', 85000)->headers->get('Location');
        $this->post($pay, ['result' => 'paid'])->assertRedirect();
        $this->assertStringContainsString('data-step="golive" data-state="done"', $this->get('/pos/website-management')->getContent());
        $this->get('/pos/website/themes')->assertSee('Theme Shop')->assertSee('Use this theme');
    }

    public function test_theme_first_free_licence_means_nothing_to_pay(): void
    {
        config(['ra_website_setup.theme_first' => true]);
        RaThemeStore::grant($this->shop, $this->admin->id, 'Existing shop');
        $this->choose($this->owner, 'bright-repair');
        $this->get('/pos/website-management')->assertSee('nothing to pay')->assertDontSee('One payment of');
        $this->buy($this->owner, 'bright-repair', 0)->assertRedirect(route('ra.website.themes'));
        $this->assertSame('bright-repair', RaThemeStore::active($this->shop));
    }

    public function test_theme_first_closed_payments_taken_themes_and_shops_with_a_website(): void
    {
        config(['ra_website_setup.theme_first' => true, 'ra_storefront_themes.gateway' => 'off', 'ra_storefront_themes.publish_enabled' => true]);
        $this->choose($this->owner, 'bright-repair');
        $this->get('/pos/website-management')->assertSee('Payment isn’t open yet');
        $this->post('/pos/website/themes/publish')->assertStatus(409);   // no way round paying
        RaThemeStore::grant($this->other, $this->admin->id, 'Existing shop');
        $this->buy($this->rival, 'bright-repair', 0);
        $this->actingAs($this->owner)->get('/pos/website-management')->assertSee('Taken by another shop')->assertSee('Please choose another theme');
        RaThemeStore::setPrice('gold-trade', 5000, $this->admin->id, 'premium');
        DB::table('ra_theme_prices')->where('slug', 'gold-trade')->update(['price_pence' => 0]);
        $this->choose($this->owner, 'gold-trade')->assertSessionHasErrors('theme');
        // A shop that already has a website may keep it as it is.
        DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->delete();
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop, 'domain' => 'sample-store.test', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/pos/website-management')->assertSee('Keep my website as it is');
        $this->post('/pos/website-management/steps/design', ['action' => 'skip'])->assertRedirect();
        $this->get('/pos/website-management')->assertSee('the design you already have')->assertSee('Select theme');
        $this->choose($this->owner, 'calm-retail');
        $this->assertStringContainsString('data-step="design" data-state="done"', $this->get('/pos/website-management')->getContent());
    }

    public function test_free_licence_for_shops_already_on_the_hosting(): void
    {
        $this->assertSame(1, \App\Services\RaFreeLicences::remember(['Sample-Store.co.uk', 'sample-store.co.uk', 'pilot.test', 'not a domain']));
        $this->assertSame(0, \App\Services\RaFreeLicences::remember(['sample-store.co.uk']));
        // Typing the address into website settings is not proof.
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->other, 'domain' => 'sample-store.co.uk', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(RaThemeStore::licence($this->other));
        $setup = fn ($shop, $status) => ['ra_shop_id' => $shop, 'domain' => 'sample-store.co.uk', 'pos_host' => "pos$shop.sample-store.co.uk", 'status' => 'queued',
            'verification_status' => $status, 'created_at' => now(), 'updated_at' => now()];
        DB::table('ra_hosting_setups')->insert($setup($this->shop, 'pending'));
        $this->assertNull(RaThemeStore::licence($this->shop));
        DB::table('ra_hosting_setups')->update(['verification_status' => 'verified']);
        $this->assertSame(0, (int) RaThemeStore::licence($this->shop)->amount_pence);
        $this->assertSame(0, RaThemeStore::quote($this->shop, $this->t('bright-repair'))['total']);
        RaThemeStore::setPrice('gold-trade', 5000, $this->admin->id, 'premium');
        $this->assertSame(5000, RaThemeStore::quote($this->shop, $this->t('gold-trade'))['total']);   // website licence only
        DB::table('ra_hosting_setups')->insert($setup($this->other, 'verified'));
        $this->assertNull(RaThemeStore::licence($this->other));   // one address, one shop
    }

    public function test_free_mode_gives_every_shop_a_licence_it_keeps_and_later_shops_pay(): void
    {
        $quote = fn (int $shop) => RaThemeStore::quote($shop, $this->t('bright-repair'))['total'];
        $this->assertSame(85000, $quote($this->shop));
        $this->actingAs($this->admin)->get('/admin/theme-catalogue')->assertOk()->assertDontSee('Keep it free is on');
        \App\Services\RaKeepFree::set(true, $this->admin->id);
        \App\Services\RaKeepFree::set(true, $this->admin->id);
        $this->assertSame(1, DB::table('ra_free_mode_periods')->count());
        $this->get('/admin/theme-catalogue')->assertSee('Keep it free is on');
        $this->travel(1)->minutes();
        $new = DB::table('ra_shops')->insertGetId(['name' => 'New', 'slug' => 'new-one', 'contact_email' => 'n@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(0, $quote($this->shop));
        RaThemeStore::setPrice('gold-trade', 5000, $this->admin->id, 'premium');
        $this->assertSame(5000, RaThemeStore::quote($this->shop, $this->t('gold-trade'))['total']);
        $this->travel(1)->minutes();
        \App\Services\RaKeepFree::set(false, $this->admin->id);
        $this->travel(1)->minutes();
        $late = DB::table('ra_shops')->insertGetId(['name' => 'Late', 'slug' => 'late-one', 'contact_email' => 'l@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame([0, 0, 0, 85000], array_map($quote, [$this->shop, $new, $this->other, $late]));   // $new and $other had not opened the store before
        $this->assertSame(1, DB::table('ra_website_licences')->where('ra_shop_id', $new)->count());
    }
}
