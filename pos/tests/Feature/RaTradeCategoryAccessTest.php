<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaTradeBuying;
use App\Services\RaTradeInvites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Brief 14 Dec (03:39): several traders per retail shop, Super Admin category exclusivity, overlap flags.
 * Synthetic suppliers modelled on the brief's examples (a parts/accessories supplier and a devices supplier).
 */
class RaTradeCategoryAccessTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $parts; protected User $partsOwner; protected RaShop $devices; protected User $devicesOwner; protected RaShop $third;
    protected RaShop $shop; protected User $buyer; protected User $admin;
    protected array $link = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true, 'ra_trade_invites.send_email' => false]);
        $this->parts = $this->makeShop('Sample Parts Supplier', 'trade');
        $this->partsOwner = $this->user('owner', $this->parts->id);
        $this->devices = $this->makeShop('Sample Device Supplier', 'trade');
        $this->devicesOwner = $this->user('owner', $this->devices->id);
        $this->third = $this->makeShop('Sample Third Supplier', 'both');
        $this->shop = $this->makeShop('Sample Retailer', 'retail');
        $this->buyer = $this->user('owner', $this->shop->id);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
        foreach ([$this->parts, $this->devices, $this->third] as $i => $t) {
            $this->link[$t->id] = DB::table('ra_trade_shop_links')->insertGetId(['trader_shop_id' => $t->id, 'ra_shop_id' => $this->shop->id, 'pos_enabled' => true,
                'kind' => $i === 0 ? 'invited' : 'supplier', 'offer_parts' => true, 'offer_accessories' => true, 'offer_devices' => true, 'created_at' => now(), 'updated_at' => now()]);
            $branch = RaBranch::create(['ra_shop_id' => $t->id, 'name' => 'Store', 'is_active' => true]);
            $this->product($t->id, $branch->id, 'P'.$i, 'Parts');
            $this->product($t->id, $branch->id, 'A'.$i, 'Accessories');
            $this->product($t->id, $branch->id, 'D'.$i, null, ['serialized' => true]);
        }
    }

    protected function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    protected function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function product(int $shop, int $branch, string $sku, ?string $category, array $extra = []): void
    {
        $id = DB::table('ra_products')->insertGetId($extra + ['ra_shop_id' => $shop, 'sku' => $sku, 'name' => 'Item '.$sku, 'category' => $category, 'price_pence' => 1000,
            'trade_price_pence' => 800, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function exclusive(RaShop $trader, array $lines)
    {
        return $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/links/'.$this->link[$trader->id].'/exclusive', ['lines' => $lines]);
    }

    /** SKUs the shop can order from a trader. */
    protected function skus(RaShop $trader): array
    {
        return RaTradeBuying::catalogue(RaTradeInvites::link($this->shop->id, $trader->id))->pluck('sku')->sort()->values()->all();
    }

    public function test_a_shop_can_have_several_suppliers_and_choose_whom_to_order_from(): void
    {
        $this->assertSame(3, RaTradeInvites::links($this->shop->id)->count());
        $this->assertSame($this->parts->id, (int) RaTradeInvites::link($this->shop->id)->trader_shop_id, 'the managing trader is the main link');
        $this->actingAs($this->buyer)->get('/pos/trade-buying?supplier='.$this->devices->id)->assertOk()->assertSee('Order from Sample Device Supplier')->assertSee('id="tb-suppliers"', false);
        $this->actingAs($this->buyer)->get('/pos/trade-buying?supplier=999')->assertNotFound();
        $item = DB::table('ra_products')->where('sku', 'D1')->value('id');
        $this->actingAs($this->buyer)->post('/pos/trade-buying/orders', ['supplier' => $this->devices->id, 'qty' => [$item => 1], 'request_key' => Str::random(32)])->assertSessionHasNoErrors();
        $this->assertSame($this->devices->id, (int) DB::table('ra_trade_orders')->value('trader_shop_id'));
        // A product of another supplier cannot be ordered through this one.
        $other = DB::table('ra_products')->where('sku', 'D0')->value('id');
        $this->actingAs($this->buyer)->post('/pos/trade-buying/orders', ['supplier' => $this->devices->id, 'qty' => [$other => 1], 'request_key' => Str::random(32)])->assertSessionHasErrors('qty');
        $this->actingAs($this->buyer)->get('/pos/trade-supplier')->assertOk()->assertSee('Sample Device Supplier')->assertSee('Sample Third Supplier');
    }

    public function test_parts_supplier_exclusive_for_parts_and_accessories_leaves_devices_open(): void
    {
        $this->exclusive($this->parts, ['part', 'accessory'])->assertSessionHasNoErrors();
        $this->assertSame(['A0', 'D0', 'P0'], $this->skus($this->parts));
        $this->assertSame(['D1'], $this->skus($this->devices), 'parts and accessories only from the exclusive supplier; devices stay open');
        $this->assertSame(['D2'], $this->skus($this->third));
        $this->actingAs($this->buyer)->get('/pos/trade-supplier')->assertOk()->assertSee('Only from this supplier: Parts, Accessories');
    }

    public function test_device_supplier_exclusive_for_devices_leaves_parts_open(): void
    {
        $this->exclusive($this->devices, ['device'])->assertSessionHasNoErrors();
        $this->assertSame(['A0', 'P0'], $this->skus($this->parts));
        $this->assertSame(['A1', 'D1', 'P1'], $this->skus($this->devices));
    }

    public function test_a_trader_cannot_be_made_exclusive_for_categories_it_does_not_supply(): void
    {
        DB::table('ra_trade_shop_links')->where('id', $this->link[$this->devices->id])->update(['offer_parts' => false, 'offer_accessories' => false]);
        $this->exclusive($this->devices, ['device', 'part'])->assertSessionHasErrors('lines');
        $this->assertNull(DB::table('ra_trade_shop_links')->where('id', $this->link[$this->devices->id])->value('exclusive_lines'));
        // If the trader later stops supplying an exclusive category, the claim lapses and hides nothing.
        $this->exclusive($this->parts, ['part'])->assertSessionHasNoErrors();
        DB::table('ra_trade_shop_links')->where('id', $this->link[$this->parts->id])->update(['offer_parts' => false]);
        $this->assertContains('P2', $this->skus($this->third));
        $this->actingAs($this->devicesOwner)->post('/admin/invited-shop-pricing/links/'.$this->link[$this->devices->id].'/exclusive', ['lines' => ['device']])->assertForbidden();
    }

    public function test_overlapping_claims_are_flagged_and_hide_nothing(): void
    {
        $this->exclusive($this->parts, ['part'])->assertSessionHasNoErrors();
        $this->exclusive($this->third, ['part'])->assertSessionHasNoErrors()->assertSessionHas('message', fn ($m) => str_contains($m, 'Overlap flagged'));
        $this->assertSame(['part'], array_keys(\App\Services\RaTradeCategoryAccess::conflicts($this->shop->id)));
        $this->assertContains('P1', $this->skus($this->devices), 'no priority invented: parts stay open to every supplier');
        $this->actingAs($this->admin)->get('/admin/invited-shop-pricing')->assertOk()->assertSee('Overlap: Parts claimed by 2 suppliers');
        $this->assertSame(4, DB::table('ra_audit_logs')->where('action', 'trade_link.exclusivity_changed')->count());
    }

    public function test_only_one_trader_can_manage_the_till(): void
    {
        $this->actingAs($this->admin)->post('/admin/invited-shop-pricing/traders/'.$this->devices->id, ['tier' => '0', 'invites_allowed' => '1', 'sponsored_transfers_allowed' => '1']);
        DB::table('ra_trade_shop_links')->where('id', $this->link[$this->devices->id])->delete();
        $this->actingAs($this->devicesOwner)->post('/pos/invited-shops', ['email' => $this->buyer->email])->assertSessionHasNoErrors();
        $token = Str::afterLast(session('invite_link'), '/');
        $this->actingAs($this->buyer)->post('/pos/supplier-invite/'.$token, ['sponsor' => '1', 'offer_pence' => 0])
            ->assertSessionHasErrors(['sponsor' => 'Another supplier already manages your till. You can still accept this trader as a supplier.']);
        $this->actingAs($this->buyer)->post('/pos/supplier-invite/'.$token)->assertSessionHasNoErrors();
        $this->assertSame('supplier', DB::table('ra_trade_shop_links')->where('trader_shop_id', $this->devices->id)->value('kind'));
        // Pausing by the managing trader still works; a supplier-only trader still cannot pause.
        $this->actingAs($this->partsOwner)->post('/pos/invited-shops/'.$this->shop->id.'/pos', ['pos_enabled' => 0])->assertSessionHasNoErrors();
        $this->actingAs($this->devicesOwner)->post('/pos/invited-shops/'.$this->shop->id.'/pos', ['pos_enabled' => 1])->assertSessionHasErrors('pos_enabled');
        $this->assertTrue(RaTradeInvites::posPaused($this->shop->id));
    }
}
