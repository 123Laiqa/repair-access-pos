<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Trade POS batch 2 (staging approval 14 Dec): invited shops order only from their inviting trader. Synthetic data only. */
class RaTradeBuyingTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $trader; protected User $traderOwner; protected RaShop $rival; protected User $rivalOwner;
    protected RaShop $shop; protected User $buyer; protected User $buyerCashier; protected RaShop $rivalShop; protected User $rivalBuyer;
    protected array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_invites.enabled' => true, 'ra_trade_invites.buying' => true]);
        $this->trader = $this->makeShop('Sample Parts Trader', 'trade');
        $this->traderOwner = $this->user('owner', $this->trader->id);
        $this->rival = $this->makeShop('Other Trader', 'both');
        $this->rivalOwner = $this->user('owner', $this->rival->id);
        $this->shop = $this->makeShop('Sample Corner Repairs', 'retail');
        $this->buyer = $this->user('manager', $this->shop->id);
        $this->buyerCashier = $this->user('cashier', $this->shop->id);
        $this->rivalShop = $this->makeShop('Rival Invited Shop', 'retail');
        $this->rivalBuyer = $this->user('owner', $this->rivalShop->id);
        DB::table('ra_trade_shop_links')->insert([
            ['trader_shop_id' => $this->trader->id, 'ra_shop_id' => $this->shop->id, 'pos_enabled' => true, 'created_at' => now(), 'updated_at' => now()],
            ['trader_shop_id' => $this->rival->id, 'ra_shop_id' => $this->rivalShop->id, 'pos_enabled' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $branch = RaBranch::create(['ra_shop_id' => $this->trader->id, 'name' => 'Warehouse', 'is_active' => true]);
        $this->p['screen'] = $this->product($this->trader->id, 'SCR-1', 'Sample Screen', 'Parts', 5000, 3000, $branch->id, 4);
        $this->p['case'] = $this->product($this->trader->id, 'CASE-1', 'Sample Case', 'Accessories', 1500, null, $branch->id, 0);
        $this->p['phone'] = $this->product($this->trader->id, 'PH-1', 'Sample Phone', null, 30000, 25000, $branch->id, 1, ['serialized' => true]);
        $this->p['old'] = $this->product($this->trader->id, 'OLD-1', 'Retired Screen', 'Parts', 4000, 2000, $branch->id, 9, ['is_active' => false]);
        $this->p['rival'] = $this->product($this->rival->id, 'RIV-1', 'Rival Screen', 'Parts', 4500, 2500, null, 0);
    }

    protected function makeShop(string $name, string $mode): RaShop
    {
        return RaShop::create(['name' => $name, 'slug' => Str::slug($name), 'contact_email' => Str::slug($name).'@example.test', 'status' => 'approved', 'business_mode' => $mode]);
    }

    protected function user(string $role, int $shop): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function product(int $shop, string $sku, string $name, ?string $category, int $price, ?int $trade, ?int $branch, int $qty, array $extra = []): int
    {
        $id = DB::table('ra_products')->insertGetId($extra + ['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'category' => $category, 'price_pence' => $price,
            'trade_price_pence' => $trade, 'cost_pence' => 0, 'vat_bps' => 2000, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        if ($branch) DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    protected function offer(array $lines, ?int $list = null, ?User $as = null, ?int $shop = null)
    {
        return $this->actingAs($as ?? $this->traderOwner)->post('/pos/invited-shops/'.($shop ?? $this->shop->id).'/offer', ['lines' => $lines, 'price_list_id' => $list]);
    }

    protected function order(array $qty, ?string $key = null, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->buyer)->post('/pos/trade-buying/orders', ['qty' => $qty, 'request_key' => $key ?? Str::random(32), 'buyer_note' => 'Sample note']);
    }

    public function test_switched_off_by_default_and_only_invited_shop_managers_can_buy(): void
    {
        config(['ra_trade_invites.buying' => false]);
        $this->actingAs($this->buyer)->get('/pos/trade-buying')->assertNotFound();
        $this->offer(['part'])->assertNotFound();
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops')->assertOk()->assertDontSee('What each shop can order from you');

        config(['ra_trade_invites.buying' => true]);
        $this->actingAs($this->buyerCashier)->get('/pos/trade-buying')->assertForbidden();
        $this->actingAs($this->traderOwner)->get('/pos/trade-buying')->assertForbidden(); // not an invited shop
        $this->actingAs($this->buyer)->get('/pos/trade-buying')->assertOk()->assertSee('Order from Sample Parts Trader')->assertSee('has not opened trade ordering')
            ->assertSee('Trade Buying');
        $this->order([$this->p['screen'] => 1])->assertSessionHasErrors('qty');
        $this->assertSame(0, DB::table('ra_trade_orders')->count());
    }

    public function test_trader_sets_offer_only_for_its_own_shops_and_with_its_own_price_lists(): void
    {
        $rivalList = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->rival->id, 'name' => 'Rival Gold', 'basis' => 'retail', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->offer(['part'], $rivalList)->assertSessionHasErrors('price_list_id');
        $this->offer(['part'], null, $this->rivalOwner)->assertNotFound();
        $this->offer(['part'], null, $this->traderOwner, $this->rivalShop->id)->assertNotFound();
        $this->offer(['part'], null, $this->user('cashier', $this->trader->id))->assertForbidden();
        $this->offer(['part', 'accessory'])->assertRedirect('/pos/invited-shops');
        $link = DB::table('ra_trade_shop_links')->where('ra_shop_id', $this->shop->id)->first();
        $this->assertTrue((bool) $link->offer_parts); $this->assertTrue((bool) $link->offer_accessories); $this->assertFalse((bool) $link->offer_devices);
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'trade_shop.offer_changed')->count());
        $this->assertFalse((bool) DB::table('ra_trade_shop_links')->where('ra_shop_id', $this->rivalShop->id)->value('offer_parts'));
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops')->assertOk()->assertSee('What each shop can order from you')->assertSee('Sample Corner Repairs')
            ->assertDontSee('Rival Invited Shop');
    }

    public function test_buyer_sees_only_offered_lines_of_its_own_trader_at_its_price(): void
    {
        $this->offer(['part', 'accessory']);
        $page = $this->actingAs($this->buyer)->get('/pos/trade-buying')->assertOk();
        $page->assertSee('Sample Screen')->assertSee('£30.00')     // trade price
            ->assertSee('Sample Case')->assertSee('£15.00')          // no trade price: retail
            ->assertDontSee('Sample Phone')                          // devices not offered
            ->assertDontSee('Retired Screen')                        // inactive
            ->assertDontSee('Rival Screen');                         // another trader's catalogue
        $this->actingAs($this->rivalBuyer)->get('/pos/trade-buying')->assertOk()->assertSee('Order from Other Trader')->assertDontSee('Sample Screen');

        $list = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->trader->id, 'name' => 'Sample Gold', 'basis' => 'trade', 'adjust_bps' => -1000, 'rounding' => 'none', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_price_list_items')->insert(['price_list_id' => $list, 'ra_shop_id' => $this->trader->id, 'ra_product_id' => $this->p['case'], 'price_pence' => 999, 'created_at' => now(), 'updated_at' => now()]);
        $this->offer(['part', 'accessory', 'device'], $list);
        $this->actingAs($this->buyer)->get('/pos/trade-buying')->assertOk()->assertSee('Prices: Sample Gold')
            ->assertSee('£27.00')->assertSee('£9.99')->assertSee('Sample Phone')->assertSee('£225.00');
        // retail and trade prices of the trader are untouched
        $this->assertSame(5000, (int) DB::table('ra_products')->where('id', $this->p['screen'])->value('price_pence'));
        $this->assertSame(3000, (int) DB::table('ra_products')->where('id', $this->p['screen'])->value('trade_price_pence'));
        // a list switched off falls back to the trade price
        DB::table('ra_price_lists')->where('id', $list)->update(['active' => false]);
        $this->actingAs($this->buyer)->get('/pos/trade-buying')->assertOk()->assertSee('£30.00')->assertDontSee('£27.00');
    }

    public function test_order_is_routed_to_the_trader_with_prices_kept_and_no_stock_or_sale(): void
    {
        $this->offer(['part', 'accessory']);
        $stockBefore = DB::table('ra_stocks')->sum('quantity');
        $key = Str::random(32);
        $this->order([$this->p['screen'] => 2, $this->p['case'] => 3, $this->p['phone'] => 0], $key)->assertRedirect('/pos/trade-buying?supplier='.$this->trader->id)->assertSessionHasNoErrors();
        $order = DB::table('ra_trade_orders')->first();
        $this->assertSame($this->trader->id, (int) $order->trader_shop_id);
        $this->assertSame($this->shop->id, (int) $order->buyer_shop_id);
        $this->assertSame('requested', $order->status);
        $this->assertSame(2 * 3000 + 3 * 1500, (int) $order->total_pence);
        $lines = DB::table('ra_trade_order_lines')->where('trade_order_id', $order->id)->orderBy('id')->get();
        $this->assertSame(['part', 'accessory'], $lines->pluck('line')->all());
        $this->assertSame([3000, 1500], $lines->pluck('unit_price_pence')->map(fn ($v) => (int) $v)->all());

        // a retry with the same key does not make a second order
        $this->order([$this->p['screen'] => 2], $key)->assertRedirect('/pos/trade-buying?supplier='.$this->trader->id);
        $this->assertSame(1, DB::table('ra_trade_orders')->count());

        // later price changes do not alter the order
        DB::table('ra_products')->where('id', $this->p['screen'])->update(['trade_price_pence' => 9999]);
        $this->assertSame(3000, (int) DB::table('ra_trade_order_lines')->where('ra_product_id', $this->p['screen'])->value('unit_price_pence'));

        // not offered, inactive, or another trader's product: refused, nothing sent
        foreach ([$this->p['phone'], $this->p['old'], $this->p['rival']] as $id) {
            $this->order([$id => 1])->assertSessionHasErrors('qty');
        }
        $this->assertSame(1, DB::table('ra_trade_orders')->count());
        $this->assertSame($stockBefore, DB::table('ra_stocks')->sum('quantity'));
        $this->assertSame(0, DB::table('ra_sales')->count());

        // the rival trader does not see the order; the inviting trader does
        $this->actingAs($this->rivalOwner)->get('/pos/invited-shops/orders')->assertOk()->assertDontSee('Sample Screen');
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops/orders')->assertOk()->assertSee('#'.$order->id.'</strong> · Sample Corner Repairs', false)->assertSee('£105.00');
        $this->actingAs($this->traderOwner)->get('/pos/invited-shops')->assertOk()->assertSee('1 waiting for your answer');
        $this->actingAs($this->rivalBuyer)->get('/pos/trade-buying/orders')->assertOk()->assertDontSee('Sample Screen');
    }

    public function test_answers_and_cancellation_are_scoped_to_each_side(): void
    {
        $this->offer(['part']);
        $this->order([$this->p['screen'] => 1]);
        $id = (int) DB::table('ra_trade_orders')->value('id');
        $this->actingAs($this->rivalOwner)->post('/pos/invited-shops/orders/'.$id.'/decision', ['decision' => 'accepted'])->assertNotFound();
        $this->actingAs($this->rivalBuyer)->post('/pos/trade-buying/orders/'.$id.'/cancel')->assertNotFound();
        $this->assertSame('requested', DB::table('ra_trade_orders')->where('id', $id)->value('status'));

        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/orders/'.$id.'/decision', ['decision' => 'accepted', 'trader_note' => 'Ready Monday'])->assertRedirect('/pos/invited-shops/orders');
        $this->assertSame('accepted', DB::table('ra_trade_orders')->where('id', $id)->value('status'));
        $this->actingAs($this->buyer)->post('/pos/trade-buying/orders/'.$id.'/cancel')->assertSessionHasErrors('order');
        $this->actingAs($this->buyer)->get('/pos/trade-buying/orders')->assertOk()->assertSee('Accepted by Sample Parts Trader')->assertSee('Ready Monday');
        $this->actingAs($this->traderOwner)->post('/pos/invited-shops/orders/'.$id.'/decision', ['decision' => 'rejected'])->assertSessionHasErrors('order');

        $this->order([$this->p['screen'] => 1]);
        $second = (int) DB::table('ra_trade_orders')->max('id');
        $this->actingAs($this->buyer)->post('/pos/trade-buying/orders/'.$second.'/cancel')->assertRedirect('/pos/trade-buying/orders');
        $this->assertSame('cancelled', DB::table('ra_trade_orders')->where('id', $second)->value('status'));
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    public function test_orders_stop_when_the_supplier_is_no_longer_a_trader(): void
    {
        $this->offer(['part']);
        DB::table('ra_shops')->where('id', $this->trader->id)->update(['status' => 'suspended']);
        $this->order([$this->p['screen'] => 1])->assertSessionHasErrors('qty');
        $this->assertSame(0, DB::table('ra_trade_orders')->count());
    }
}
