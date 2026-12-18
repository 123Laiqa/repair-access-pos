<?php

namespace Tests\Feature;

use App\Http\Controllers\StorefrontAccountController;
use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Trade website batch 2 (16 Dec): trade account applications, POS approval with a price list, trade prices ex VAT
 * with quantity breaks, minimum order and pay-on-account orders, parts catalogue. Synthetic shops only.
 */
class RaTradeWebsiteAccountsTest extends TestCase
{
    use RefreshDatabase;

    protected RaShop $shop; protected RaBranch $branch; protected User $owner; protected User $manager; protected User $cashier;
    protected int $screen; protected int $case; protected int $list; protected int $account;
    protected string $host = 'http://trade-a.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_trade_website.enabled' => true, 'ra_trade_website.accounts_enabled' => true]);
        $this->shop = RaShop::create(['name' => 'Sample Parts', 'slug' => 'sample-parts', 'contact_email' => 'parts@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Counter', 'is_active' => true]);
        $this->owner = $this->user('owner', $this->shop->id);
        $this->manager = $this->user('manager', $this->shop->id);
        $this->cashier = $this->user('cashier', $this->shop->id);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop->id, 'domain' => 'trade-a.example.test', 'default_branch_id' => $this->branch->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->screen = $this->product('SCR-1', 'Sample Screen', 6000, ['category' => 'Parts', 'trade_price_pence' => 4800]);
        $this->case = $this->product('CASE-1', 'Sample Case', 1200, ['product_line' => 'accessory', 'trade_price_pence' => 600]);
        $this->stock($this->screen, 10);
        $this->stock($this->case, 100);
        $this->list = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->shop->id, 'name' => 'Trade A', 'basis' => 'trade', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->account = DB::table('ra_storefront_accounts')->insertGetId(['ra_shop_id' => $this->shop->id, 'email' => 'buyer@example.test', 'verified_at' => now()]);
    }

    protected function user(string $role, int $shop, string $prefix = ''): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $prefix.$role.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    protected function product(string $sku, string $name, int $price, array $extra = [], ?int $shop = null): int
    {
        return DB::table('ra_products')->insertGetId($extra + ['ra_shop_id' => $shop ?? $this->shop->id, 'sku' => $sku, 'name' => $name, 'price_pence' => $price, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function stock(int $product, int $qty, ?int $branch = null, ?int $shop = null): void
    {
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop ?? $this->shop->id, 'ra_branch_id' => $branch ?? $this->branch->id, 'ra_product_id' => $product, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function as(?int $account = null)
    {
        return $this->withSession([StorefrontAccountController::ACCOUNT => $account ?? $this->account]);
    }

    protected function applyAndApprove(array $terms = []): int
    {
        $this->as()->postJson($this->host.'/storefront/account/trade/apply', ['company_name' => 'Sample Fixers Ltd', 'contact_name' => 'Sam Sample', 'vat_number' => 'gb 123 4567 89'])
            ->assertCreated()->assertJson(['status' => 'pending', 'company' => 'Sample Fixers Ltd', 'vatNumber' => 'GB123456789']);
        $id = (int) DB::table('ra_trade_buyer_accounts')->where('storefront_account_id', $this->account)->value('id');
        $this->actingAs($this->manager)->post("/pos/trade-website/accounts/$id", $terms + ['decision' => 'approve', 'price_list_id' => $this->list, 'pay_on_account' => 1, 'min_order' => '0'])
            ->assertRedirect();
        auth()->logout();
        return $id;
    }

    public function test_flags_off_hide_every_route(): void
    {
        config(['ra_trade_website.accounts_enabled' => false]);
        $this->as()->getJson($this->host.'/storefront/account/trade')->assertNotFound();
        $this->as()->postJson($this->host.'/storefront/account/trade/apply', ['company_name' => 'X', 'contact_name' => 'Y'])->assertNotFound();
        $this->actingAs($this->owner)->get('/pos/trade-website')->assertNotFound();
        config(['ra_trade_website.accounts_enabled' => true, 'ra_trade_website.enabled' => false]);
        $this->as()->getJson($this->host.'/storefront/account/trade/prices')->assertNotFound();
        $this->assertSame(0, DB::table('ra_trade_buyer_accounts')->count());
    }

    public function test_must_be_signed_in_on_a_registered_shop_website(): void
    {
        $this->getJson($this->host.'/storefront/account/trade')->assertUnauthorized();
        $this->as()->getJson('http://unknown.example.test/storefront/account/trade')->assertNotFound();
        $this->as()->getJson($this->host.'/storefront/account/trade')->assertOk()->assertExactJson(['status' => 'none']);
    }

    public function test_application_approval_and_roles(): void
    {
        $this->as()->postJson($this->host.'/storefront/account/trade/apply', ['company_name' => 'Sample Fixers Ltd', 'contact_name' => 'Sam Sample'])->assertCreated();
        $id = (int) DB::table('ra_trade_buyer_accounts')->value('id');
        $this->as()->getJson($this->host.'/storefront/account/trade/prices')->assertForbidden();

        $this->actingAs($this->cashier)->get('/pos/trade-website')->assertForbidden();
        $this->actingAs($this->cashier)->post("/pos/trade-website/accounts/$id", ['decision' => 'approve', 'price_list_id' => $this->list])->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/trade-website')->assertOk()->assertSee('Sample Fixers Ltd')->assertSee('Waiting for you');
        $this->actingAs($this->owner)->post("/pos/trade-website/accounts/$id", ['decision' => 'approve'])->assertSessionHasErrors('price_list_id');
        $this->actingAs($this->owner)->post("/pos/trade-website/accounts/$id", ['decision' => 'approve', 'price_list_id' => $this->list, 'pay_on_account' => 1, 'min_order' => '25'])->assertRedirect();
        $this->assertSame('approved', DB::table('ra_trade_buyer_accounts')->where('id', $id)->value('status'));
        auth()->logout();
        $this->as()->getJson($this->host.'/storefront/account/trade')->assertOk()->assertJson(['status' => 'approved', 'payOnAccount' => true, 'minOrderExVat' => 25]);
        $this->as()->postJson($this->host.'/storefront/account/trade/apply', ['company_name' => 'Again', 'contact_name' => 'Sam'])->assertUnprocessable();

        $this->actingAs($this->owner)->post("/pos/trade-website/accounts/$id", ['decision' => 'suspend'])->assertRedirect();
        auth()->logout();
        $this->as()->getJson($this->host.'/storefront/account/trade')->assertJson(['status' => 'suspended']);
        $this->as()->getJson($this->host.'/storefront/account/trade/prices')->assertForbidden();
        $this->as()->postJson($this->host.'/storefront/account/trade/order', ['items' => [['id' => 'stock-'.$this->case, 'quantity' => 5]]])->assertForbidden();
    }

    public function test_prices_are_the_list_price_without_vat_with_quantity_breaks(): void
    {
        $this->applyAndApprove();
        $this->actingAs($this->owner)->post("/pos/trade-website/price-lists/{$this->list}/breaks", ['breaks' => [['min_qty' => 10, 'discount_percent' => '10'], ['min_qty' => 50, 'discount_percent' => '20'], ['min_qty' => '', 'discount_percent' => '']]])->assertRedirect();
        $this->assertSame(2, DB::table('ra_price_list_breaks')->count());
        auth()->logout();
        $items = collect($this->as()->getJson($this->host.'/storefront/account/trade/prices')->assertOk()->assertJson(['pricesExVat' => true])->json('items'))->keyBy('id');
        $case = $items['stock-'.$this->case];
        $this->assertEquals(5, $case['unitExVat'], 'trade price £6.00 incl. VAT is £5.00 ex VAT');
        $this->assertEquals([['minQty' => 10, 'unitExVat' => 4.5], ['minQty' => 50, 'unitExVat' => 4]], $case['breaks']);
        $this->assertEquals(40, $items['stock-'.$this->screen]['unitExVat']);
        $this->assertSame('part', $items['stock-'.$this->screen]['line']);
        $this->assertStringNotContainsString('cost', strtolower(json_encode($case)));
    }

    public function test_order_on_account_checks_terms_stock_and_minimum_then_waits_in_pos(): void
    {
        $id = $this->applyAndApprove(['min_order' => '30']);
        $this->actingAs($this->owner)->post("/pos/trade-website/price-lists/{$this->list}/breaks", ['breaks' => [['min_qty' => 10, 'discount_percent' => '10']]]);
        auth()->logout();
        $order = fn (array $items, array $extra = []) => $this->as()->postJson($this->host.'/storefront/account/trade/order', $extra + ['items' => $items]);

        $order([['id' => 'stock-'.$this->case, 'quantity' => 2]])->assertUnprocessable()->assertJsonPath('errors.items.0', 'The minimum trade order is £30.00 before VAT.');
        $order([['id' => 'stock-'.$this->screen, 'quantity' => 11]])->assertUnprocessable()->assertJsonPath('errors.items.0', 'Only 10 of Sample Screen in stock.');
        $order([['id' => 'repair-1', 'quantity' => 1]])->assertUnprocessable();

        $res = $order([['id' => 'stock-'.$this->case, 'quantity' => 10], ['id' => 'stock-'.$this->screen, 'quantity' => 1]], ['po_reference' => 'PO-77'])->assertCreated();
        $this->assertEquals(85, $res->json('order.subtotalExVat'), '10 cases at £4.50 plus one screen at £40');
        $this->assertEquals(17, $res->json('order.vat'));
        $this->assertEquals(102, $res->json('order.total'));
        $this->assertSame(100, (int) DB::table('ra_stocks')->where('ra_product_id', $this->case)->value('quantity'), 'no stock moves until sold at the counter');
        $this->assertSame(0, DB::table('ra_sales')->count());

        $orderId = (int) DB::table('ra_trade_web_orders')->value('id');
        $this->actingAs($this->owner)->get('/pos/trade-website')->assertOk()->assertSee($res->json('order.reference'))->assertSee('PO PO-77')->assertSee('10 × Sample Case at £4.50 ex VAT', false);
        $this->actingAs($this->cashier)->post("/pos/trade-website/orders/$orderId", ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($this->manager)->post("/pos/trade-website/orders/$orderId", ['decision' => 'accept'])->assertRedirect();
        $this->actingAs($this->manager)->post("/pos/trade-website/orders/$orderId", ['decision' => 'cancel'])->assertStatus(409);

        $this->actingAs($this->owner)->post("/pos/trade-website/accounts/$id", ['decision' => 'approve', 'price_list_id' => $this->list, 'pay_on_account' => 0]);
        auth()->logout();
        $order([['id' => 'stock-'.$this->case, 'quantity' => 50]])->assertUnprocessable()->assertJsonValidationErrors('payment');
    }

    public function test_shops_are_kept_apart(): void
    {
        $id = $this->applyAndApprove();
        $other = RaShop::create(['name' => 'Other Shop', 'slug' => 'other-shop', 'contact_email' => 'other@example.test', 'status' => 'approved']);
        $otherBranch = RaBranch::create(['ra_shop_id' => $other->id, 'name' => 'Main', 'is_active' => true]);
        $otherOwner = $this->user('owner', $other->id, 'other-');
        $otherList = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $other->id, 'name' => 'Other List', 'basis' => 'trade', 'adjust_bps' => 0, 'rounding' => 'none', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $otherProduct = $this->product('OTH-1', 'Other Part', 900, ['category' => 'Parts'], $other->id);
        $this->stock($otherProduct, 5, $otherBranch->id, $other->id);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $other->id, 'domain' => 'trade-b.example.test', 'default_branch_id' => $otherBranch->id, 'created_at' => now(), 'updated_at' => now()]);

        $this->flushSession();
        $this->actingAs($otherOwner)->get('/pos/trade-website')->assertOk()->assertDontSee('Sample Fixers Ltd');
        $this->actingAs($otherOwner)->post("/pos/trade-website/accounts/$id", ['decision' => 'suspend'])->assertNotFound();
        $this->actingAs($this->owner)->post("/pos/trade-website/accounts/$id", ['decision' => 'approve', 'price_list_id' => $otherList])->assertSessionHasErrors('price_list_id');
        $this->actingAs($this->owner)->post("/pos/trade-website/price-lists/$otherList/breaks", ['breaks' => []])->assertNotFound();
        auth()->logout();

        $this->as()->getJson('http://trade-b.example.test/storefront/account/trade')->assertUnauthorized();
        $ids = collect($this->as()->getJson($this->host.'/storefront/account/trade/prices')->json('items'))->pluck('id');
        $this->assertNotContains('stock-'.$otherProduct, $ids);
        $this->as()->postJson($this->host.'/storefront/account/trade/order', ['items' => [['id' => 'stock-'.$otherProduct, 'quantity' => 1]]])->assertUnprocessable();
        $this->assertSame(0, DB::table('ra_trade_web_orders')->count());
    }

    public function test_parts_join_the_website_catalogue_only_when_switched_on(): void
    {
        $call = function (): array {
            \App\Support\StorefrontTenant::use($this->shop->id, $this->branch->id);
            try { return \App\Services\StorefrontCatalogue::items(); } finally { \App\Support\StorefrontTenant::reset(); }
        };
        $this->assertNull(collect($call())->firstWhere('channel', 'parts'));
        config(['ra_trade_website.parts_section_enabled' => true]);
        $parts = collect($call())->where('channel', 'parts')->values();
        $this->assertCount(1, $parts);
        $this->assertSame('stock-'.$this->screen, $parts[0]['id']);
        $this->assertEquals(60, $parts[0]['price'], 'retail website price, never the trade price');
        $this->assertTrue($parts[0]['universal']);
        $this->assertSame(10, $parts[0]['stock']);
    }
}
