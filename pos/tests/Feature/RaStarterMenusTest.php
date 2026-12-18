<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaStarterMenus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Starter menus for new shops (switch off by default). Synthetic shops only. */
class RaStarterMenusTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $name, string $mode, bool $switch): array
    {
        config(['ra_starter_menus.enabled' => $switch]);
        $shop = RaShop::create(['name' => $name, 'slug' => str($name)->slug()->toString(), 'contact_email' => 'o@example.test', 'status' => 'approved', 'business_mode' => $mode]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop->id, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $make = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role-{$shop->id}@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop->id]);
        return [$shop->id, $make('owner'), $make('cashier')];
    }

    private function sidebar(string $html): string
    {
        preg_match('~<nav id="ra-workspace-pages".*?</nav>~s', $html, $m);
        return $m[0] ?? '';
    }

    public function test_only_shops_created_while_the_switch_is_on_get_a_starter_menu(): void
    {
        [$old] = $this->shop('Old Phones', 'retail', false);
        $this->assertNull(DB::table('ra_shops')->where('id', $old)->value('menu_style'));
        [$retail] = $this->shop('New Phones', 'retail', true);
        [$trade] = $this->shop('Parts Trade', 'trade', true);
        [$both] = $this->shop('Both Ways', 'both', true);
        $this->assertSame(['starter_retail', 'starter_trade', 'starter_both'],
            DB::table('ra_shops')->whereIn('id', [$retail, $trade, $both])->orderBy('id')->pluck('menu_style')->all());
        // The existing shop keeps its menu even with the switch on.
        $this->assertNull(DB::table('ra_shops')->where('id', $old)->value('menu_style'));
    }

    public function test_retail_owner_sees_the_short_menu_and_finds_everything_else_in_settings(): void
    {
        [$shop, $owner] = $this->shop('New Phones', 'retail', true);
        $nav = $this->sidebar($this->actingAs($owner)->get('/pos')->assertOk()->getContent());
        foreach (['Overview', 'Checkout', 'Repairs', 'Stock', 'Website Management', 'Marketing', 'Settings'] as $label) $this->assertStringContainsString("</span> $label</a>", $nav);
        $this->assertStringNotContainsString('Trade Orders', $nav);
        $this->assertStringNotContainsString('Branches', $nav);
        $this->actingAs($owner)->get('/pos/menu/settings')->assertOk()->assertSee('Branches')->assertSee('Staff &amp; Access', false)->assertSee('Use the full sidebar');
        $this->actingAs($owner)->get('/pos/menu/stock')->assertOk()->assertSee('Products');
    }

    public function test_cashier_menu_keeps_the_same_access_rules(): void
    {
        [$shop, $owner, $cashier] = $this->shop('New Phones', 'retail', true);
        $nav = $this->sidebar($this->actingAs($cashier)->get('/pos')->assertOk()->getContent());
        $this->assertStringContainsString('</span> Checkout</a>', $nav);
        $this->assertStringNotContainsString('Website Management', $nav);
        $settings = $this->actingAs($cashier)->get('/pos/menu/settings')->assertOk();
        $settings->assertDontSee('Staff &amp; Access', false)->assertDontSee('Use the full sidebar');
        $this->actingAs($cashier)->post('/pos/menu/sidebar', ['starter' => 0])->assertForbidden();
    }

    public function test_trade_shop_gets_trade_orders_instead_of_checkout_and_repairs(): void
    {
        [$shop, $owner] = $this->shop('Parts Trade', 'trade', true);
        $items = array_column(RaStarterMenus::topItems($owner, false), 'label');
        $this->assertSame(['Overview', 'Trade Orders', 'Stock', 'Website Management', 'Marketing', 'Manage features', 'Settings'], $items);
    }

    public function test_mailbox_and_manage_features_have_their_own_sidebar_buttons(): void
    {
        // Owner, 18 Dec 2026: Manage features and Mailbox as sidebar buttons, not hidden under Settings.
        [$shop, $owner] = $this->shop('New Phones', 'retail', true);
        $this->assertNotContains('Mailbox', array_column(RaStarterMenus::topItems($owner, false), 'label'), 'Business Email off: no Mailbox button');
        config(['ra_business_email.enabled' => true]);
        $labels = array_column(RaStarterMenus::topItems($owner, false), 'label');
        $this->assertSame(['Mailbox', 'Manage features', 'Settings'], array_slice($labels, -3));
        $nav = $this->sidebar($this->actingAs($owner)->get('/pos')->assertOk()->getContent());
        $this->assertStringContainsString('</span> Mailbox</a>', $nav);
        $this->assertStringContainsString('</span> Manage features</a>', $nav);
        $settings = $this->actingAs($owner)->get('/pos/menu/settings')->assertOk()->getContent();
        $this->assertSame(1, substr_count($settings, '/pos/manage-features"'), 'in the sidebar only, not listed again on the Settings page');
        $this->actingAs($owner)->get('/pos/email')->assertOk()->assertSee('How to create and use your business email');
    }

    public function test_owner_can_switch_to_the_full_sidebar_and_back(): void
    {
        [$shop, $owner] = $this->shop('New Phones', 'retail', true);
        $this->actingAs($owner)->post('/pos/menu/sidebar', ['starter' => 0])->assertRedirect('/pos');
        $this->assertSame('full', DB::table('ra_shops')->where('id', $shop)->value('menu_style'));
        $nav = $this->sidebar($this->actingAs($owner)->get('/pos')->assertOk()->getContent());
        $this->assertStringContainsString('Branches', $nav);
        $this->assertStringContainsString('Starter sidebar', $nav);
        $this->actingAs($owner)->post('/pos/menu/sidebar', ['starter' => 1])->assertRedirect();
        $this->assertSame('starter_retail', DB::table('ra_shops')->where('id', $shop)->value('menu_style'));
    }

    public function test_switch_off_keeps_the_full_menu_for_everyone(): void
    {
        [$shop, $owner] = $this->shop('New Phones', 'retail', true);
        config(['ra_starter_menus.enabled' => false]);
        $nav = $this->sidebar($this->actingAs($owner)->get('/pos')->assertOk()->getContent());
        $this->assertStringContainsString('Branches', $nav);
        $this->actingAs($owner)->get('/pos/menu/settings')->assertNotFound();
    }
}
