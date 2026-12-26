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
        config(['ra_starter_menus.enabled' => true, 'ra_layouts.repair_shops' => 'all']);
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

    private function use(string $key): void
    {
        DB::table('ra_shop_layouts')->updateOrInsert(['ra_shop_id' => $this->shop], ['layout' => $key, 'menus' => '[]', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function repair(int $shop, string $status, string $customer): void
    {
        $t = ['created_at' => now(), 'updated_at' => now()];
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => $customer] + $t);
        DB::table('ra_repairs')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $shop)->value('id'), 'ra_customer_id' => $c,
            'device_brand' => 'Sample', 'device_model' => 'Phone', 'fault' => 'Screen', 'status' => $status, 'quote_pence' => 5000] + $t);
    }

    public function test_every_layout_uses_known_places_and_opens_the_daily_pages_with_every_payment_choice(): void
    {
        $allowed = ['nav' => ['side', 'top', 'bottom', 'home'], 'start' => ['overview', 'checkout', 'repairs'], 'products' => ['tiles', 'list', 'search'], 'categories' => ['none', 'top', 'left', 'right', 'bottom'],
            'search' => ['products', 'basket', 'bar'], 'keypad' => ['none', 'products', 'basket'], 'actions' => ['none', 'bottom', 'side', 'basket'], 'repairs' => ['table', 'cards', 'board'], 'repair_filters' => ['bar', 'tabs', 'left'],
            'summary' => ['left', 'right'], 'pay_step' => [false, true, 'save', 'bar']];
        $names = array_column(config('ra_layouts.list'), 'name');
        $this->assertSame($names, array_unique($names));
        foreach (array_keys(config('ra_layouts.list')) as $key) {
            $l = RaShopLayouts::def($key);
            foreach ($allowed as $place => $values) $this->assertContains($l[$place], $values, "$key $place");
            $this->use($key);
            foreach ([$this->owner, $this->cashier] as $u) {
                $html = $this->actingAs($u)->get('/pos/checkout')->assertOk()->getContent();
                foreach (['id="ra-cart-search"', 'id="ck-tiles"', 'id="ck-pay"', 'id="ra-complete-sale"', 'id="ra-tendered"', 'id="ra-save-draft"'] as $id) $this->assertSame(1, substr_count($html, $id), "$key $id");
                $this->get('/pos')->assertOk();
                $this->get('/pos/repairs')->assertOk();
            }
        }
    }

    public function test_people_land_on_the_layouts_first_page_and_a_start_page_shows_only_what_they_may_open(): void
    {
        $this->actingAs($this->owner)->get('/')->assertRedirect(route('ra.pos'));
        $this->use('tot-up');
        $this->assertStringEndsWith('/pos/checkout', RaShopLayouts::startPage($this->actingAs($this->cashier) ? $this->cashier : null));
        $this->use('kitbox');
        $this->assertNull(RaShopLayouts::startPage($this->cashier));
        $html = $this->actingAs($this->cashier)->get('/pos')->assertOk()->assertSee('class="ra-home"', false)->getContent();
        $this->assertStringNotContainsString('/pos/purchase-orders"><span', $html);
    }

    public function test_the_repair_board_shows_open_jobs_of_this_shop_only_and_a_technician_sees_only_their_own(): void
    {
        $this->repair($this->shop, 'pending', 'Open Person');
        $this->repair($this->shop, 'collected', 'Finished Person');
        $this->repair($this->other, 'pending', 'Other Shop Person');
        $this->use('job-order');
        $this->actingAs($this->owner)->get('/pos/repairs')->assertOk()->assertSee('class="rp-board"', false)->assertSee('Open Person')->assertDontSee('Finished Person')->assertDontSee('Other Shop Person');
        $this->get('/pos/repairs?view=table')->assertSee('Finished Person')->assertDontSee('Other Shop Person');
        $tech = User::query()->forceCreate(['name' => 'Tech', 'email' => 'tech@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'technician', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $this->shop)->value('id'), 'user_id' => $tech->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($tech)->get('/pos/repairs')->assertOk()->assertDontSee('Open Person');
        $this->use('fix-plaza');
        $this->actingAs($this->owner)->get('/pos/repairs?status=pending')->assertOk()->assertSee('class="rp-stages"', false)->assertSee('Open Person')->assertDontSee('Finished Person');
    }

    public function test_layout_changes_have_their_own_limit(): void
    {
        $this->assertContains('throttle:20,1,layouts', app('router')->getRoutes()->getByName('ra.layouts.choose')->gatherMiddleware());
    }
}
