<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "Edit menu" on the starter sidebar: owner reorders buttons and switches them off; Manage features brings them back. Synthetic data only. */
class RaMenuEditTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $name): array
    {
        config(['ra_starter_menus.enabled' => true, 'ra_starter_menus.edit_enabled' => true, 'ra_identity.mfa_enforce' => false]);
        $shop = RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved', 'business_mode' => 'both']);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop->id, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-{$shop->id}@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop->id]);
        return [$shop->id, $make('owner'), $make('manager')];
    }

    private function menuKeys(string $html): array
    {
        preg_match_all('/class="ra-menu-row" data-key="([a-z-]+)"/', $html, $m);
        return $m[1];
    }

    public function test_owner_reorders_and_switches_buttons_off_and_manage_features_brings_them_back(): void
    {
        [$shop, $owner, $manager] = $this->shop('Sample Menu Shop');
        $html = $this->actingAs($owner)->get(route('ra.pos'))->assertOk()->assertSee('Edit your menu')->assertSee('Close')->getContent();
        $keys = $this->menuKeys($html);
        $this->assertContains('marketing', $keys);
        $this->assertContains('repairs', $keys);

        // Reorder: Marketing first; unknown keys ignored.
        $this->actingAs($owner)->postJson(route('ra.menu.order'), ['keys' => array_merge(['marketing', 'nope'], array_diff($keys, ['marketing']))])->assertOk();
        $this->assertSame('marketing', $this->menuKeys($this->actingAs($owner)->get(route('ra.pos'))->getContent())[0]);

        // A plain button is hidden from the menu only; a feature button switches the feature off.
        $this->actingAs($owner)->postJson(route('ra.menu.off'), ['key' => 'marketing'])->assertOk();
        $this->actingAs($owner)->postJson(route('ra.menu.off'), ['key' => 'repairs'])->assertOk()->assertJsonFragment(['ok' => true]);
        $this->assertFalse(RaShopFeatures::allows($shop, 'retail-repairs'));
        $keys = $this->menuKeys($this->actingAs($owner)->get(route('ra.pos'))->getContent());
        $this->assertNotContains('marketing', $keys);
        $this->assertNotContains('repairs', $keys);
        // Fixed buttons can't be switched off.
        $this->actingAs($owner)->postJson(route('ra.menu.off'), ['key' => 'settings'])->assertStatus(422);
        $this->actingAs($owner)->postJson(route('ra.menu.off'), ['key' => 'features'])->assertStatus(422);

        // Manage features lists the hidden button and shows it again.
        $this->actingAs($owner)->get(route('ra.features.shop'))->assertOk()->assertSee('Menu buttons you switched off')->assertSee('Marketing');
        $this->actingAs($owner)->post(route('ra.menu.show'), ['key' => 'marketing'])->assertRedirect();
        $this->assertContains('marketing', $this->menuKeys($this->actingAs($owner)->get(route('ra.pos'))->getContent()));

        // Reset puts the standard order back.
        $this->actingAs($owner)->post(route('ra.menu.reset'))->assertRedirect();
        $this->assertSame('overview', $this->menuKeys($this->actingAs($owner)->get(route('ra.pos'))->getContent())[0]);

        // Staff see the owner's menu but can't edit it; other shops are untouched.
        $this->actingAs($manager)->get(route('ra.pos'))->assertOk()->assertDontSee('Edit your menu');
        $this->actingAs($manager)->postJson(route('ra.menu.off'), ['key' => 'stock'])->assertNotFound();
        [, $other] = $this->shop('Sample Other Shop');
        $this->assertSame(0, DB::table('ra_shop_menu_prefs')->where('ra_shop_id', $other->ra_shop_id)->count());

        // Switch off: no Edit button, routes refuse.
        config(['ra_starter_menus.edit_enabled' => false]);
        $this->actingAs($owner)->get(route('ra.pos'))->assertOk()->assertDontSee('Edit your menu');
        $this->actingAs($owner)->postJson(route('ra.menu.order'), ['keys' => ['overview']])->assertNotFound();
    }
}
