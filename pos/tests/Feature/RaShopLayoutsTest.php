<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaMenuPrefs;
use App\Services\RaShopLayouts;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 22 Dec call: a default layout and others to switch to, built on the plugin switches. Synthetic data only. */
class RaShopLayoutsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner; private User $cashier; private int $other;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_starter_menus.enabled' => true]);
        [$this->shop, $this->owner, $this->cashier] = $this->make('a');
        [$this->other] = $this->make('b');
    }

    private function make(string $s): array
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'menu_style' => 'starter_retail', 'created_at' => now(), 'updated_at' => now()]);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $u = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        $out = [$shop, $u('owner'), $u('cashier')];
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $out[2]->id, 'created_at' => now(), 'updated_at' => now()]);
        return $out;
    }

    private function menu(User $u): array
    {
        preg_match_all('/class="ra-menu-row" data-key="([a-z-]+)"/', $this->actingAs($u)->get('/pos/checkout')->assertOk()->getContent(), $m);
        return $m[1];
    }

    public function test_every_layout_only_names_real_features_and_pages(): void
    {
        $paths = array_column(\App\Services\RaStarterMenus::links(tap($this->owner, fn ($u) => $this->actingAs($u))), 'path');
        foreach (config('ra_layouts.pages') as $k => [, , $path]) $this->assertContains($path, $paths, $k);
        foreach (config('ra_layouts.list') as $k => $l) {
            $this->assertSame([], array_diff($l['features'], array_keys(RaShopFeatures::DEFINITIONS)), $k);
            foreach ($l['features'] as $f) $this->assertSame([], array_diff(RaShopFeatures::DEPENDS[$f] ?? [], $l['features']), "$k: $f has what it needs");
        }
    }

    public function test_a_layout_sets_the_menu_and_ticked_features_for_this_shop_only_and_going_back_restores_the_menu(): void
    {
        $standard = $this->menu($this->owner);
        RaMenuPrefs::put($this->shop, $this->owner->id, ['menu_order' => ['repairs', 'overview'], 'hidden' => ['marketing']]);
        $mine = $this->menu($this->owner);
        $this->assertSame('repairs', $mine[0]);
        $this->get('/pos/layouts')->assertOk()->assertSee('Till Express')->assertSee('Repair Station')->assertSee('Chequer')->assertSee('In use')->assertSee('value="gift-cards"', false);
        $this->post('/pos/layouts', ['layout' => 'till', 'features' => ['gift-cards', 'staff-commissions']])->assertRedirect('/pos/layouts');
        $this->assertTrue(RaShopFeatures::allows($this->shop, 'gift-cards'));
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'loyalty-points'), 'unticked stays off');
        $this->assertFalse(RaShopFeatures::allows($this->shop, 'staff-commissions'), 'not part of this layout');
        $till = $this->menu($this->owner);
        $this->assertSame(['checkout', 'overview', 'page-returns', 'page-customers', 'stock', 'page-reports', 'repairs'], array_slice($till, 0, 7));
        $this->assertContains('features', $till);
        $this->assertSame([], array_diff($standard, $till), 'no standard button is lost');
        // Another shop is untouched.
        $this->assertSame('standard', RaShopLayouts::key($this->other));
        $this->assertFalse(RaShopFeatures::allows($this->other, 'gift-cards'));
        // Back: own order and hidden button return; features stay on.
        $this->actingAs($this->owner)->post('/pos/layouts', ['layout' => 'standard']);
        $this->assertSame($mine, $this->menu($this->owner));
        $this->assertTrue(RaShopFeatures::allows($this->shop, 'gift-cards'));
    }

    public function test_staff_only_see_buttons_they_may_open_and_cannot_change_the_layout(): void
    {
        $this->actingAs($this->owner)->post('/pos/layouts', ['layout' => 'workshop']);
        $this->assertNotContains('page-purchase', $this->menu($this->cashier));
        foreach ($this->menu($this->cashier) as $k) if ($p = config("ra_layouts.pages.$k")) $this->get($p[2])->assertOk();
        $this->get('/pos/layouts')->assertNotFound();
        $this->post('/pos/layouts', ['layout' => 'till'])->assertNotFound();
        $this->assertSame('workshop', RaShopLayouts::key($this->shop));
        // A switched-off feature takes its button away.
        $this->actingAs($this->owner)->post(route('ra.features.preference', 'retail-customers'), ['enabled' => 0]);
        $this->assertNotContains('page-customers', $this->menu($this->owner));
    }

    public function test_bad_layouts_are_refused_and_the_switch_returns_everyone_to_the_standard_menu(): void
    {
        $this->actingAs($this->owner)->post('/pos/layouts', ['layout' => 'nope'])->assertSessionHasErrors('layout');
        $this->post('/pos/layouts', ['layout' => 'counter']);
        $this->assertContains('page-invoices', $this->menu($this->owner));
        config(['ra_layouts.themes' => false]);
        $this->assertNotContains('page-invoices', $this->menu($this->owner));
        $this->get('/pos/layouts')->assertNotFound();
    }
}
