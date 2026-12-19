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

    public function test_19_dec_call_catalogue_button_stock_tabs_folding_menu_and_repair_price_grid(): void
    {
        [$shop, $owner, $cashier] = $this->shop('New Phones', 'retail', true);
        $page = $this->actingAs($owner)->get('/pos/products')->assertOk()->getContent();
        // Later on the same call: no catalogue button in the sidebar; it sits at the top of the Stock page instead.
        $this->assertStringNotContainsString('Product catalogue', $this->sidebar($page));
        $this->assertStringNotContainsString(route('ra.catalog2.home'), $this->sidebar($page));
        // Back to Stock, and across to the section's other pages (e.g. Inventory) without the menu.
        $this->assertMatchesRegularExpression('~<nav class="ra-sec"[^>]*>.*← Stock</a>.*Inventory</a>~s', $page);
        $this->assertStringContainsString('id="raPinMenu"', $page);
        $this->assertStringContainsString("classList.add('ra-rail')", $page);
        $this->assertStringNotContainsString('class="ra-sec"', $this->actingAs($owner)->get('/pos')->getContent());
        $this->assertStringNotContainsString('Product catalogue', $this->sidebar($this->actingAs($cashier)->get('/pos')->getContent()));
        // Book a repair: Manage Repair Prices opens the repair price grid, with resizable narrow columns.
        config(['ra_pos_tools.repair_price_grid' => true]);
        $this->actingAs($owner)->get('/pos/repair-prices')->assertRedirect(route('ra.grid.repairs'));
        $view = view('ra.partials.manage_prices', ['context' => 'repair'])->render();
        $this->assertStringContainsString('href="'.route('ra.grid.repairs').'"', $view);
    }

    public function test_products_bulk_edit_shows_every_column_for_owners_and_managers_only(): void
    {
        [$shop, $owner, $cashier] = $this->shop('New Phones', 'retail', true);
        [$other] = $this->shop('Other Phones', 'retail', true);
        $branch = (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->value('id');
        $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => 'BULK-1', 'name' => 'Sample Screen', 'category' => 'Display', 'barcode' => '5000000000001',
            'price_pence' => 4599, 'cost_pence' => 2000, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_products')->insert(['ra_shop_id' => $other, 'sku' => 'OTHER-1', 'name' => 'Other Shop Item', 'price_pence' => 1, 'cost_pence' => 1, 'vat_bps' => 2000,
            'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $p, 'quantity' => 7, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($owner)->get('/pos/products')->assertSee(route('ra.products.bulk'), false);
        $this->actingAs($owner)->get('/pos/products/bulk')->assertOk()->assertSee('BULK-1')->assertSee('45.99')->assertSee('20.00')->assertSee('5000000000001')
            ->assertSee('Stock: High Street')->assertSee('ra.gridcols.', false)->assertDontSee('Other Shop Item')->assertSee('← Products', false);
        $this->actingAs($owner)->get('/pos/products/bulk?q=nothing-like-this')->assertOk()->assertSee('No products match.');
        $this->actingAs($cashier)->get('/pos/products/bulk')->assertForbidden();
    }

    public function test_19_dec_call_retail_shop_switched_to_trade_sees_invite_a_shop_and_undo_puts_it_back(): void
    {
        [$shop, $owner, $cashier] = $this->shop('Parts Supplier', 'retail', true);
        config(['ra_trade_invites.enabled' => true]);
        $this->assertNotContains('Trade Orders', array_column(RaStarterMenus::topItems($owner, false), 'label'));
        $this->assertStringContainsString('Preview only', implode("\n", \App\Console\Commands\RaShopTradeMode::change($shop, false)));
        $this->assertSame('retail', DB::table('ra_shops')->where('id', $shop)->value('business_mode'));

        $this->assertStringContainsString('APPLIED', implode("\n", \App\Console\Commands\RaShopTradeMode::change($shop, true)));
        $this->assertSame(['both', 'starter_both'], array_values((array) DB::table('ra_shops')->where('id', $shop)->first(['business_mode', 'menu_style'])));
        $this->assertContains('Trade Orders', array_column(RaStarterMenus::topItems($owner->fresh(), false), 'label'));
        $this->actingAs($owner->fresh())->get('/pos/menu/trade')->assertOk()->assertSee('data-trade-invite', false)->assertSee('Invite a shop');
        $this->actingAs($owner->fresh())->get('/pos/invited-shops')->assertOk()->assertSee('id="invite"', false);
        // Header button next to the desktop download and inside the welcome on the bell, with the credit invite buttons off.
        config(['ra_wallet.invites_enabled' => false, 'ra_notification_panel.enabled' => true]);
        $home = $this->actingAs($owner->fresh())->get('/pos')->assertOk();
        $home->assertSee('data-header-trade-invite', false);
        $home->assertSee('data-notify-action', false);
        $panel = \App\Services\RaNotificationPanel::panel($owner->fresh());
        $welcome = collect($panel['items'])->firstWhere('kind', 'welcome');
        $this->assertSame(route('ra.trade-invites.index').'#invite', $welcome['action']['url'] ?? null);
        $this->actingAs($cashier->fresh())->get('/pos')->assertDontSee('data-header-trade-invite', false);
        $this->actingAs($cashier->fresh())->get('/pos/invited-shops')->assertStatus(403);

        $this->assertStringContainsString('UNDONE', implode("\n", \App\Console\Commands\RaShopTradeMode::change($shop, false, true)));
        $this->assertSame(['retail', 'starter_retail'], array_values((array) DB::table('ra_shops')->where('id', $shop)->first(['business_mode', 'menu_style'])));
        $this->actingAs($owner->fresh())->get('/pos')->assertOk()->assertDontSee('data-header-trade-invite', false);
        $this->assertArrayNotHasKey('action', collect(\App\Services\RaNotificationPanel::panel($owner->fresh())['items'])->firstWhere('kind', 'welcome') ?? []);
    }
}
