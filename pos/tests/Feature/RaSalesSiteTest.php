<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaSalesSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The public sales pages follow free mode and the Super Admin website price. */
final class RaSalesSiteTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/ra-sales-'.uniqid();
        mkdir($this->dir);
        foreach (RaSalesSite::FILES as $f) copy(base_path('../website/posweb/dist/'.$f), "$this->dir/$f");
        config(['ra_trial.sales_site_dir' => $this->dir, 'ra_trial.sales_site_price' => true, 'ra_trial.enabled' => true,
            'ra_storefront_themes.enabled' => true, 'ra_storefront_themes.shop_enabled' => true, 'ra_storefront_themes.store_enabled' => true]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_pages_follow_free_mode_and_go_back_exactly(): void
    {
        $page = fn ($f = 'pricing.html') => file_get_contents("$this->dir/$f");
        $before = array_map($page, RaSalesSite::FILES);
        $admin = User::query()->forceCreate(['name' => 'A', 'email' => 'a@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        $this->actingAs($admin)->post(route('ra.admin.keep-free.save'), ['keep_free' => '1'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Free <small>if you join now, normally £850</small>', $page());
        $this->assertSame(0, substr_count($page(), '£850 one-off'));
        $this->assertSame(2, substr_count($page(), 'Optional shop website free if you join now.'));   // what search engines show
        $this->assertStringContainsString('Shop website: free if you join now', $page('websites.html'));
        $this->assertStringContainsString('£20 <small>', $page());   // the POS price is not touched
        $this->get('/pricing')->assertOk()->assertSee('if you join now, normally £850');
        $this->assertSame(['pricing.html' => 'same', 'websites.html' => 'same'], RaSalesSite::sync());
        $this->post(route('ra.admin.keep-free.save'), ['keep_free' => '0', 'confirm' => 'START CHARGING'])->assertSessionHasNoErrors();
        $this->assertSame($before, array_map($page, RaSalesSite::FILES));
        $this->get('/pricing')->assertDontSee('normally');
        DB::table('ra_commercial_settings')->updateOrInsert(['key' => 'website_price_pence'], ['value' => '79950']);
        RaSalesSite::sync();
        $this->assertStringContainsString('£799.50 <small>one-off', $page());
        $this->assertStringContainsString('Shop website: £799.50 one-off', $page('websites.html'));
    }

    public function test_the_close_or_reopen_link_shows_only_once_shutdown_is_on_for_every_shop(): void
    {
        copy(base_path('../website/home-design-20261218/live/index.html'), "$this->dir/index.html");
        $page = fn ($f) => file_get_contents("$this->dir/$f");
        $before = [$page('index.html'), $page('pricing.html')];
        config(['ra_portals.staff_host' => 'staff.example.test', 'ra_privacy_lock.shutdown_shops' => '24']);
        RaSalesSite::sync();
        $this->assertSame($before, [$page('index.html'), $page('pricing.html')]);
        config(['ra_privacy_lock.shutdown_shops' => 'all']);
        foreach ([1, 2] as $again) RaSalesSite::sync();
        foreach (['index.html', 'pricing.html'] as $f) {
            $this->assertSame(1, substr_count($page($f), 'href="https://staff.example.test/close-or-reopen">Close or reopen my POS</a>'), $f);
            $this->assertGreaterThan(strrpos($page($f), '<footer'), strpos($page($f), 'close-or-reopen'));
        }
        config(['ra_privacy_lock.shutdown_shops' => '24']);
        RaSalesSite::sync();
        $this->assertSame($before, [$page('index.html'), $page('pricing.html')]);
    }

    public function test_switched_off_or_a_redesigned_page_is_left_alone(): void
    {
        config(['ra_trial.sales_site_price' => false]);
        $this->assertSame([], RaSalesSite::sync());
        config(['ra_trial.sales_site_price' => true]);
        file_put_contents($this->dir.'/pricing.html', '<p>A new page</p>');
        $this->assertSame('not recognised', RaSalesSite::sync()['pricing.html']);
        $this->assertSame('<p>A new page</p>', file_get_contents($this->dir.'/pricing.html'));
    }
}
