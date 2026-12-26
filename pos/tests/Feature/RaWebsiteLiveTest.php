<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Hosting\RaHostingDriver;
use App\Services\Hosting\RaNetProbe;
use App\Services\RaThemeStore;
use App\Services\RaWebsiteLive;
use App\Support\RaFrontendSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeCpanel;
use Tests\Support\FakeNetProbe;
use Tests\TestCase;

/** A shop chooses a theme, sees it on testweb. and puts it on its own main website itself. All data is synthetic. */
class RaWebsiteLiveTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $other; private User $owner; private User $rival; private User $manager; private string $tmp; private FakeCpanel $cp; private FakeNetProbe $net;
    private const ROOT = '/home/shopone/public_html';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/ra-live-'.bin2hex(random_bytes(4));
        foreach (['bright-repair' => 'Bright Repair', 'calm-retail' => 'Calm Retail'] as $slug => $name) {
            @mkdir("{$this->tmp}/$slug/1.0.0", 0777, true);
            file_put_contents("{$this->tmp}/$slug/1.0.0/manifest.json", json_encode(['slug' => $slug, 'version' => '1.0.0', 'name' => $name, 'category' => 'retail',
                'contract' => 'ra-storefront-v1', 'template' => 'index.html', 'status' => 'ready', 'description' => 'Sample', 'source' => 'Test']));
            file_put_contents("{$this->tmp}/$slug/1.0.0/index.html", '<!doctype html><html><head><title>__RA_TITLE_HTML__</title></head><body><h1>__RA_HEADING_HTML__</h1><p>THEME-'.$slug.'</p><script nonce="__RA_NONCE__">const RA=__RA_COPY_JSON__;</script></body></html>');
        }
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_storefront_themes.store_enabled' => true, 'ra_storefront_themes.gateway' => 'off',
            'ra_storefront_themes.path' => $this->tmp, 'ra_storefront_themes.sites_domain' => null, 'ra_storefront_themes.self_golive_enabled' => true]);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $mk = fn ($role, $email, $shop) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        foreach (['shop' => 'one', 'other' => 'two'] as $k => $n) {
            $this->$k = DB::table('ra_shops')->insertGetId(['name' => "Shop $n", 'slug' => "shop-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'] + $now);
            $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->$k, 'name' => 'Main', 'is_active' => 1] + $now);
            foreach (['pos' => 0, 'testweb' => 1] as $h => $web) $this->site("$h.shop-$n.example", $this->$k, $web, $branch);
        }
        $this->owner = $mk('owner', 'o@one.test', $this->shop);
        $this->manager = $mk('manager', 'm@one.test', $this->shop);
        $this->rival = $mk('owner', 'o@two.test', $this->other);
        RaThemeStore::grant($this->shop, $this->owner->id, 'Test');
        RaThemeStore::grant($this->other, $this->rival->id, 'Test');
        $this->cp = new FakeCpanel();
        $this->cp->account('shopone', '', ['shop-one.example' => 'main']);
        $this->cp->subs['shopone'] = ['testweb.shop-one.example' => '/home/shopone/testweb.shop-one.example'];
        $this->cp->files[self::ROOT] = ['index.html' => 'OLD HOME', 'index.php' => 'OLD PHP', '.htaccess' => "old rules\n# php -- BEGIN cPanel-generated handler, do not edit\nAddHandler x\n# php -- END cPanel-generated handler, do not edit\n"];
        $this->app->instance(RaHostingDriver::class, $this->cp);
        $this->app->instance(RaNetProbe::class, $this->net = new FakeNetProbe());
        $this->net->https['https://shop-one.example/shop-catalogue.php'] = ['ok' => true, 'status' => 200, 'error' => null, 'body' => '{"items":[]}'];
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function site(string $host, int $shop, int $web, int $branch): void
    {
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => RaFrontendSites::slug($host), 'ra_shop_id' => $shop, 'default_branch_id' => $branch, 'secret' => Crypt::encryptString('synthetic-secret'),
            'status' => 'active', 'storefront_enabled' => $web, 'preview_only' => $web, 'created_at' => now(), 'updated_at' => now()]);
        RaFrontendSites::forgetInstalled();
    }

    private function take(string $slug, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->owner)->post("/pos/website/themes/$slug/1.0.0/use", ['confirm' => '1', 'total' => 0]);
    }

    private function live(?User $u = null)
    {
        return $this->actingAs($u ?? $this->owner)->post('/pos/website/themes/go-live', ['confirm' => '1']);
    }

    public function test_a_theme_shows_on_the_connected_preview_address_even_when_it_was_saved_under_another_name(): void
    {
        config(['ra_storefront_themes.self_golive_enabled' => false]);
        $this->take('bright-repair')->assertRedirect();
        $this->assertStringNotContainsString('.', DB::table('ra_theme_sites')->value('subdomain'));
        $this->assertStringContainsString('THEME-bright-repair', RaThemeStore::templateForHost($this->shop, 'testweb.shop-one.example'));
        foreach (['shop-one.example', 'pos.shop-one.example', 'testweb.shop-two.example'] as $h) $this->assertNull(RaThemeStore::templateForHost($this->shop, $h));
        $this->assertNull(RaThemeStore::templateForHost($this->other, 'testweb.shop-one.example'));
    }

    public function test_choose_preview_go_live_change_theme_and_go_back(): void
    {
        $this->net->https['https://testweb.shop-one.example/'] = ['ok' => true, 'status' => 200, 'error' => null, 'body' => RaWebsiteLive::mark('bright-repair')];
        $this->take('bright-repair')->assertRedirect(route('ra.website.themes.golive'));
        $this->get('/pos/website/themes/go-live')->assertOk()->assertSee('https://testweb.shop-one.example/', false)->assertSee('still shows your old website');
        $this->get('/pos/website/themes/go-live?check=1')->assertSee('Everything is ready');
        $this->assertSame([], $this->cp->writes);
        $this->post('/pos/website/themes/go-live')->assertSessionHasErrors('confirm');
        $this->live()->assertSessionHasNoErrors()->assertSessionHas('message');
        $root = $this->cp->files[self::ROOT];
        $this->assertSame('OLD HOME', $root['index.html']);   // everything else of the old website is left where it is
        $this->assertStringContainsString("'host' => 'shop-one.example'", $root['ra-config.php']);
        $this->assertStringContainsString('AddHandler x', $root['.htaccess']);
        $this->assertStringContainsString('!^(www\.)?shop-one\.example(:\d+)?$', $root['.htaccess']);
        $rec = DB::table('ra_website_lives')->sole();
        $this->assertSame('OLD PHP', $this->cp->files['/home/shopone/'.$rec->backup_path]['index.php']);
        $row = DB::table('ra_frontend_sites')->where('host', 'shop-one.example')->sole();
        $this->assertSame(['active', 0, 1, $this->shop], [$row->status, (int) $row->preview_only, (int) $row->storefront_enabled, (int) $row->ra_shop_id]);
        $this->assertStringContainsString('THEME-bright-repair', RaWebsiteLive::liveTemplate($this->shop));

        // Changing theme: the preview changes at once, the main website only after one more click.
        $writes = count($this->cp->writes);
        $this->take('calm-retail');
        $this->assertStringContainsString('THEME-calm-retail', RaThemeStore::templateForHost($this->shop, 'testweb.shop-one.example'));
        $this->assertStringContainsString('THEME-bright-repair', RaWebsiteLive::liveTemplate($this->shop));
        $this->get('/pos/website/themes/go-live')->assertSee('Put Calm Retail on my website');
        $this->live()->assertSessionHasNoErrors();
        $this->assertStringContainsString('THEME-calm-retail', RaWebsiteLive::liveTemplate($this->shop));
        $this->assertCount($writes, $this->cp->writes);
        $this->get('/pos/website/themes/go-live')->assertSee('Back to Bright Repair')->assertSee('Update my website');
        $this->post('/pos/website/themes/go-live/rollback')->assertSessionHasNoErrors();
        $this->assertStringContainsString('THEME-bright-repair', RaWebsiteLive::liveTemplate($this->shop));

        // The old website can be put back at any time.
        $this->post('/pos/website/themes/go-live/rollback', ['what' => 'old_website'])->assertSessionHasNoErrors();
        $root = $this->cp->files[self::ROOT];
        $this->assertSame(['OLD PHP', 'OLD HOME'], [$root['index.php'], $root['index.html']]);
        $this->assertStringStartsWith('old rules', $root['.htaccess']);
        $this->assertArrayNotHasKey('ra-config.php', $root);
        $this->assertSame('disabled', DB::table('ra_frontend_sites')->where('host', 'shop-one.example')->value('status'));
        $this->assertNull(RaWebsiteLive::liveTemplate($this->shop));
        $this->live()->assertSessionHasNoErrors();   // and go live again
        $this->assertSame('active', DB::table('ra_frontend_sites')->where('host', 'shop-one.example')->value('status'));
    }

    public function test_a_failed_check_puts_the_old_website_back(): void
    {
        $this->take('bright-repair');
        $this->net->https['https://shop-one.example/shop-catalogue.php']['status'] = 500;
        $this->live()->assertSessionHasErrors('golive');
        $this->assertSame('OLD PHP', $this->cp->files[self::ROOT]['index.php']);
        $this->assertStringStartsWith('old rules', $this->cp->files[self::ROOT]['.htaccess']);
        $this->assertSame('rolled_back', DB::table('ra_website_lives')->value('status'));
        $this->assertSame('disabled', DB::table('ra_frontend_sites')->where('host', 'shop-one.example')->value('status'));
        $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
    }

    public function test_nothing_changes_when_the_domain_is_not_ready_or_not_the_shops(): void
    {
        $this->take('bright-repair');
        $try = function (string $see) {
            $this->live()->assertSessionHasErrors('golive');
            $this->assertStringContainsString($see, session('errors')->first('golive'));
            $this->assertSame([[], 0], [$this->cp->writes, DB::table('ra_website_lives')->count()]);
            $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
        };
        $this->net->a['shop-one.example'] = ['198.51.100.9'];
        $try('points somewhere else');
        $this->net->a = [];
        $this->net->https['https://shop-one.example/'] = ['ok' => false, 'status' => 0, 'error' => 'x', 'body' => ''];
        $try('certificate');
        unset($this->net->https['https://shop-one.example/']);
        $subs = $this->cp->subs;
        $this->cp->subs = [];
        $try('could not match');
        $this->cp->subs = $subs;
        config(['ra_hosting_setup.own_cpanel_users' => ['shopone']]);
        $try('could not match');
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->other, 'domain' => 'shop-one.example', 'created_at' => now(), 'updated_at' => now()]);
        $try('another shop');
        DB::table('ra_frontend_sites')->where('host', 'testweb.shop-one.example')->delete();
        $try('testweb address');
        $this->get('/pos/website/themes/go-live')->assertSee('not ready to connect yet');
    }

    public function test_owner_only_needs_a_theme_of_its_own_and_the_switch(): void
    {
        $this->live()->assertSessionHasErrors('golive');
        $this->take('bright-repair');
        $this->live($this->manager)->assertForbidden();
        // Choosing (not taking) a design is no way to publish it.
        DB::table('ra_theme_sites')->where('ra_shop_id', $this->shop)->update(['theme_slug' => 'calm-retail']);
        $this->live()->assertSessionHasErrors('golive');
        $this->actingAs($this->owner)->post('/pos/website/themes/publish')->assertRedirect(route('ra.website.themes.golive'));
        $this->assertNull(DB::table('ra_shop_themes')->where('ra_shop_id', $this->shop)->value('published_theme'));
        config(['ra_storefront_themes.self_golive_enabled' => false]);
        $this->live()->assertNotFound();
        $this->assertSame([], $this->cp->writes);
    }

    public function test_a_website_that_uses_www_keeps_www(): void
    {
        $this->take('bright-repair');
        $this->net->https['https://shop-one.example/'] = ['ok' => true, 'status' => 301, 'error' => null, 'body' => ''];
        $this->net->https['https://www.shop-one.example/shop-catalogue.php'] = ['ok' => true, 'status' => 200, 'error' => null, 'body' => '{"items":[]}'];
        $this->live()->assertSessionHasNoErrors();
        $this->assertSame('www.shop-one.example', RaWebsiteLive::mainHost($this->shop));
        $this->assertStringContainsString('https://www.shop-one.example%{REQUEST_URI}', $this->cp->files[self::ROOT]['.htaccess']);
    }

    private function choose(string $slug, ?User $u = null)
    {
        return $this->actingAs($u ?? $this->owner)->post('/pos/website/themes/choose', ['theme' => $slug, 'version' => '1.0.0']);
    }

    public function test_a_chosen_theme_shows_on_the_preview_at_once_and_goes_live_from_there(): void
    {
        config(['ra_website_setup.theme_first' => true]);
        $host = 'testweb.shop-one.example';
        $this->assertNull(RaThemeStore::templateForHost($this->shop, $host));
        $this->choose('bright-repair')->assertRedirect(route('ra.website.themes.golive'));
        $html = RaThemeStore::templateForHost($this->shop, $host);
        $this->assertStringContainsString('THEME-bright-repair', $html);
        $this->assertStringContainsString('<head><meta name="ra-theme" content="bright-repair">', $html);
        foreach (['shop-one.example', 'pos.shop-one.example'] as $h) $this->assertNull(RaThemeStore::templateForHost($this->shop, $h));
        // Looking reserves nothing, and another choice shows at once too.
        $this->choose('calm-retail');
        $this->assertStringContainsString('THEME-calm-retail', RaThemeStore::templateForHost($this->shop, $host));
        $this->assertSame(0, DB::table('ra_theme_claims')->count());
        $this->get('/pos/website-management')->assertSee('Check and go live')->assertSee('There is nothing to pay');
        // Go live installs it and puts it on the main website in one step.
        $this->live()->assertSessionHasNoErrors();
        $this->assertStringContainsString('THEME-calm-retail', RaWebsiteLive::liveTemplate($this->shop));
        $this->assertSame('calm-retail', RaThemeStore::active($this->shop));
        // A theme another shop now has no longer shows on a preview.
        $this->choose('bright-repair', $this->rival);
        $this->assertStringContainsString('THEME-bright-repair', RaThemeStore::templateForHost($this->other, 'testweb.shop-two.example'));
        $this->take('bright-repair');
        $this->assertNull(RaThemeStore::templateForHost($this->other, 'testweb.shop-two.example'));
        $this->live($this->rival)->assertSessionHasErrors('golive');
    }

    public function test_a_theme_that_still_costs_money_cannot_go_live_unpaid(): void
    {
        config(['ra_website_setup.theme_first' => true]);
        \App\Services\RaKeepFree::set(false, $this->owner->id);
        DB::table('ra_website_licences')->delete();
        DB::table('ra_free_mode_periods')->delete();
        $this->choose('bright-repair');
        $this->live()->assertSessionHasErrors('golive');
        $this->assertStringContainsString('pay for', session('errors')->first('golive'));
        $this->assertSame([[], 0, 0], [$this->cp->writes, DB::table('ra_theme_claims')->count(), DB::table('ra_website_licences')->count()]);
    }

    public function test_an_old_site_on_the_preview_address_is_replaced_with_a_copy_kept(): void
    {
        config(['ra_website_setup.theme_first' => true]);
        $host = 'testweb.shop-one.example'; $root = '/home/shopone/'.$host;
        $old = ['index.html' => 'OLD TEST PAGE', '.htaccess' => "old\n# php -- BEGIN cPanel-generated handler, do not edit\nAddHandler x\n# php -- END cPanel-generated handler, do not edit\n"];
        $this->cp->files[$root] = $old;
        DB::table('ra_frontend_sites')->where('host', $host)->update(['preview_only' => false]);
        $this->post('/pos/website/themes/go-live/preview')->assertRedirect();   // signed out
        $this->choose('bright-repair');
        $this->get('/pos/website/themes/go-live')->assertOk()->assertSee('does not show Bright Repair yet')->assertSee('Show my theme on my preview address');
        // The page outside still shows something else: everything goes back and the connection stays on.
        $this->net->https["https://$host/shop-catalogue.php"] = ['ok' => true, 'status' => 200, 'error' => null, 'body' => '{"items":[]}'];
        $this->post('/pos/website/themes/go-live/preview')->assertSessionHasErrors('golive');
        $this->assertSame($old, array_intersect_key($this->cp->files[$root], $old));
        $this->assertArrayNotHasKey('ra-config.php', $this->cp->files[$root]);
        $this->assertSame('active', DB::table('ra_frontend_sites')->where('host', $host)->value('status'));
        // Now it answers with the theme.
        $this->net->https["https://$host/"] = ['ok' => true, 'status' => 200, 'error' => null, 'body' => '<head>'.RaWebsiteLive::mark('bright-repair').'</head>'];
        $this->post('/pos/website/themes/go-live/preview')->assertSessionHasNoErrors()->assertSessionHas('message');
        $now = $this->cp->files[$root];
        $this->assertSame('OLD TEST PAGE', $now['index.html']);
        $this->assertStringContainsString("'host' => '$host'", $now['ra-config.php']);
        $this->assertStringContainsString('AddHandler x', $now['.htaccess']);
        $this->assertStringNotContainsString('One address for visitors', $now['.htaccess']);
        $this->assertSame(0, (int) DB::table('ra_frontend_sites')->where('host', $host)->value('preview_only'), 'bookings stay open');
        $this->assertNull(RaWebsiteLive::record($this->shop));   // the main website's own history is separate
        $this->assertSame('OLD HOME', $this->cp->files[self::ROOT]['index.html']);
        $this->assertArrayNotHasKey('ra-config.php', $this->cp->files[self::ROOT]);
        $this->get('/pos/website/themes/go-live')->assertSee('Open my preview')->assertDontSee('does not show');
        $this->assertTrue(RaWebsiteLive::restorePreview($this->shop));
        $this->assertSame($old, array_intersect_key($this->cp->files[$root], $old));
    }

    public function test_the_preview_button_never_touches_another_shop_or_the_main_folder(): void
    {
        $this->choose('bright-repair');
        $this->actingAs($this->manager)->post('/pos/website/themes/go-live/preview')->assertForbidden();
        $try = function (?string $host, string $see) {
            try { RaWebsiteLive::connectPreview($this->shop, null, $host); $this->fail('should stop'); } catch (\Illuminate\Validation\ValidationException $e) { $this->assertStringContainsString($see, $e->getMessage()); }
            $this->assertSame([], $this->cp->writes);
        };
        $try('testweb.shop-two.example', 'another shop');
        $try('shop-one.example', 'no preview address');
        $this->cp->subs['shopone']['testweb.shop-one.example'] = self::ROOT;
        $try(null, 'could not find the folder');
    }
}
