<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\RaMultibuy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RaMultibuyTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner; private User $cashier; private int $case; private int $screen; private int $charger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = RaShop::create(['name' => 'Offer Shop', 'slug' => 'offer-shop', 'contact_email' => 'offer@example.test', 'status' => 'approved']);
        $this->owner = User::create(['name' => 'Offer Owner', 'email' => 'offer-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $this->cashier = User::create(['name' => 'Offer Cashier', 'email' => 'offer-cash@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->branch = RaBranch::create(['ra_shop_id' => $this->shop->id, 'name' => 'Offer Branch', 'is_active' => true]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $mk = fn ($sku, $name, $price, $cat) => DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop->id, 'sku' => $sku, 'name' => $name, 'category' => $cat,
            'price_pence' => $price, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->case = $mk('CASE-1', 'Phone case', 1200, 'Accessories');
        $this->screen = $mk('SCR-1', 'Screen protector', 1000, 'Protection');
        $this->charger = $mk('CHG-1', 'Charger', 900, 'Accessories');
        foreach ([$this->case, $this->screen, $this->charger] as $p) DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop->id, 'ra_branch_id' => $this->branch->id,
            'ra_product_id' => $p, 'quantity' => 20, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sale(array $items, array $extra = [])
    {
        return $this->actingAs($this->cashier)->post('/pos/checkout', ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => 'cash',
            'tendered' => '200.00', 'items' => $items] + $extra);
    }

    private function offer(array $d)
    {
        return $this->actingAs($this->owner)->post('/pos/discounts/offers', $d + ['name' => 'Offer']);
    }

    public function test_offers_do_nothing_while_switched_off(): void
    {
        $this->assertFalse(RaMultibuy::available());
        $this->offer(['kind' => 'free', 'buy_qty' => 2, 'free_qty' => 1])->assertForbidden();
        $this->actingAs($this->owner)->get('/pos/discounts')->assertForbidden();
        $this->sale([['product_id' => $this->case, 'quantity' => 3]])->assertRedirect();
        $this->assertSame(3600, (int) DB::table('ra_sales')->value('total_pence'));
    }

    public function test_buy_two_get_one_free_takes_the_cheapest_unit_off(): void
    {
        config(['ra_till_discounts.multibuy_enabled' => true]);
        $this->actingAs($this->cashier)->post('/pos/discounts/offers', ['name' => 'X', 'kind' => 'free', 'buy_qty' => 2, 'free_qty' => 1])->assertForbidden();
        $this->offer(['name' => 'Accessories 3 for 2', 'kind' => 'free', 'buy_qty' => 2, 'free_qty' => 1, 'category' => 'accessories'])->assertRedirect('/pos/discounts');
        $this->actingAs($this->cashier)->get('/pos/checkout')->assertOk()->assertSee('Offers running now')->assertSee('Buy 2 get 1 free on accessories');

        // Two items only: no offer.
        $this->sale([['product_id' => $this->case, 'quantity' => 2]])->assertRedirect();
        $this->assertSame(2400, (int) DB::table('ra_sales')->orderByDesc('id')->value('total_pence'));

        // 2 cases + 1 charger + 1 screen: the charger (cheapest accessory) is free; the screen is not in the offer.
        $this->sale([['product_id' => $this->case, 'quantity' => 2], ['product_id' => $this->charger, 'quantity' => 1], ['product_id' => $this->screen, 'quantity' => 1]])->assertRedirect();
        $sale = DB::table('ra_sales')->orderByDesc('id')->first();
        // Saving 900 is shared by cost: cases 328p off each, charger 246p off (rounded in the customer's favour), so 902p off in all.
        $this->assertSame(1200 * 2 + 900 + 1000 - 902, (int) $sale->total_pence);
        $this->assertSame(1000, (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->where('ra_product_id', $this->screen)->value('unit_pence'));
        $rec = RaMultibuy::forSale((int) $sale->id)->first();
        $this->assertSame(['Accessories 3 for 2', 1], [$rec->name, (int) $rec->groups]);
        $this->assertSame(1200 * 2 + 900 + 1000 - (int) $sale->total_pence, (int) $rec->discount_pence);
        $this->actingAs($this->owner)->get('/pos/sales/'.$sale->id)->assertOk()->assertSee('Offer Accessories 3 for 2');

        // Six of one product: two groups, two free.
        $this->sale([['product_id' => $this->case, 'quantity' => 6]])->assertRedirect();
        $sale = DB::table('ra_sales')->orderByDesc('id')->first();
        $this->assertSame(4800, (int) $sale->total_pence);
        $this->assertSame(800, (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->value('unit_pence'));
    }

    public function test_bundle_price_and_promo_code_rules(): void
    {
        config(['ra_till_discounts.multibuy_enabled' => true, 'ra_till_discounts.enabled' => true]);
        $this->offer(['name' => 'Any 2 accessories for £15', 'kind' => 'bundle', 'buy_qty' => 2, 'bundle_price' => '15.00', 'category' => 'Accessories']);
        $this->actingAs($this->owner)->post('/pos/discounts/promos', ['code' => 'TENOFF', 'kind' => 'percent', 'value' => 10])->assertRedirect();

        $this->sale([['product_id' => $this->case, 'quantity' => 1], ['product_id' => $this->charger, 'quantity' => 1]])->assertRedirect();
        $sale = DB::table('ra_sales')->orderByDesc('id')->first();
        $this->assertContains((int) $sale->total_pence, [1499, 1500]); // £15, rounded in the customer's favour
        $this->assertSame(2100 - (int) $sale->total_pence, (int) RaMultibuy::forSale((int) $sale->id)->first()->discount_pence);

        // This offer doesn't allow promo codes on top.
        $this->sale([['product_id' => $this->case, 'quantity' => 1], ['product_id' => $this->charger, 'quantity' => 1]], ['promo_code' => 'TENOFF'])
            ->assertSessionHasErrors('promo_code');
        // A promo code still works on a cart the offer doesn't touch.
        $this->sale([['product_id' => $this->screen, 'quantity' => 1]], ['promo_code' => 'TENOFF'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(900, (int) DB::table('ra_sales')->orderByDesc('id')->value('total_pence'));

        // Paused or out-of-date offers don't apply.
        $id = (int) DB::table('ra_multibuy_offers')->value('id');
        $this->actingAs($this->owner)->post("/pos/discounts/offers/{$id}/toggle")->assertRedirect();
        $this->sale([['product_id' => $this->case, 'quantity' => 1], ['product_id' => $this->charger, 'quantity' => 1]])->assertRedirect();
        $this->assertSame(2100, (int) DB::table('ra_sales')->orderByDesc('id')->value('total_pence'));
        $this->offer(['name' => 'Next year', 'kind' => 'free', 'buy_qty' => 1, 'free_qty' => 1, 'starts_on' => now()->addYear()->toDateString()]);
        $this->sale([['product_id' => $this->screen, 'quantity' => 2]])->assertRedirect();
        $this->assertSame(2000, (int) DB::table('ra_sales')->orderByDesc('id')->value('total_pence'));
    }
}
