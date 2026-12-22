<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 22 Dec call: one searchable "Plugins" page instead of Settings and Manage features. Synthetic data only. */
class RaPluginsPageTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner; private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_starter_menus.enabled' => true, 'ra_platform_tools.features_catalogue' => true]);
        [$this->shop, $this->owner, $this->manager] = $this->make('a');
    }

    private function make(string $s, string $status = 'approved'): array
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => $status, 'menu_style' => 'starter_retail', 'created_at' => now(), 'updated_at' => now()]);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $u = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $out = [$shop, $u('owner'), $u('manager')];
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $out[2]->id, 'created_at' => now(), 'updated_at' => now()]);
        return $out;
    }

    public function test_one_page_holds_every_feature_app_and_settings_page_the_old_two_had(): void
    {
        $this->actingAs($this->owner);
        config(['ra_starter_menus.plugins_page' => false]);
        $old = \App\Services\RaStarterMenus::section($this->owner, 'settings');
        config(['ra_starter_menus.plugins_page' => true]);
        $html = $this->actingAs($this->owner)->get('/pos/manage-features')->assertOk()->getContent();
        foreach (array_keys(RaShopFeatures::DEFINITIONS) as $k) $this->assertStringContainsString('id="pl-'.$k.'"', $html);
        foreach (\App\Support\RaIntegrationsDirectory::groups($this->shop) as $items) foreach ($items as $i) $this->assertStringContainsString('<h3>'.e($i['name']).'</h3>', $html);
        $this->assertNotEmpty($old);
        foreach ($old as $l) if ($l['path'] !== '/pos/manage-features') $this->assertStringContainsString('href="'.e($l['href']).'" data-pl="page"', $html, $l['text'].' is still reachable');
        // One menu button; the old Settings address still works.
        preg_match_all('/class="ra-menu-row" data-key="([a-z-]+)"/', $html, $m);
        $this->assertContains('features', $m[1]);
        $this->assertNotContains('settings', $m[1]);
        $this->get('/pos/menu/settings')->assertRedirect(route('ra.features.shop', ['tab' => 'pages']));
    }

    public function test_switches_work_and_say_what_else_is_needed_and_stay_in_this_shop(): void
    {
        [$other] = $this->make('b');
        $this->actingAs($this->owner)->post(route('ra.features.preference', 'gift-cards'), ['enabled' => 1])->assertRedirect(route('ra.features.shop'));
        $this->assertTrue(RaShopFeatures::allows($this->shop, 'gift-cards'));
        $this->assertFalse(RaShopFeatures::allows($other, 'gift-cards'));
        $this->post(route('ra.features.preference', 'retail-checkout'), ['enabled' => 0]);
        $html = $this->get('/pos/manage-features')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~id="pl-gift-cards"[^>]*data-status="off".*?aria-checked="true".*?Paused until [^<]+ is on\.~s', $html);
    }

    public function test_other_staff_and_the_fallback_switch_keep_the_earlier_pages(): void
    {
        $this->actingAs($this->manager)->get('/pos/manage-features')->assertForbidden();
        $this->get('/pos/menu/settings')->assertOk()->assertSee('</span> Settings</a>', false)->assertDontSee('</span> Plugins</a>', false);
        config(['ra_starter_menus.plugins_page' => false]);
        $this->actingAs($this->owner)->get('/pos/menu/settings')->assertOk()->assertSee('</span> Manage features</a>', false)->assertSee('</span> Settings</a>', false);
        $this->get('/pos/manage-features')->assertOk()->assertSee('<h1>Manage Features</h1>', false);
    }
}
